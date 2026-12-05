<?php

namespace App\Services;

use App\Models\Abono;
use App\Models\OrdenIngreso;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Calcula saldo y mora de cada orden de ingreso a una fecha de corte.
 *
 * Reglas (salen del Excel del INA):
 *  - Monto del título = valor de la tierra + gastos administrativos (otros ingresos no entra).
 *  - Días = fecha de corte menos fecha base; años = días / 360.
 *    Fecha base: fecha incoado en individuales y fecha del título (emisión) en empresas campesinas.
 *  - Contado: la mora es el saldo completo.
 *  - Crédito: mora = cuota x años - pagado. Con mínimo 0 y tope en el saldo.
 *  - Valor de la cuota = monto del título / número de cuotas.
 *
 * Solo se toman en cuenta órdenes no anuladas y abonos vigentes con fecha menor o igual al corte.
 * El sistema no guarda la fecha en que se anuló un registro, por eso una anulación posterior al
 * corte ya no se cuenta como si el registro hubiera existido.
 */
class MoraService
{
    public const TIPO_PERSONA = 'persona';
    public const TIPO_EMPRESA = 'empresa_campesina';
    public const RANGO_SIN_FECHA = 'sin_fecha';
    public const RANGO_VENCIDOS = 'vencidos';

    /** Filas con saldo pendiente a la fecha de corte, una por orden. */
    public function calcular(CarbonInterface $corte): Collection
    {
        $fecha = $corte->toDateString();

        $ordenes = OrdenIngreso::query()
            ->with(['titulo.beneficiario', 'titulo.municipio'])
            ->where('estado', '!=', OrdenIngreso::ESTADO_ANULADA)
            ->whereDate('fecha', '<=', $fecha)
            ->get();

        $pagado = DB::table('abonos as a')
            ->join('ordenes_ingreso as o', 'o.id', '=', 'a.orden_ingreso_id')
            ->whereNull('a.deleted_at')
            ->whereNull('o.deleted_at')
            ->where('a.estado', Abono::ESTADO_ACTIVO)
            ->where('o.estado', '!=', OrdenIngreso::ESTADO_ANULADA)
            ->whereDate('a.fecha', '<=', $fecha)
            ->groupBy('a.orden_ingreso_id')
            ->selectRaw('a.orden_ingreso_id as id, COALESCE(SUM(a.valor_tierra),0) as t, COALESCE(SUM(a.gastos_admon),0) as g')
            ->get()
            ->keyBy('id');

        return $ordenes
            ->map(fn (OrdenIngreso $o) => $this->fila($o, $pagado->get($o->id), $corte))
            ->filter(fn (array $f) => $f['saldo_c'] > 0)
            ->values();
    }

    private function fila(OrdenIngreso $orden, ?object $pagado, CarbonInterface $corte): array
    {
        $titulo = $orden->titulo;
        $benef = $titulo?->beneficiario;
        $empresa = $benef?->tipo === self::TIPO_EMPRESA;

        $monto = OrdenIngreso::centavos($orden->valor_tierra) + OrdenIngreso::centavos($orden->gastos_admon);
        $abonado = OrdenIngreso::centavos($pagado->t ?? 0) + OrdenIngreso::centavos($pagado->g ?? 0);
        $saldo = max(0, $monto - $abonado);

        $base = $empresa
            ? ($titulo?->fecha_emision ?? $titulo?->fecha_incoado)
            : ($titulo?->fecha_incoado ?? $titulo?->fecha_emision);

        $dias = $anios = null;
        if ($base) {
            $dias = max(0, (int) $base->copy()->startOfDay()->diffInDays($corte->copy()->startOfDay(), false));
            $anios = $dias / config('mora.dias_anio');
        }

        $cuota = null;
        if ($orden->forma_pago === OrdenIngreso::FORMA_CREDITO && $orden->num_cuotas) {
            $cuota = (int) round($monto / $orden->num_cuotas);
        }

        return [
            'orden_id' => $orden->id,
            'numero' => $orden->numero,
            'titulo_id' => $titulo?->id,
            'expediente' => $titulo?->expediente,
            'beneficiario' => $benef?->nombre,
            'tipo_beneficiario' => $empresa ? self::TIPO_EMPRESA : self::TIPO_PERSONA,
            'municipio_id' => $titulo?->municipio_id,
            'municipio' => $titulo?->municipio?->nombre,
            'forma_pago' => $orden->forma_pago,
            'fecha_base' => $base?->format('Y-m-d'),
            'dias' => $dias,
            'anios' => $anios === null ? null : round($anios, 4),
            'rango' => $this->rango($anios),
            'monto_c' => $monto,
            'abonado_c' => $abonado,
            'saldo_c' => $saldo,
            'cuota_c' => $cuota,
            'mora_c' => $this->mora($orden, $monto, $saldo, $abonado, $cuota, $anios),
        ];
    }

    private function mora(OrdenIngreso $orden, int $monto, int $saldo, int $abonado, ?int $cuota, ?float $anios): int
    {
        if ($orden->forma_pago !== OrdenIngreso::FORMA_CREDITO) {
            return $saldo;
        }

        // Sin fecha base no se puede saber cuánto tiempo ha pasado.
        if ($cuota === null || $anios === null) {
            return 0;
        }

        $porAnio = config('mora.cuotas_por_anio')[strtolower((string) $orden->tipo_cuota)] ?? 1;
        $debiaPagar = (int) round($cuota * $anios * $porAnio);

        return min($saldo, max(0, $debiaPagar - $abonado));
    }

    /** Clave del rango de antigüedad: menos_5, 5_10, 10_15, 15_20, vencidos o sin_fecha. */
    public function rango(?float $anios): string
    {
        if ($anios === null) {
            return self::RANGO_SIN_FECHA;
        }

        foreach (array_keys($this->rangos(false)) as $clave) {
            [$inferior, $superior] = $this->limitesDe($clave);

            if ($anios >= $inferior && $anios < $superior) {
                return $clave;
            }
        }

        return self::RANGO_VENCIDOS;
    }

    /**
     * Rangos en orden con su etiqueta. Los límites de config que no sean menores al punto de
     * "vencidos" se ignoran, así el criterio de vencidos puede cambiar sin romper los rangos.
     */
    public function rangos(bool $conExtras = true): array
    {
        $vencido = (int) config('mora.vencido_anios');
        $limites = array_values(array_filter(config('mora.limites'), fn ($l) => $l < $vencido));
        $limites[] = $vencido;

        $rangos = [];
        $inferior = null;

        foreach ($limites as $limite) {
            $rangos[$inferior === null ? "menos_{$limite}" : "{$inferior}_{$limite}"] =
                $inferior === null ? "Menos de {$limite} años" : "De {$inferior} a {$limite} años";
            $inferior = $limite;
        }

        if ($conExtras) {
            $rangos[self::RANGO_VENCIDOS] = 'Vencidos totalmente';
            $rangos[self::RANGO_SIN_FECHA] = 'Sin fecha de referencia';
        }

        return $rangos;
    }

    /** [inferior, superior) en años de una clave de rango como "5_10" o "menos_5". */
    private function limitesDe(string $clave): array
    {
        [$a, $b] = array_pad(explode('_', $clave), 2, null);

        return $a === 'menos' ? [0, (int) $b] : [(int) $a, (int) $b];
    }
}
