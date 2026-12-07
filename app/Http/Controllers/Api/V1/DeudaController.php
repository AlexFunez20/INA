<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Abono;
use App\Models\Municipio;
use App\Models\OrdenIngreso;
use App\Models\TipoTitulo;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DeudaController extends Controller
{
    use ApiResponse;

    /**
     * Deuda total: lo que falta por pagar de todas las órdenes vigentes.
     * Se devuelve por concepto para poder decidir con el INA si "otros ingresos" entra o no en la deuda.
     */
    public function total(): JsonResponse
    {
        return $this->success($this->calcular());
    }

    public function saldoCartera(array $deuda, ?int $regional = null): string
    {
        $sinOrden = \App\Models\Titulo::query()->pendientesSinOrden()
            ->when($regional !== null, fn ($query) => $query->where('regional_id', $regional))
            ->toBase()->selectRaw('COALESCE(SUM(valor_tierra + gastos_admon), 0) AS saldo')->first()->saldo;

        return OrdenIngreso::aMonto(OrdenIngreso::centavos($deuda['total']) + OrdenIngreso::centavos($sinOrden));
    }

    public function calcular(?int $regional = null): array
    {
        $ordenes = OrdenIngreso::where('estado', '!=', OrdenIngreso::ESTADO_ANULADA)
            ->when($regional !== null, fn ($q) => $q->whereHas('titulo', fn ($t) => $t->where('regional_id', $regional)))
            ->toBase()
            ->selectRaw('COUNT(*) as cantidad,
                         COALESCE(SUM(valor_tierra),0) as valor_tierra,
                         COALESCE(SUM(gastos_admon),0) as gastos_admon,
                         COALESCE(SUM(otros_ingresos),0) as otros_ingresos')
            ->first();

        $abonos = Abono::where('estado', Abono::ESTADO_ACTIVO)
            ->whereHas('orden', fn ($q) => $q->where('estado', '!=', OrdenIngreso::ESTADO_ANULADA)
                ->when($regional !== null, fn ($orden) => $orden->whereHas('titulo', fn ($t) => $t->where('regional_id', $regional))))
            ->toBase()
            ->selectRaw('COALESCE(SUM(valor_tierra),0) as valor_tierra,
                         COALESCE(SUM(gastos_admon),0) as gastos_admon,
                         COALESCE(SUM(otros_ingresos),0) as otros_ingresos')
            ->first();

        $facturado = $abonado = $deuda = [];

        foreach (OrdenIngreso::CONCEPTOS as $c) {
            $f = OrdenIngreso::centavos($ordenes->$c);
            $a = OrdenIngreso::centavos($abonos->$c);

            $facturado[$c] = $f;
            $abonado[$c] = $a;
            $deuda[$c] = max(0, $f - $a);
        }

        $formato = fn (array $v) => collect($v)->map(fn ($x) => OrdenIngreso::aMonto($x))->all()
            + ['total' => OrdenIngreso::aMonto(array_sum($v))];

        return [
            'ordenes_vigentes' => (int) $ordenes->cantidad,
            'facturado' => $formato($facturado),
            'abonado' => $formato($abonado),
            'deuda' => $formato($deuda) + [
                    'total_sin_otros_ingresos' => OrdenIngreso::aMonto($deuda['valor_tierra'] + $deuda['gastos_admon']),
                ],
        ];
    }

    /** Deuda separada por municipio (salen los 8, aunque no tengan órdenes). */
    public function porMunicipio(): JsonResponse
    {
        return $this->success($this->agrupada('municipio_id', Municipio::orderBy('nombre')->get(['id', 'nombre'])));
    }

    /** Deuda separada por tipo de título (gratuitos, menores de 5 Has, y los títulos sin tipo). */
    public function porTipo(): JsonResponse
    {
        return $this->success($this->agrupada('tipo_titulo_id', TipoTitulo::orderBy('nombre')->get(['id', 'nombre']), 'Sin tipo'));
    }

    /**
     * Facturado, abonado y deuda por grupo (municipio o tipo), solo con órdenes y abonos vigentes.
     * Cada grupo trae valor de la tierra, gastos administrativos, otros ingresos y total.
     */
    private function agrupada(string $columna, Collection $catalogo, ?string $nombreSinGrupo = null): array
    {
        // $columna es siempre una constante de este controlador, nunca un dato del usuario.
        $suma = fn (string $alias) => collect(OrdenIngreso::CONCEPTOS)
            ->map(fn ($c) => "COALESCE(SUM({$alias}.{$c}),0) as {$c}")
            ->implode(', ');

        $facturado = DB::table('ordenes_ingreso as o')
            ->join('titulos as t', 't.id', '=', 'o.titulo_id')
            ->when(request()->attributes->get('regional_id'), fn ($q, $id) => $q->where('t.regional_id', $id))
            ->whereNull('o.deleted_at')
            ->where('o.estado', '!=', OrdenIngreso::ESTADO_ANULADA)
            ->groupBy("t.{$columna}")
            ->selectRaw("t.{$columna} as grupo, COUNT(*) as ordenes, ".$suma('o'))
            ->get()
            ->keyBy(fn ($f) => (string) ($f->grupo ?? 0));

        $abonado = DB::table('abonos as a')
            ->join('ordenes_ingreso as o', 'o.id', '=', 'a.orden_ingreso_id')
            ->join('titulos as t', 't.id', '=', 'o.titulo_id')
            ->when(request()->attributes->get('regional_id'), fn ($q, $id) => $q->where('t.regional_id', $id))
            ->whereNull('a.deleted_at')
            ->whereNull('o.deleted_at')
            ->where('a.estado', Abono::ESTADO_ACTIVO)
            ->where('o.estado', '!=', OrdenIngreso::ESTADO_ANULADA)
            ->groupBy("t.{$columna}")
            ->selectRaw("t.{$columna} as grupo, ".$suma('a'))
            ->get()
            ->keyBy(fn ($f) => (string) ($f->grupo ?? 0));

        $grupos = $catalogo->map(fn ($g) => ['id' => $g->id, 'nombre' => $g->nombre, 'clave' => (string) $g->id]);

        if ($nombreSinGrupo && $facturado->has('0')) {
            $grupos->push(['id' => null, 'nombre' => $nombreSinGrupo, 'clave' => '0']);
        }

        $sumaF = $sumaA = array_fill_keys(OrdenIngreso::CONCEPTOS, 0);
        $sumaOrdenes = 0;
        $filas = [];

        foreach ($grupos as $g) {
            $f = $this->centavos($facturado->get($g['clave']));
            $a = $this->centavos($abonado->get($g['clave']));
            $ordenes = (int) ($facturado->get($g['clave'])->ordenes ?? 0);

            foreach (OrdenIngreso::CONCEPTOS as $c) {
                $sumaF[$c] += $f[$c];
                $sumaA[$c] += $a[$c];
            }
            $sumaOrdenes += $ordenes;

            $filas[] = ['id' => $g['id'], 'nombre' => $g['nombre']] + $this->armar($f, $a, $ordenes);
        }

        return [
            'filas' => $filas,
            'total_general' => $this->armar($sumaF, $sumaA, $sumaOrdenes),
        ];
    }

    private function centavos(?object $fila): array
    {
        return collect(OrdenIngreso::CONCEPTOS)
            ->mapWithKeys(fn ($c) => [$c => OrdenIngreso::centavos($fila->$c ?? 0)])
            ->all();
    }

    private function armar(array $facturado, array $abonado, int $ordenes): array
    {
        $deuda = [];

        foreach (OrdenIngreso::CONCEPTOS as $c) {
            $deuda[$c] = max(0, $facturado[$c] - $abonado[$c]);
        }

        return [
            'ordenes' => $ordenes,
            'facturado' => $this->formato($facturado),
            'abonado' => $this->formato($abonado),
            'deuda' => $this->formato($deuda),
        ];
    }

    private function formato(array $v): array
    {
        return collect($v)->map(fn ($x) => OrdenIngreso::aMonto($x))->all()
            + ['total' => OrdenIngreso::aMonto(array_sum($v))];
    }
}
