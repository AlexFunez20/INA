<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AbonoRequest;
use App\Http\Requests\AnularRegistroRequest;
use App\Http\Resources\AbonoResource;
use App\Models\Abono;
use App\Models\OrdenIngreso;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AbonoController extends Controller
{
    use ApiResponse;

    private const ETIQUETAS = [
        'valor_tierra' => 'valor de la tierra',
        'gastos_admon' => 'gastos administrativos',
        'otros_ingresos' => 'otros ingresos',
    ];

    /** Abonos de una orden con el saldo después de cada uno, más el resumen de la orden. */
    public function index(OrdenIngreso $orden): JsonResponse
    {
        return $this->success([
            'orden' => $this->resumen($orden),
            'abonos' => AbonoResource::collection($orden->abonosConSaldo())->resolve(),
        ]);
    }

    public function store(AbonoRequest $request, OrdenIngreso $orden): JsonResponse
    {
        return DB::transaction(function () use ($request, $orden) {
            // Se vuelve a leer la orden bloqueada para que dos abonos a la vez no pasen del saldo.
            $orden = OrdenIngreso::lockForUpdate()->findOrFail($orden->id);

            if ($orden->estado === OrdenIngreso::ESTADO_ANULADA) {
                return $this->error('La orden está anulada y no admite abonos.', 422);
            }

            if ($orden->estado === OrdenIngreso::ESTADO_PAGADA) {
                return $this->error('La orden ya está pagada y no admite más abonos.', 422);
            }

            $datos = $request->validated();
            $saldos = $orden->saldosCentavos();
            $errores = [];

            foreach (OrdenIngreso::CONCEPTOS as $concepto) {
                $monto = OrdenIngreso::centavos($datos[$concepto]);

                if ($monto > $saldos[$concepto]) {
                    $errores[$concepto] = [sprintf(
                        'El abono de %s (Lps. %s) es mayor que lo que falta pagar (Lps. %s).',
                        self::ETIQUETAS[$concepto],
                        OrdenIngreso::aMonto($monto),
                        OrdenIngreso::aMonto($saldos[$concepto])
                    )];
                }
            }

            if ($errores) {
                throw ValidationException::withMessages($errores);
            }

            $abono = $orden->abonos()->create($datos);
            $orden->recalcularEstado();

            return $this->success([
                'abono' => new AbonoResource($abono->refresh()),
                'orden' => $this->resumen($orden),
            ], 'Abono registrado.', 201);
        });
    }

    public function anular(AnularRegistroRequest $request, Abono $abono): JsonResponse
    {
        return DB::transaction(function () use ($request, $abono) {
            $abono = Abono::lockForUpdate()->findOrFail($abono->id);

            if ($abono->estado === Abono::ESTADO_ANULADO) {
                return $this->error('El abono ya está anulado.', 422);
            }

            $abono->forceFill([
                'estado' => Abono::ESTADO_ANULADO,
                'motivo_anulacion' => $request->validated('motivo'),
            ])->save();

            // El saldo y el estado de la orden se vuelven a calcular con los abonos que quedan vigentes.
            $orden = OrdenIngreso::findOrFail($abono->orden_ingreso_id);
            $orden->recalcularEstado();

            return $this->success([
                'abono' => new AbonoResource($abono),
                'orden' => $this->resumen($orden),
            ], 'Abono anulado.');
        });
    }

    private function resumen(OrdenIngreso $orden): array
    {
        return [
            'id' => $orden->id,
            'numero' => $orden->numero,
            'estado' => $orden->estado,
            'total' => $orden->total,
            'total_abonado' => $orden->totalAbonado(),
            'saldo' => $orden->saldo(),
        ];
    }
}
