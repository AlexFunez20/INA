<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Abono;
use App\Models\Titulo;
use App\Services\MoraService;
use Illuminate\Http\JsonResponse;

class CarteraEmpresasController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $titulos = Titulo::with(['beneficiario', 'municipio', 'ordenIngresoVigente' => fn ($orden) => $orden->withSum([
            'abonos as total_abonado' => fn ($abonos) => $abonos->where('estado', Abono::ESTADO_ACTIVO),
        ], 'monto')])
            ->where('estado', '!=', Titulo::ESTADO_ANULADO)
            ->whereHas('beneficiario', fn ($q) => $q->where('tipo', MoraService::TIPO_EMPRESA))
            ->orderBy('municipio_id')->orderBy('id')->paginate(25);

        return response()->json([
            'ok' => true,
            'data' => $titulos->getCollection()->map(function (Titulo $titulo): array {
                $cartera = $titulo->datosCarteraEmpresa();
                $cartera['corte'] = $cartera['corte']?->format('d/m/Y');

                return [
                    'id' => $titulo->id,
                    'beneficiario' => $titulo->beneficiario->nombre,
                    'expediente' => $titulo->expediente,
                    'municipio' => $titulo->municipio?->nombre,
                    'aldea' => $titulo->aldea,
                    'area' => $titulo->area_has,
                    'emision' => $titulo->fecha_emision?->format('d/m/Y'),
                ] + $cartera;
            }),
            'meta' => ['current_page' => $titulos->currentPage(), 'last_page' => $titulos->lastPage(), 'per_page' => $titulos->perPage()],
        ]);
    }
}
