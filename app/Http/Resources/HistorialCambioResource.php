<?php

namespace App\Http\Resources;

use App\Models\HistorialCambio;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HistorialCambioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fecha' => $this->created_at->copy()->timezone('America/Tegucigalpa')->format('Y-m-d H:i:s'),
            'modelo' => $this->modelo,
            'modelo_nombre' => HistorialCambio::MODELOS[$this->modelo] ?? $this->modelo,
            'registro_id' => $this->registro_id,
            'accion' => $this->accion,
            'accion_nombre' => HistorialCambio::ACCIONES[$this->accion] ?? $this->accion,
            'motivo' => $this->motivo,
            'usuario' => $this->usuario ? ['id' => $this->usuario->id, 'nombre' => $this->usuario->name] : null,
            'cambios' => collect($this->cambios ?? [])->map(fn ($c, $campo) => [
                'campo' => $campo,
                'etiqueta' => HistorialCambio::ETIQUETAS[$campo] ?? $campo,
                'antes' => $c['antes'] ?? null,
                'despues' => $c['despues'] ?? null,
            ])->values()->all(),
        ];
    }
}