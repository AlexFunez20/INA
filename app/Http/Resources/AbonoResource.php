<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AbonoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'orden_ingreso_id' => $this->orden_ingreso_id,
            'banco' => $this->banco,
            'numero_recibo' => $this->numero_recibo,
            'fecha' => $this->fecha?->format('Y-m-d'),
            'valor_tierra' => $this->valor_tierra,
            'gastos_admon' => $this->gastos_admon,
            'otros_ingresos' => $this->otros_ingresos,
            'monto' => $this->monto,
            'forma_pago' => $this->forma_pago,
            'descripcion' => $this->descripcion,
            'estado' => $this->estado,
            'motivo_anulacion' => $this->motivo_anulacion,
            // Saldo de la orden después de este abono (null si no se calculó). Lo usa la tarjeta control de pago.
            'saldo_despues' => $this->saldo_despues,
        ];
    }
}
