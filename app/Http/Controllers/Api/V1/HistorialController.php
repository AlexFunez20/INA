<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\HistorialCambioResource;
use App\Models\HistorialCambio;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Consulta del historial de cambios (req. 40). Es solo lectura: no existe forma de editar ni borrar el historial.
 */
class HistorialController extends Controller
{
    use ApiResponse;

    //GET historial
    public function index(Request $request): JsonResponse
    {
        return $this->listar($request);
    }

    //GET historial/{modelo}/{id}
    public function registro(Request $request, string $modelo, int $id): JsonResponse
    {
        return $this->listar($request, $modelo, $id);
    }

    private function listar(Request $request, ?string $modelo = null, ?int $registroId = null): JsonResponse
    {
        $f = $request->validate([
            'modelo' => ['nullable', Rule::in(array_keys(HistorialCambio::MODELOS))],
            'registro_id' => ['nullable', 'integer', 'min:1'],
            'accion' => ['nullable', Rule::in(array_keys(HistorialCambio::ACCIONES))],
            'usuario_id' => ['nullable', 'integer', 'min:1'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ], [
            'modelo.in' => 'El tipo de registro no es válido.',
            'accion.in' => 'La acción no es válida.',
            'desde.date_format' => 'La fecha «desde» debe tener el formato AAAA-MM-DD.',
            'hasta.date_format' => 'La fecha «hasta» debe tener el formato AAAA-MM-DD.',
        ]);

        $modelo ??= $f['modelo'] ?? null;
        $registroId ??= $f['registro_id'] ?? null;

        // Las fechas se entienden en hora de Honduras; la base guarda en UTC.
        $zona = 'America/Tegucigalpa';

        $historial = HistorialCambio::with('usuario:id,name')
            ->when($modelo, fn ($q) => $q->where('modelo', $modelo))
            ->when($registroId, fn ($q) => $q->where('registro_id', $registroId))
            ->when($f['accion'] ?? null, fn ($q, $v) => $q->where('accion', $v))
            ->when($f['usuario_id'] ?? null, fn ($q, $v) => $q->where('usuario_id', $v))
            ->when($f['desde'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', \Illuminate\Support\Carbon::parse($v, $zona)->startOfDay()->utc()))
            ->when($f['hasta'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', \Illuminate\Support\Carbon::parse($v, $zona)->endOfDay()->utc()))
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 20), 1), 100));

        return $this->paginated($historial, HistorialCambioResource::class);
    }
}