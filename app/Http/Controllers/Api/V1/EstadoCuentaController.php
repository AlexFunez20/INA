<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BeneficiarioResource;
use App\Http\Resources\OrdenIngresoResource;
use App\Http\Resources\TituloResource;
use App\Models\Abono;
use App\Models\Beneficiario;
use App\Models\OrdenIngreso;
use App\Models\Titulo;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class EstadoCuentaController extends Controller
{
    use ApiResponse;

    /**
     * Estado de cuenta de un beneficiario o empresa campesina: sus órdenes de ingreso con los abonos
     * y el saldo después de cada uno, los títulos que aún no tienen orden, y cuánto debe en total.
     * Las órdenes anuladas se muestran pero no cuentan en los totales.
     */
    public function show(Beneficiario $beneficiario): JsonResponse
    {
        $ordenes = OrdenIngreso::whereHas('titulo', fn ($q) => $q->where('beneficiario_id', $beneficiario->id))
            ->with(['titulo.municipio', 'titulo.tipoTitulo'])
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();

        $facturado = 0;
        $abonado = 0;
        $conOrdenVigente = [];

        foreach ($ordenes as $orden) {
            $abonos = $orden->abonosConSaldo();
            $orden->setRelation('abonos', $abonos);

            if ($orden->estado === OrdenIngreso::ESTADO_ANULADA) {
                continue;
            }

            $conOrdenVigente[] = $orden->titulo_id;
            $facturado += OrdenIngreso::centavos($orden->total);
            $abonado += $abonos->where('estado', Abono::ESTADO_ACTIVO)
                ->sum(fn (Abono $a) => OrdenIngreso::centavos($a->monto));
        }

        $sinOrden = Titulo::where('beneficiario_id', $beneficiario->id)
            ->where('estado', '!=', Titulo::ESTADO_ANULADO)
            ->whereNotIn('id', $conOrdenVigente)
            ->with(['municipio', 'tipoTitulo'])
            ->orderBy('id')
            ->get();

        return $this->success([
            'beneficiario' => new BeneficiarioResource($beneficiario),
            'resumen' => [
                'ordenes_vigentes' => count($conOrdenVigente),
                'facturado' => OrdenIngreso::aMonto($facturado),
                'abonado' => OrdenIngreso::aMonto($abonado),
                'deuda' => OrdenIngreso::aMonto(max(0, $facturado - $abonado)),
            ],
            'ordenes' => OrdenIngresoResource::collection($ordenes)->resolve(),
            'titulos_sin_orden' => TituloResource::collection($sinOrden)->resolve(),
        ]);
    }
}
