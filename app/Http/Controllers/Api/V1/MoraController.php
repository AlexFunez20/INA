<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EmpresaAlDiaExcel;
use App\Models\OrdenIngreso;
use App\Models\Titulo;
use App\Services\MoraService;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class MoraController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly MoraService $mora)
    {
    }

    /**
     * Mora por título (orden) a una fecha de corte, con días, años, valor de la cuota y rango.
     * Filtros: fecha_corte, tipo (persona | empresa_campesina), rango, municipio_id.
     */
    public function index(Request $request): JsonResponse
    {
        $v = $request->validate([
            'fecha_corte' => ['nullable', 'date_format:Y-m-d'],
            'tipo' => ['nullable', 'in:persona,empresa_campesina'],
            'rango' => ['nullable', 'in:'.implode(',', array_keys($this->mora->rangos()))],
            'municipio_id' => ['nullable', 'integer'],
            'orden_id' => ['nullable', 'integer', 'min:1'],
            'solo_en_mora' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $corte = $this->corte($v['fecha_corte'] ?? null);

        $filas = $this->mora->calcular($corte)
            ->when($v['orden_id'] ?? null, fn ($c, $id) => $c->where('orden_id', (int) $id))
            ->when($v['tipo'] ?? null, fn ($c, $t) => $c->where('tipo_beneficiario', $t))
            ->when($v['rango'] ?? null, fn ($c, $r) => $c->where('rango', $r))
            ->when($v['municipio_id'] ?? null, fn ($c, $m) => $c->where('municipio_id', (int) $m))
            ->when($request->boolean('solo_en_mora'), fn ($c) => $c->where('mora_c', '>', 0))
            ->sortByDesc('mora_c')
            ->values();

        $porPagina = (int) ($v['per_page'] ?? 50);
        $pagina = (int) ($v['page'] ?? 1);

        return $this->success([
            'fecha_corte' => $corte->toDateString(),
            'totales' => $this->totales($filas),
            'filas' => $filas->forPage($pagina, $porPagina)->map(fn ($f) => $this->presentar($f))->values(),
            'meta' => [
                'current_page' => $pagina,
                'per_page' => $porPagina,
                'last_page' => max(1, (int) ceil($filas->count() / $porPagina)),
                'total' => $filas->count(),
            ],
        ]);
    }

    /**
     * Mora por antigüedad: una tabla para individuales y otra para empresas campesinas,
     * más el total de la cartera. Cada rango trae cantidad y monto de lo que se debe,
     * cantidad y monto en mora, y el porcentaje (mora x 100 / monto).
     */
    public function antiguedad(Request $request): JsonResponse
    {
        $v = $request->validate(['fecha_corte' => ['nullable', 'date_format:Y-m-d']]);
        $corte = $this->corte($v['fecha_corte'] ?? null);
        $filas = $this->mora->calcular($corte);

        $individuales = $this->tabla($filas->where('tipo_beneficiario', MoraService::TIPO_PERSONA));
        $empresas = $this->tabla($filas->where('tipo_beneficiario', MoraService::TIPO_EMPRESA));

        return $this->success([
            'fecha_corte' => $corte->toDateString(),
            'vencido_anios' => config('mora.vencido_anios'),
            'individuales' => $individuales,
            'empresas_campesinas' => $empresas,
            'cartera' => $this->resumen($filas),
        ]);
    }

    /**
     * Saldos a una fecha de corte: títulos registrados, deuda (facturado, abonado y saldo) y mora.
     * Solo se cuentan órdenes y abonos con fecha menor o igual al corte.
     */
    public function saldosCorte(Request $request): JsonResponse
    {
        $v = $request->validate(['fecha_corte' => ['required', 'date_format:Y-m-d']]);
        $corte = $this->corte($v['fecha_corte']);
        $fecha = $corte->toDateString();

        $filas = $this->mora->calcular($corte);

        $facturado = OrdenIngreso::query()
            ->where('estado', '!=', OrdenIngreso::ESTADO_ANULADA)
            ->whereDate('fecha', '<=', $fecha)
            ->toBase()
            ->selectRaw('COUNT(*) as ordenes, COALESCE(SUM(valor_tierra),0) as t, COALESCE(SUM(gastos_admon),0) as g')
            ->first();

        $monto = OrdenIngreso::centavos($facturado->t) + OrdenIngreso::centavos($facturado->g);
        $saldo = $filas->sum('saldo_c');

        // Títulos que ya existían en el sistema a esa fecha (y que no se habían eliminado).
        $titulos = Titulo::withTrashed()
            ->whereDate('created_at', '<=', $fecha)
            ->where(fn ($q) => $q->whereNull('deleted_at')->orWhereDate('deleted_at', '>', $fecha))
            ->count();

        return $this->success([
            'fecha_corte' => $fecha,
            'inventario' => ['titulos_registrados' => $titulos],
            'deuda' => [
                'ordenes' => (int) $facturado->ordenes,
                'facturado' => OrdenIngreso::aMonto($monto),
                'abonado' => OrdenIngreso::aMonto($monto - $saldo),
                'saldo' => OrdenIngreso::aMonto($saldo),
                'ordenes_con_saldo' => $filas->count(),
            ],
            'mora' => $this->resumen($filas),
        ]);
    }

    /* ---------- Armado de respuestas ---------- */

    /** Fecha de corte pedida o, si no viene, el día de hoy en Honduras. */
    private function corte(?string $fecha): Carbon
    {
        return $fecha ? Carbon::createFromFormat('Y-m-d', $fecha)->startOfDay() : now('America/Tegucigalpa')->startOfDay();
    }

    private function tabla(Collection $filas): array
    {
        $porRango = $filas->groupBy('rango');
        $tabla = [];

        foreach ($this->mora->rangos() as $clave => $etiqueta) {
            $grupo = $porRango->get($clave, collect());

            // La fila "sin fecha" solo aparece cuando hay títulos sin fecha de referencia.
            if ($clave === MoraService::RANGO_SIN_FECHA && $grupo->isEmpty()) {
                continue;
            }

            $tabla[] = ['rango' => $clave, 'etiqueta' => $etiqueta] + $this->resumen($grupo);
        }

        return ['filas' => $tabla, 'total' => $this->resumen($filas)];
    }

    /** Cantidad y monto adeudado, cantidad y monto en mora, y porcentaje en mora. */
    private function resumen(Collection $filas): array
    {
        $saldo = $filas->sum('saldo_c');
        $enMora = $filas->where('mora_c', '>', 0);
        $mora = $enMora->sum('mora_c');

        return [
            'cantidad' => $filas->count(),
            'monto' => OrdenIngreso::aMonto($saldo),
            'cantidad_en_mora' => $enMora->count(),
            'mora' => OrdenIngreso::aMonto($mora),
            'porcentaje' => $saldo > 0 ? round($mora * 100 / $saldo, 2) : 0.0,
        ];
    }

    private function totales(Collection $filas): array
    {
        return $this->resumen($filas);
    }

    public function empresasAlDia(Request $request): JsonResponse
    {
        $datos = $request->validate(['fecha_corte' => ['nullable', 'date_format:Y-m-d']]);
        $corte = $this->corte($datos['fecha_corte'] ?? null);
        $ordenes = OrdenIngreso::query()
            ->where('estado', '!=', OrdenIngreso::ESTADO_ANULADA)
            ->whereDate('fecha', '<=', $corte->toDateString())
            ->whereHas('titulo.beneficiario', fn ($query) => $query->where('tipo', MoraService::TIPO_EMPRESA))
            ->with('titulo.beneficiario')
            ->get();
        $mora = $this->mora->calcular($corte)->keyBy('orden_id');
        $filas = $ordenes->groupBy(fn (OrdenIngreso $orden) => $orden->titulo->beneficiario_id)
            ->filter(fn ($grupo) => $grupo->every(function (OrdenIngreso $orden) use ($mora) {
                $fila = $mora->get($orden->id);

                return $fila === null || ($fila['fecha_base'] !== null && $fila['cuota_c'] !== null && $fila['mora_c'] === 0);
            }))
            ->map(function ($grupo) use ($mora) {
                $empresa = $grupo->first()->titulo->beneficiario;

                return [
                    'id' => $empresa->id,
                    'nombre' => $empresa->nombre,
                    'rtn' => $empresa->rtn,
                    'telefono' => $empresa->telefono,
                    'ordenes' => $grupo->count(),
                    'saldo' => OrdenIngreso::aMonto($grupo->sum(fn ($orden) => $mora->get($orden->id)['saldo_c'] ?? 0)),
                ];
            })->sortBy('nombre')->values();

        $historicas = EmpresaAlDiaExcel::query()->get()->map(function (EmpresaAlDiaExcel $empresa): array {
            $filas = collect($empresa->filas);
            $pagos = $filas->where('cabecera', false)->values();

            return [
                'id' => 'excel-'.$empresa->id,
                'nombre' => $empresa->nombre,
                'expediente' => $empresa->expediente,
                'pagos_excel' => $pagos,
                'saldo' => $filas->pluck('total')->filter(fn ($valor) => $valor !== null)->last()
                    ?? $filas->first()['saldo_inicial'] ?? null,
            ];
        });

        return $this->success($filas->concat($historicas)->sortBy('nombre')->values());
    }

    private function presentar(array $f): array
    {
        return [
            'orden_id' => $f['orden_id'],
            'numero' => $f['numero'],
            'titulo_id' => $f['titulo_id'],
            'expediente' => $f['expediente'],
            'beneficiario' => $f['beneficiario'],
            'tipo_beneficiario' => $f['tipo_beneficiario'],
            'municipio' => $f['municipio'],
            'forma_pago' => $f['forma_pago'],
            'fecha_base' => $f['fecha_base'],
            'dias' => $f['dias'],
            'anios' => $f['anios'],
            'rango' => $f['rango'],
            'monto' => OrdenIngreso::aMonto($f['monto_c']),
            'abonado' => OrdenIngreso::aMonto($f['abonado_c']),
            'saldo' => OrdenIngreso::aMonto($f['saldo_c']),
            'valor_cuota' => $f['cuota_c'] === null ? null : OrdenIngreso::aMonto($f['cuota_c']),
            'mora' => OrdenIngreso::aMonto($f['mora_c']),
        ];
    }
}
