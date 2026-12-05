<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MovimientoInventario;
use App\Models\Titulo;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ResumenMensualController extends Controller
{
    use ApiResponse;

    public function __invoke(Request $request): JsonResponse
    {
        $datos = $request->validate(['anio' => ['nullable', 'integer', 'between:1900,2100']]);
        $anio = (int) ($datos['anio'] ?? now('America/Tegucigalpa')->year);
        $inicio = "$anio-01-01";
        $fin = "$anio-12-31";

        $grupos = Titulo::query()
            ->join('movimientos_inventario as m', 'm.titulo_id', '=', 'titulos.id')
            ->join('beneficiarios as b', 'b.id', '=', 'titulos.beneficiario_id')
            ->whereIn('m.tipo', [MovimientoInventario::ENTRADA, MovimientoInventario::ENTREGA])
            ->where('m.fecha', '<=', $fin)
            ->selectRaw("b.tipo as beneficiario, m.tipo,
                CASE WHEN m.fecha < ? THEN '00' ELSE SUBSTR(m.fecha, 6, 2) END as mes,
                COUNT(*) as cantidad, SUM(titulos.area_has) as hectareas,
                SUM(titulos.valor_tierra) as tierra, SUM(titulos.gastos_admon) as gastos", [$inicio])
            ->groupBy('b.tipo', 'm.tipo', 'mes')->toBase()->get();

        return $this->success(['anio' => $anio, 'grupos' => $grupos]);
    }
}
