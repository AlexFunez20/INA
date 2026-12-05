<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\BeneficiarioRequest;
use App\Http\Resources\BeneficiarioResource;
use App\Models\Beneficiario;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BeneficiarioController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'buscar' => ['nullable', 'string'],
            'tipo' => ['nullable', 'string'],
        ]);

        $beneficiarios = Beneficiario::query()
            ->when(filled($filters['buscar'] ?? null), function ($query) use ($filters) {
                $term = $filters['buscar'];

                $query->where(fn ($query) => $query->where('nombre', 'like', "%{$term}%")
                    ->orWhere('identidad', 'like', "%{$term}%")
                    ->orWhere('rtn', 'like', "%{$term}%"));
            })
            ->when($filters['tipo'] ?? null, fn ($query, $tipo) => $query->where('tipo', $tipo))
            ->orderBy('nombre')
            ->orderBy('id')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return $this->paginated($beneficiarios, BeneficiarioResource::class);
    }

    public function store(BeneficiarioRequest $request): JsonResponse
    {
        $beneficiario = Beneficiario::create($request->validated());

        return $this->success(new BeneficiarioResource($beneficiario->refresh()), 'Beneficiario creado.', 201);
    }

    public function show(Beneficiario $beneficiario): JsonResponse
    {
        return $this->success(new BeneficiarioResource($beneficiario));
    }

    public function update(BeneficiarioRequest $request, Beneficiario $beneficiario): JsonResponse
    {
        $beneficiario->update($request->validated());

        return $this->success(new BeneficiarioResource($beneficiario), 'Beneficiario actualizado.');
    }

    public function destroy(Beneficiario $beneficiario): JsonResponse
    {
        if ($beneficiario->titulos()->exists()) {
            return $this->error('No se puede eliminar: el beneficiario tiene títulos.', 409);
        }

        $beneficiario->delete();

        return $this->success(null, 'Beneficiario eliminado.');
    }
}
