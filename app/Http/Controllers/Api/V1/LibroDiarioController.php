<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\LibroDiarioResource;
use App\Models\Abono;
use App\Models\OrdenIngreso;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LibroDiarioController extends Controller
{
    use ApiResponse;

    /**
     * Libro diario de ingresos: un renglón por recibo, en orden de fecha, con los totales de todos
     * el filtro (no solo de la página). Los recibos anulados salen como NULO y no suman.
     */
    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'anio' => ['nullable', 'integer', 'between:1,9999'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'estado' => ['nullable', 'in:activo,anulado'],
            'buscar' => ['nullable', 'string'],
        ]);

        $base = Abono::libroDiario($filtros);

        $suma = (clone $base)
            ->where('estado', Abono::ESTADO_ACTIVO)
            ->toBase()
            ->selectRaw('COUNT(*) as recibos,
                         COALESCE(SUM(valor_tierra),0) as valor_tierra,
                         COALESCE(SUM(gastos_admon),0) as gastos_admon,
                         COALESCE(SUM(otros_ingresos),0) as otros_ingresos,
                         COALESCE(SUM(monto),0) as total')
            ->first();

        $totales = [
            'recibos' => (int) $suma->recibos,
            'anulados' => (clone $base)->where('estado', Abono::ESTADO_ANULADO)->count(),
        ];

        foreach (['valor_tierra', 'gastos_admon', 'otros_ingresos', 'total'] as $campo) {
            $totales[$campo] = OrdenIngreso::aMonto(OrdenIngreso::centavos($suma->$campo));
        }

        $abonos = $base->with('orden.titulo.beneficiario')
            ->orderBy('fecha')
            ->orderBy('id')
            ->paginate(min(max($request->integer('per_page', 50), 1), 200));

        return $this->paginated($abonos, LibroDiarioResource::class, ['totales' => $totales]);
    }
}
