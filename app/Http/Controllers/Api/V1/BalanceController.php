<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Titulo;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class BalanceController extends Controller
{
    use ApiResponse;

    public function __invoke(): JsonResponse
    {
        $grupos = Titulo::query()
            ->join('municipios', 'municipios.id', '=', 'titulos.municipio_id')
            ->leftJoin('tipos_titulo', 'tipos_titulo.id', '=', 'titulos.tipo_titulo_id')
            ->whereIn('titulos.estado', [
                Titulo::ESTADO_EN_EXISTENCIA,
                Titulo::ESTADO_PAGADO_NO_ENTREGADO,
            ])
            ->selectRaw("municipios.nombre as municipio,
                CASE WHEN titulos.area_has > 5 THEN 'mayores' ELSE 'hasta_cinco' END as tramo,
                CASE WHEN LOWER(TRIM(tipos_titulo.nombre)) IN ('gratuito', 'gratuitos') THEN 'gratuitos' ELSE 'otros' END as categoria,
                COUNT(*) as cantidad, SUM(titulos.area_has) as hectareas,
                SUM(titulos.valor_tierra) as tierra, SUM(titulos.gastos_admon) as gastos")
            ->groupBy('municipios.nombre', 'tramo', 'categoria')
            ->orderBy('municipios.nombre')->toBase()->get();

        return $this->success($grupos);
    }
}
