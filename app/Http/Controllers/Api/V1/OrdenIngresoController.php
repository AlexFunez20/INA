<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnularRegistroRequest;
use App\Http\Requests\OrdenIngresoRequest;
use App\Http\Resources\OrdenIngresoResource;
use App\Models\Abono;
use App\Models\OrdenIngreso;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrdenIngresoController extends Controller
{
    use ApiResponse;

    private const RELACIONES = ['titulo.beneficiario', 'titulo.municipio', 'titulo.tipoTitulo'];

    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string'],
            'estado' => ['nullable', 'string'],
            'titulo_id' => ['nullable', 'integer', 'min:1'],
            'beneficiario_id' => ['nullable', 'integer', 'min:1'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $ordenes = OrdenIngreso::with(self::RELACIONES)
            ->withSum(['abonos as total_abonado' => fn ($q) => $q->where('estado', Abono::ESTADO_ACTIVO)], 'monto')
            ->filtrar($filtros)
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate(min(max($request->integer('per_page', 15), 1), 100));

        return $this->paginated($ordenes, OrdenIngresoResource::class);
    }

    public function store(OrdenIngresoRequest $request): JsonResponse
    {
        $orden = OrdenIngreso::create($request->validated());

        return $this->success(
            new OrdenIngresoResource($orden->refresh()->load(self::RELACIONES)),
            'Orden de ingreso registrada.',
            201
        );
    }

    public function show(OrdenIngreso $orden): JsonResponse
    {
        $orden->load(self::RELACIONES)->setRelation('abonos', $orden->abonosConSaldo());

        return $this->success(new OrdenIngresoResource($orden));
    }

    public function anular(AnularRegistroRequest $request, OrdenIngreso $orden): JsonResponse
    {
        return DB::transaction(function () use ($request, $orden) {
            $orden = OrdenIngreso::lockForUpdate()->findOrFail($orden->id);

            if ($orden->estado === OrdenIngreso::ESTADO_ANULADA) {
                return $this->error('La orden ya está anulada.', 422);
            }

            $conAbonos = $orden->abonos()->where('estado', Abono::ESTADO_ACTIVO)->exists();

            if ($conAbonos) {
                return $this->error('La orden tiene abonos vigentes. Anule primero los abonos.', 422);
            }

            $orden->forceFill([
                'estado' => OrdenIngreso::ESTADO_ANULADA,
                'motivo_anulacion' => $request->validated('motivo'),
            ])->save();

            return $this->success(new OrdenIngresoResource($orden->load(self::RELACIONES)), 'Orden anulada.');
        });
    }
}
