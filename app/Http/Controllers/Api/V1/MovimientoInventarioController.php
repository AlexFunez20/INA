<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MovimientoInventario;
use App\Models\Titulo;
use App\Services\HistorialMovimientosService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MovimientoInventarioController extends Controller
{
    use ApiResponse;

    public function entrada(Request $request): JsonResponse
    {
        return $this->registrar($request, MovimientoInventario::ENTRADA, 'procedencia');
    }

    public function entrega(Request $request): JsonResponse
    {
        return $this->registrar($request, MovimientoInventario::ENTREGA, 'destino');
    }

    public function entregaPagada(Request $request): JsonResponse
    {
        $request->merge(['responsable' => mb_substr($request->user()->name, 0, 150)]);

        return $this->registrar($request, MovimientoInventario::ENTREGA, 'destino', soloPagados: true);
    }

    public function index(Request $request, HistorialMovimientosService $historial): JsonResponse
    {
        $filtros = $request->validate([
            'expediente' => ['nullable', 'string', 'max:50'],
            'tipo' => ['nullable', Rule::in(HistorialMovimientosService::TIPOS)],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('desde'), 'after_or_equal:desde')],
        ]);

        return $this->paginated(
            $historial->consultar($filtros)->paginate(min(max($request->integer('per_page', 15), 1), 100))
                ->through(fn (object $fila) => (array) $fila),
            JsonResource::class,
        );
    }

    private function registrar(Request $request, string $tipo, string $campoLugar, bool $soloPagados = false): JsonResponse
    {
        $datos = $request->validate([
            'titulos' => ['required', 'array', 'list', 'min:1', 'max:500'],
            'titulos.*' => ['required', 'integer', 'distinct', 'min:1'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            $campoLugar => ['required', 'string', 'max:150'],
            'responsable' => ['required', 'string', 'max:150'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ]);

        $movimientos = DB::transaction(function () use ($datos, $tipo, $campoLugar, $soloPagados) {
            $titulos = Titulo::whereKey(array_map('intval', $datos['titulos']))
                ->orderBy('id')->lockForUpdate()->get();

            if ($titulos->count() !== count($datos['titulos'])) {
                throw ValidationException::withMessages(['titulos' => 'Uno o más títulos no existen.']);
            }

            $anteriores = MovimientoInventario::whereIn('titulo_id', $titulos->modelKeys())->get()
                ->groupBy('titulo_id');
            $entrega = $tipo === MovimientoInventario::ENTREGA;

            $retornos = $entrega && Schema::hasTable('envio_ip_titulos')
                ? DB::table('envio_ip_titulos')->whereIn('titulo_id', $titulos->modelKeys())
                    ->whereNotNull('fecha_retorno')->groupBy('titulo_id')
                    ->selectRaw('titulo_id, MAX(fecha_retorno) AS fecha')->pluck('fecha', 'titulo_id')
                : collect();

            foreach ($titulos as $titulo) {
                $registrados = $anteriores->get($titulo->id, collect());

                if (! in_array($titulo->estado, [Titulo::ESTADO_EN_EXISTENCIA, Titulo::ESTADO_PAGADO_NO_ENTREGADO], true)
                    || $registrados->contains('tipo', $tipo)) {
                    throw ValidationException::withMessages([
                        'titulos' => "El expediente {$titulo->expediente} no admite este movimiento.",
                    ]);
                }

                if ($soloPagados && ($titulo->estado !== Titulo::ESTADO_PAGADO_NO_ENTREGADO
                    || $titulo->estadoSegunPago() !== Titulo::ESTADO_PAGADO_NO_ENTREGADO)) {
                    throw ValidationException::withMessages([
                        'titulos' => "El expediente {$titulo->expediente} debe estar totalmente pagado para entregarse.",
                    ]);
                }

                $fechaEntrada = $registrados->firstWhere('tipo', MovimientoInventario::ENTRADA)?->fecha->toDateString();
                $ultimaFecha = max($fechaEntrada, $retornos->get($titulo->id));
                if ($entrega && $ultimaFecha !== null && $datos['fecha'] < $ultimaFecha) {
                    throw ValidationException::withMessages([
                        'fecha' => "La entrega del expediente {$titulo->expediente} no puede ser anterior a su entrada o último retorno del IP.",
                    ]);
                }
            }

            return $titulos->map(function (Titulo $titulo) use ($datos, $tipo, $campoLugar, $entrega) {
                $movimiento = MovimientoInventario::create([
                    'titulo_id' => $titulo->id,
                    'tipo' => $tipo,
                    'fecha' => $datos['fecha'],
                    'lugar' => $datos[$campoLugar],
                    'responsable' => $datos['responsable'],
                    'observaciones' => $datos['observaciones'] ?? null,
                ]);

                if ($entrega) {
                    $titulo->forceFill(['estado' => Titulo::ESTADO_ENTREGADO])->save();
                }

                return $movimiento;
            });
        }, 3);

        return $this->success([
            'cantidad' => $movimientos->count(),
            'movimientos' => $movimientos,
        ], 'Movimiento registrado.', 201);
    }
}
