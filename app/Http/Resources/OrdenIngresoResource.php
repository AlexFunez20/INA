<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrdenIngresoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'numero' => $this->numero,
            'fecha' => $this->fecha?->format('Y-m-d'),
            'estado' => $this->estado,
            'titulo' => new TituloResource($this->whenLoaded('titulo')),
            'valor_tierra' => $this->valor_tierra,
            'gastos_admon' => $this->gastos_admon,
            'otros_ingresos' => $this->otros_ingresos,
            'total' => $this->total,
            'forma_pago' => $this->forma_pago,
            'num_cuotas' => $this->num_cuotas,
            'tipo_cuota' => $this->tipo_cuota,
            'valor_cuota' => $this->valorCuota(),
            'total_abonado' => $this->totalAbonado(),
            'saldo' => $this->saldo(),
            'observaciones' => $this->observaciones,
            'motivo_anulacion' => $this->motivo_anulacion,
            'abonos' => AbonoResource::collection($this->whenLoaded('abonos')),
        ];
    }
}
