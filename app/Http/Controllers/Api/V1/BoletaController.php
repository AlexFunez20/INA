<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CuentaBancaria;
use App\Models\OrdenIngreso;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BoletaController extends Controller
{
    use ApiResponse;

    private const ETIQUETAS = [
        'valor_tierra' => 'valor de la tierra',
        'gastos_admon' => 'gastos administrativos',
        'otros_ingresos' => 'otros ingresos',
    ];

    /**
     * Datos para armar la boleta de pago BANADESA de una orden (el PDF lo genera Jose Daniel con esto).
     *
     * Por defecto la boleta cobra lo que falta por pagar. Si se envía valor_tierra, gastos_admon u
     * otros_ingresos en la URL, solo se cobra lo indicado (por ejemplo, una cuota), sin pasar del saldo.
     * El concepto de pago es texto libre (opcional); pendiente de confirmar con el INA si debe ser una lista fija.
     */
    public function show(Request $request, OrdenIngreso $orden): JsonResponse
    {
        $datos = $request->validate([
            'concepto' => ['nullable', 'string', 'max:255'],
            'valor_tierra' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'gastos_admon' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'otros_ingresos' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
        ]);

        if ($orden->estado === OrdenIngreso::ESTADO_ANULADA) {
            return $this->error('La orden está anulada y no genera boleta.', 422);
        }

        $saldos = $orden->saldosCentavos();

        if (array_sum($saldos) <= 0) {
            return $this->error('La orden ya está pagada: no hay nada por cobrar.', 422);
        }

        $pidioMonto = collect(OrdenIngreso::CONCEPTOS)->contains(fn ($c) => filled($datos[$c] ?? null));
        $montos = [];
        $errores = [];

        foreach (OrdenIngreso::CONCEPTOS as $c) {
            $montos[$c] = $pidioMonto ? OrdenIngreso::centavos($datos[$c] ?? 0) : $saldos[$c];

            if ($montos[$c] > $saldos[$c]) {
                $errores[$c] = [sprintf(
                    'La boleta cobra %s por Lps. %s y solo faltan Lps. %s.',
                    self::ETIQUETAS[$c],
                    OrdenIngreso::aMonto($montos[$c]),
                    OrdenIngreso::aMonto($saldos[$c])
                )];
            }
        }

        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        if (array_sum($montos) <= 0) {
            throw ValidationException::withMessages(['valor_tierra' => ['La boleta debe cobrar un monto mayor que cero.']]);
        }

        $orden->load('titulo.beneficiario', 'titulo.municipio');
        $titulo = $orden->titulo;
        $beneficiario = $titulo->beneficiario;
        $cuentas = CuentaBancaria::all()->keyBy('concepto');

        $lineas = collect(OrdenIngreso::CONCEPTOS)->map(fn ($c) => [
            'concepto' => $c,
            'cuenta' => $cuentas->get($c)?->numero_cuenta,
            'descripcion' => $cuentas->get($c)?->nombre,
            'banco' => $cuentas->get($c)?->banco,
            'valor' => OrdenIngreso::aMonto($montos[$c]),
        ])->all();

        $extension = rtrim(rtrim((string) $titulo->area_has, '0'), '.');

        return $this->success([
            // Honduras no usa horario de verano; se fija la zona porque la app trabaja en UTC.
            'fecha' => now('America/Tegucigalpa')->format('Y-m-d'),
            'nombre' => $beneficiario->nombre,
            'concepto_pago' => $datos['concepto'] ?? 'Pago de título de propiedad, expediente '.$titulo->expediente,
            'ubicacion' => collect([$titulo->aldea, $titulo->municipio?->nombre])->filter()->implode(', '),
            'extension' => ($extension === '' ? '0' : $extension).' Has',
            'incoado' => $titulo->fecha_incoado?->format('Y-m-d'),
            'emitido' => $titulo->fecha_emision?->format('Y-m-d'),
            'dni' => $beneficiario->identidad,
            'cel' => $beneficiario->telefono,
            'exp_no' => $titulo->expediente,
            'lineas' => $lineas,
            'total_a_pagar' => OrdenIngreso::aMonto(array_sum($montos)),
            'orden' => [
                'id' => $orden->id,
                'numero' => $orden->numero,
                'saldo' => $orden->saldo(),
            ],
        ]);
    }
}
