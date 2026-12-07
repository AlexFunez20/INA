<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnularTituloRequest;
use App\Http\Requests\TituloRequest;
use App\Http\Resources\TituloResource;
use App\Models\Abono;
use App\Models\EnvioIp;
use App\Models\MovimientoInventario;
use App\Models\Titulo;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class TituloController extends Controller
{
    use ApiResponse;

    private const RELACIONES = ['beneficiario', 'municipio', 'tipoTitulo'];

    public function index(Request $request): JsonResponse
    {
        $filtros = $this->filtros($request);
        $porIngreso = isset($filtros['ingreso_desde'], $filtros['ingreso_hasta']);
        $base = Titulo::query()->filtrar($filtros)
            ->when($porIngreso, fn ($q) => $q->ingresadosEntre($filtros['ingreso_desde'], $filtros['ingreso_hasta']));
        $titulos = (clone $base)->with(self::RELACIONES)->when($porIngreso, fn ($q) => $q->with('entradaInventario'))
            ->with(['ordenIngresoVigente' => fn ($query) => $query->withSum([
                'abonos as total_abonado' => fn ($abonos) => $abonos->where('estado', Abono::ESTADO_ACTIVO),
            ], 'monto')])
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        $extra = [];
        if ($porIngreso || isset($filtros['registro_desde'], $filtros['registro_hasta'])) {
            $confirmadas = MovimientoInventario::where('tipo', MovimientoInventario::ENTRADA)
                ->whereIn('titulo_id', (clone $base)->select('id'))
                ->distinct()->count('titulo_id');
            $extra['ingresos'] = [
                'registrados' => $titulos->total(),
                'confirmadas' => $confirmadas,
                'pendientes' => $titulos->total() - $confirmadas,
            ];
        }

        return $this->paginated($titulos, TituloResource::class, $extra);
    }

    public function existencias(Request $request): JsonResponse
    {
        $base = Titulo::where('estado', Titulo::ESTADO_EN_EXISTENCIA)
            ->filtrar($this->filtros($request, incluirEstado: false));

        $totales = (clone $base)->toBase()->selectRaw(
            'COUNT(*) as cantidad,
             COALESCE(SUM(area_has), 0) as area_has,
             COALESCE(SUM(valor_tierra), 0) as valor_tierra,
             COALESCE(SUM(gastos_admon), 0) as gastos_admon'
        )->first();

        $titulos = $base->with(self::RELACIONES)
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return $this->paginated($titulos, TituloResource::class, ['totales' => $totales]);
    }

    public function pagadosNoEntregados(Request $request): JsonResponse
    {
        $conOrdenes = Schema::hasTable('ordenes_ingreso');
        $titulos = Titulo::with(self::RELACIONES)
            ->where(function ($query) use ($conOrdenes) {
                $query->where('estado', Titulo::ESTADO_PAGADO_NO_ENTREGADO);

                if ($conOrdenes) {
                    $query->orWhere(fn ($q) => $q->where('estado', Titulo::ESTADO_EN_EXISTENCIA)
                        ->whereExists(DB::table('ordenes_ingreso')->selectRaw('1')
                            ->whereColumn('ordenes_ingreso.titulo_id', 'titulos.id')
                            ->where('ordenes_ingreso.estado', 'pagada')
                            ->whereNull('ordenes_ingreso.deleted_at')));
                }
            })
            ->filtrar($this->filtros($request, incluirEstado: false))
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return $this->paginated($titulos, TituloResource::class);
    }

    public function store(TituloRequest $request): JsonResponse
    {
        $titulo = DB::transaction(function () use ($request) {
            $datos = $request->validated();
            $datosEnvio = $datos['envio_ip'] ?? null;
            unset($datos['envio_ip']);

            $titulo = new Titulo($datos);
            if ($datosEnvio !== null) {
                $titulo->estado = Titulo::ESTADO_EN_IP;
            }
            $titulo->save();

            if ($datosEnvio !== null) {
                $envio = new EnvioIp($datosEnvio);
                $envio->regional_id = $titulo->regional_id;
                $envio->save();
                $envio->titulos()->create(['titulo_id' => $titulo->id]);
            }

            return $titulo;
        }, 3);

        return $this->success(new TituloResource($titulo->refresh()->load(self::RELACIONES)), 'Título registrado.', 201);
    }

    public function show(Titulo $titulo): JsonResponse
    {
        return $this->success(new TituloResource($titulo->load(self::RELACIONES)));
    }

    public function update(TituloRequest $request, Titulo $titulo): JsonResponse
    {
        return DB::transaction(function () use ($request, $titulo) {
            $titulo = Titulo::lockForUpdate()->findOrFail($titulo->id);
            abort_if($titulo->estado === Titulo::ESTADO_ENTREGADO, 422, 'El título ya fue entregado.');

            $datos = $request->validated();
            if (isset($datos['cartera_empresa_excel'])) {
                $datos['cartera_empresa_excel'] = array_replace(
                    $titulo->cartera_empresa_excel ?? [],
                    $datos['cartera_empresa_excel'],
                );
            }
            $titulo->update($datos);

            return $this->success(new TituloResource($titulo->refresh()->load(self::RELACIONES)), 'Título actualizado.');
        }, 3);
    }

    public function anular(AnularTituloRequest $request, Titulo $titulo): JsonResponse
    {
        // Se trabaja con el modelo (no con un update masivo) para que la anulación quede en el historial de cambios.
        $anulado = DB::transaction(function () use ($request, $titulo) {
            $titulo = Titulo::lockForUpdate()->findOrFail($titulo->id);

            if ($titulo->estado === Titulo::ESTADO_ANULADO) {
                return false;
            }

            $titulo->forceFill([
                'estado' => Titulo::ESTADO_ANULADO,
                'motivo_anulacion' => $request->validated('motivo'),
            ])->save();

            return true;
        });

        if (! $anulado) {
            return $this->error('El título ya está anulado.', 422);
        }

        return $this->success(new TituloResource($titulo->refresh()->load(self::RELACIONES)), 'Título anulado.');
    }

    private function filtros(Request $request, bool $incluirEstado = true): array
    {
        $rules = [
            'buscar' => ['nullable', 'string'],
            'beneficiario' => ['nullable', 'string', 'max:200'],
            'ingreso_desde' => ['required_with:ingreso_hasta', 'nullable', 'date_format:Y-m-d'],
            'ingreso_hasta' => ['required_with:ingreso_desde', 'nullable', 'date_format:Y-m-d', 'after_or_equal:ingreso_desde'],
            'registro_desde' => ['nullable', 'date_format:Y-m-d'],
            'registro_hasta' => ['nullable', 'date_format:Y-m-d'],
            'expediente' => ['nullable', 'string'],
            'municipio_id' => ['nullable', 'integer', 'min:1'],
            'tipo_titulo_id' => ['nullable', 'integer', 'min:1'],
            'anio' => ['nullable', 'integer', 'between:1,9999'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ];

        if ($incluirEstado) {
            $rules['estado'] = ['nullable', 'string'];
        }

        return $request->validate($rules);
    }
}