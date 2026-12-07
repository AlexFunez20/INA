<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EnvioIpTitulo;
use App\Models\MovimientoInventario;
use App\Models\OrdenIngreso;
use App\Models\Titulo;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

/**
 * Panel de resumen: las cifras que se ven al entrar al sistema.
 * Los títulos eliminados (soft delete) no se cuentan.
 */
class PanelController extends Controller
{
    use ApiResponse;

    public function index(DeudaController $deuda): JsonResponse
    {
        // Un solo conteo agrupado por estado.
        $porEstado = Titulo::query()->toBase()
            ->whereNull('deleted_at')
            ->selectRaw('estado, COUNT(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');

        $estados = [];
        foreach ([
            Titulo::ESTADO_EN_EXISTENCIA,
            Titulo::ESTADO_EN_IP,
            Titulo::ESTADO_PAGADO_NO_ENTREGADO,
            Titulo::ESTADO_ENTREGADO,
            Titulo::ESTADO_ANULADO,
        ] as $estado) {
            $estados[$estado] = (int) ($porEstado[$estado] ?? 0);
        }

        // Títulos que llevan en el IP más días que el plazo configurado.
        $limite = Carbon::now('America/Tegucigalpa')->startOfDay()->subDays((int) config('ip.plazo_dias'))->toDateString();
        $pasadosDePlazo = EnvioIpTitulo::whereNull('fecha_retorno')
            ->whereHas('titulo', fn ($t) => $t->where('estado', Titulo::ESTADO_EN_IP))
            ->whereHas('envio', fn ($e) => $e->whereDate('fecha', '<', $limite))
            ->count();

        $d = $deuda->total()->getData(true)['data'];
        $sinOrden = Titulo::query()
            ->whereIn('estado', [Titulo::ESTADO_EN_EXISTENCIA, Titulo::ESTADO_EN_IP])
            ->whereDoesntHave('ordenIngresoVigente')
            ->whereRaw('valor_tierra + gastos_admon > 0')
            ->sum(Titulo::query()->getConnection()->raw('valor_tierra + gastos_admon'));
        $saldoCartera = OrdenIngreso::aMonto(
            OrdenIngreso::centavos($d['deuda']['total']) + OrdenIngreso::centavos($sinOrden),
        );

        return $this->success([
            'fecha' => Carbon::now('America/Tegucigalpa')->toDateString(),
            'titulos' => $estados + ['total' => array_sum($estados)],
            'movimientos' => [
                'entradas' => MovimientoInventario::where('tipo', MovimientoInventario::ENTRADA)
                    ->whereIn('titulo_id', Titulo::query()->select('id'))->count(),
            ],
            'instituto_propiedad' => [
                'en_ip' => $estados[Titulo::ESTADO_EN_IP],
                'pasados_de_plazo' => $pasadosDePlazo,
                'plazo_dias' => (int) config('ip.plazo_dias'),
            ],
            'saldo_cartera' => $saldoCartera,
            'deuda' => [
                'total' => $d['deuda']['total'],
                'total_sin_otros_ingresos' => $d['deuda']['total_sin_otros_ingresos'],
                'ordenes_vigentes' => $d['ordenes_vigentes'],
            ],
        ]);
    }
}