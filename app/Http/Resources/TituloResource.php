<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TituloResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'regional_nombre' => $this->whenHas('regional_nombre'),
            'fecha_alta' => $this->whenHas('regional_nombre', fn () => $this->created_at?->toDateString()),
            'fecha_ingreso' => $this->when($this->relationLoaded('entradaInventario'),
                fn () => ($this->entradaInventario?->fecha ?? ($this->importado_inventario ? null : $this->created_at))?->toDateString()),
            'numero' => $this->numero,
            'expediente' => $this->expediente,
            'estado' => $this->estado,
            'beneficiario' => new BeneficiarioResource($this->whenLoaded('beneficiario')),
            'municipio' => $this->whenLoaded('municipio', fn () => [
                'id' => $this->municipio->id,
                'nombre' => $this->municipio->nombre,
            ]),
            'tipo_titulo' => $this->whenLoaded('tipoTitulo', fn () => [
                'id' => $this->tipoTitulo->id,
                'nombre' => $this->tipoTitulo->nombre,
            ]),
            'aldea' => $this->aldea,
            'area_has' => $this->area_has,
            'fecha_incoado' => $this->fecha_incoado?->format('Y-m-d'),
            'fecha_emision' => $this->fecha_emision?->format('Y-m-d'),
            'valor_tierra' => $this->valor_tierra,
            'gastos_admon' => $this->gastos_admon,
            'total' => $this->total,
            'saldo_pendiente' => $this->whenLoaded('ordenIngresoVigente', fn ($orden) => $orden->saldo()),
            'ubicacion_fisica' => $this->ubicacion_fisica,
            'observaciones' => $this->observaciones,
            'cartera_empresa_excel' => $this->cartera_empresa_excel,
            'motivo_anulacion' => $this->motivo_anulacion,
            'registro_propiedad' => [
                'numero' => $this->reg_prop_numero,
                'tomo' => $this->reg_prop_tomo,
                'fecha' => $this->reg_prop_fecha?->format('Y-m-d'),
            ],
            'registro_ina' => [
                'numero' => $this->ina_numero,
                'lista' => $this->ina_lista,
                'rollo' => $this->ina_rollo,
                'fecha' => $this->ina_fecha?->format('Y-m-d'),
            ],
        ];
    }
}
