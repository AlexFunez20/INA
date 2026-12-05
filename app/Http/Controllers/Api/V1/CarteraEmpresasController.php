<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\OrdenIngreso;
use App\Models\Titulo;
use App\Services\MoraService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CarteraEmpresasController extends Controller
{
    public function __invoke(Request $request, MoraService $mora): JsonResponse
    {
        $corte = Carbon::today('America/Tegucigalpa');
        $titulos = Titulo::with(['beneficiario', 'municipio'])
            ->where('estado', '!=', Titulo::ESTADO_ANULADO)
            ->whereHas('beneficiario', fn ($q) => $q->where('tipo', MoraService::TIPO_EMPRESA))
            ->orderBy('municipio_id')->orderBy('id')->paginate(25);

        $ordenes = OrdenIngreso::whereIn('titulo_id', $titulos->modelKeys())
            ->where('estado', '!=', OrdenIngreso::ESTADO_ANULADA)
            ->latest('id')->get()->unique('titulo_id')->keyBy('titulo_id');
        $moras = $mora->calcular($corte)->keyBy('orden_id');

        return response()->json([
            'ok' => true,
            'data' => $titulos->getCollection()->map(function (Titulo $titulo) use ($ordenes, $moras, $corte) {
                $orden = $ordenes->get($titulo->id);
                $calculo = $orden ? $moras->get($orden->id) : null;

                return [
                    'id' => $titulo->id,
                    'beneficiario' => $titulo->beneficiario->nombre,
                    'expediente' => $titulo->expediente,
                    'municipio' => $titulo->municipio?->nombre,
                    'aldea' => $titulo->aldea,
                    'original' => $orden?->total,
                    'cuotas' => $orden?->num_cuotas,
                    'area' => $titulo->area_has,
                    'emision' => $titulo->fecha_emision?->format('d/m/Y'),
                    'tierra' => $orden?->valor_tierra ?? $titulo->valor_tierra,
                    'gastos' => $orden?->gastos_admon ?? $titulo->gastos_admon,
                    'saldo' => $orden?->saldo(),
                    'pagado' => $orden?->totalAbonado(),
                    'corte' => $orden ? $corte->format('d/m/Y') : null,
                    'dias' => $calculo['dias'] ?? null,
                    'anios' => $calculo['anios'] ?? null,
                    'cuota' => $orden?->valorCuota(),
                    'mora' => $calculo ? OrdenIngreso::aMonto($calculo['mora_c']) : ($orden && (float) $orden->saldo() === 0.0 ? '0.00' : null),
                ];
            }),
            'meta' => ['current_page' => $titulos->currentPage(), 'last_page' => $titulos->lastPage(), 'per_page' => $titulos->perPage()],
        ]);
    }
}
