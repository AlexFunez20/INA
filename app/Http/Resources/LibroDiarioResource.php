<?php

namespace App\Http\Resources;

use App\Models\OrdenIngreso;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Una fila del libro diario: un recibo (abono) con los datos de su título y beneficiario. */
class LibroDiarioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $orden = $this->orden;
        $titulo = $orden?->titulo;
        $beneficiario = $titulo?->beneficiario;

        return [
            'id' => $this->id,
            'banco' => $this->banco,
            'numero_recibo' => $this->numero_recibo,
            'fecha' => $this->fecha?->format('Y-m-d'),
            // Los recibos anulados salen en el libro marcados como NULO y no suman en los totales
            'nulo' => $this->estado === 'anulado',
            'estado' => $this->estado,
            'estado_cobro' => $this->estado === 'anulado' ? 'anulado'
                : ($orden?->estado === OrdenIngreso::ESTADO_PAGADA ? 'pagado' : 'activo'),
            'motivo_anulacion' => $this->motivo_anulacion,
            'beneficiario' => $beneficiario?->nombre,
            'identidad' => $beneficiario?->identidad,
            'rtn' => $beneficiario?->rtn,
            'expediente' => $titulo?->expediente,
            'area_has' => $titulo?->area_has,
            'valor_tierra' => $this->valor_tierra,
            'gastos_admon' => $this->gastos_admon,
            'otros_ingresos' => $this->otros_ingresos,
            'total' => $this->monto,
            'telefono' => $beneficiario?->telefono,
            'orden_numero' => $orden?->numero,
        ];
    }
}
