<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Abono;
use App\Models\OrdenIngreso;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class DeudaController extends Controller
{
    use ApiResponse;

    /**
     * Deuda total: lo que falta por pagar de todas las órdenes vigentes.
     * Se devuelve por concepto para poder decidir con el INA si "otros ingresos" entra o no en la deuda.
     */
    public function total(): JsonResponse
    {
        $ordenes = OrdenIngreso::where('estado', '!=', OrdenIngreso::ESTADO_ANULADA)
            ->toBase()
            ->selectRaw('COUNT(*) as cantidad,
                         COALESCE(SUM(valor_tierra),0) as valor_tierra,
                         COALESCE(SUM(gastos_admon),0) as gastos_admon,
                         COALESCE(SUM(otros_ingresos),0) as otros_ingresos')
            ->first();

        $abonos = Abono::where('estado', Abono::ESTADO_ACTIVO)
            ->whereHas('orden', fn ($q) => $q->where('estado', '!=', OrdenIngreso::ESTADO_ANULADA))
            ->toBase()
            ->selectRaw('COALESCE(SUM(valor_tierra),0) as valor_tierra,
                         COALESCE(SUM(gastos_admon),0) as gastos_admon,
                         COALESCE(SUM(otros_ingresos),0) as otros_ingresos')
            ->first();

        $facturado = $abonado = $deuda = [];

        foreach (OrdenIngreso::CONCEPTOS as $c) {
            $f = OrdenIngreso::centavos($ordenes->$c);
            $a = OrdenIngreso::centavos($abonos->$c);

            $facturado[$c] = $f;
            $abonado[$c] = $a;
            $deuda[$c] = max(0, $f - $a);
        }

        $formato = fn (array $v) => collect($v)->map(fn ($x) => OrdenIngreso::aMonto($x))->all()
            + ['total' => OrdenIngreso::aMonto(array_sum($v))];

        return $this->success([
            'ordenes_vigentes' => (int) $ordenes->cantidad,
            'facturado' => $formato($facturado),
            'abonado' => $formato($abonado),
            'deuda' => $formato($deuda) + [
                    'total_sin_otros_ingresos' => OrdenIngreso::aMonto($deuda['valor_tierra'] + $deuda['gastos_admon']),
                ],
        ]);
    }
}
