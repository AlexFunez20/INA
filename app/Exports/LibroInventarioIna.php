<?php

namespace App\Exports;

use App\Http\Controllers\Api\V1\MoraController;
use App\Http\Controllers\Api\V1\ResumenMensualController;
use App\Models\Abono;
use App\Models\MovimientoInventario;
use App\Models\Titulo;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class LibroInventarioIna implements WithMultipleSheets
{
    public function __construct(
        private readonly InventarioExport $inventario,
        private readonly Request $request,
        private readonly string $regional,
        private readonly string $corte,
        private readonly array $fechas,
        private readonly bool $consolidado = false,
    ) {}

    public function sheets(): array
    {
        $titulos = $this->inventario->query()->get();
        $filas = $titulos->map(fn (Titulo $titulo) => $this->inventario->map($titulo));
        $empresas = $titulos->filter(fn (Titulo $titulo) => $titulo->beneficiario?->tipo === 'empresa_campesina');
        $porEstado = $titulos->groupBy('estado');
        $entradas = MovimientoInventario::query()->where('tipo', MovimientoInventario::ENTRADA)
            ->whereIn('titulo_id', Titulo::query()->select('titulos.id'))
            ->orderByDesc('fecha')->pluck('fecha', 'titulo_id');

        $mora = app(MoraController::class);
        $alDia = collect($mora->empresasAlDia($this->request)->getData(true)['data'])->keyBy('id');
        $antiguedad = $mora->antiguedad($this->request)->getData(true)['data'];
        $mensual = app(ResumenMensualController::class)($this->request)->getData(true)['data'];
        $cartera = $titulos->whereIn('estado', [Titulo::ESTADO_EN_EXISTENCIA, Titulo::ESTADO_PAGADO_NO_ENTREGADO]);

        $datos = [
            'INVENTARIO' => $filas->map(fn ($fila) => array_slice($fila, 0, 26)),
            'Invent EACP' => $empresas->map(fn (Titulo $titulo, int $i) => $this->empresa($titulo, $filas[$i]))->values(),
            'BALANCE' => $this->balance($cartera),
            'Titulos Nuevos' => $titulos->map(function (Titulo $titulo, int $i) use ($filas, $entradas) {
                $fecha = $entradas->get($titulo->id) ?? $titulo->created_at;
                if ($fecha?->format('Y-m') !== substr($this->corte, 0, 7)) {
                    return null;
                }
                [$numero, $nombre, $expediente, , $municipio, $aldea, $area, $incoado, $emision, $tierra, $gastos, $total] = $filas[$i];

                return [$numero, $nombre, $expediente, $aldea, $municipio, $area, $incoado, $emision,
                    $tierra, $gastos, $total, null, $titulo->beneficiario?->sexo, $this->fecha($fecha)];
            })->filter()->values(),
            'TIT.RECIB Y ENTREG' => $this->mensual(collect($mensual['grupos'])),
            'MORA' => $this->antiguedad($antiguedad),
            'Tit Entregados' => $porEstado->get(Titulo::ESTADO_ENTREGADO, collect())->map(function (Titulo $titulo) {
                [$numero, $nombre, $expediente, $id, $municipio, $aldea, $area, $incoado, $emision, $tierra, $gastos, $total] = $this->inventario->map($titulo);

                return [null, $numero, $nombre, $expediente, null, $id, $municipio, $expediente,
                    $aldea, $area, $incoado, null, $emision, $tierra, $gastos, $total];
            }),
            'TIT PAGADOS NO ENTREG' => $porEstado->get(Titulo::ESTADO_PAGADO_NO_ENTREGADO, collect())
                ->map(fn (Titulo $titulo) => array_slice($this->inventario->map($titulo), 0, 26)),
            'LIBRO DIARIO' => $this->consolidado ? iterator_to_array($this->libroDiario()) : $this->libroDiario(),
            'EMPRESAS AL DIA CON LOS PAGOS' => $empresas->filter(fn (Titulo $titulo) => $alDia->has($titulo->beneficiario_id) && $titulo->ordenIngresoVigente)
                ->values()->map(function (Titulo $titulo, int $i) {
                    $orden = $titulo->ordenIngresoVigente;

                    return [$i + 1, $titulo->beneficiario->nombre, $titulo->expediente, $this->fecha($orden->fecha),
                        $orden->numero, (float) $titulo->area_has, (float) $orden->saldo(),
                        (float) $orden->valor_tierra, (float) $orden->gastos_admon,
                        (float) $orden->valor_tierra + (float) $orden->gastos_admon];
                }),
            'TITULOS EN TEGUS' => $porEstado->get(Titulo::ESTADO_EN_IP, collect())->map(function (Titulo $titulo) {
                $fila = $this->inventario->map($titulo);

                return [...array_slice($fila, 0, 17), $fila[34], ...array_slice($fila, 17, 9)];
            }),
        ];
        $datos['RESUMEN'] = $datos['INVENTARIO'];

        $estructura = json_decode(file_get_contents(resource_path('inventario-ina-estructura.json')), true, flags: JSON_THROW_ON_ERROR);
        $fechaCorte = \Illuminate\Support\Carbon::parse($this->corte)->locale('es')->translatedFormat('j \d\e F \d\e Y');
        $encabezadoInventario = [
            'C5' => 'REGIONAL DE: '.mb_strtoupper($this->regional),
            'B6' => mb_strtoupper('Saldos al '.$fechaCorte),
        ];
        $encabezados = [
            'INVENTARIO' => $encabezadoInventario,
            'RESUMEN' => $encabezadoInventario,
            'Invent EACP' => ['B3' => $this->regional],
            'BALANCE' => ['B6' => $this->regional],
            'TIT.RECIB Y ENTREG' => ['B4' => $this->regional.' · '.$mensual['anio']],
            'MORA' => ['B5' => $this->regional.' · '.$this->corte],
            'TITULOS EN TEGUS' => ['C5' => $this->regional],
        ];

        $estructura['TIT PAGADOS NO ENTREG']['inicio'] = 4;
        $estructura['TIT PAGADOS NO ENTREG']['cabeceras'] = array_combine(
            array_map(fn ($i) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i).'3', range(1, 26)),
            array_map(fn ($texto) => [$texto], array_slice($this->inventario->headings()[8], 0, 26)),
        );

        $estilos = json_decode(file_get_contents(resource_path('inventario-ina-estilos.json')), true, flags: JSON_THROW_ON_ERROR);

        if ($this->consolidado) {
            $estructura['INVENTARIO']['anchos']['AA'] = 17;
            $estructura['INVENTARIO']['cabeceras']['AA9'] = ['Fecha de alta'];
            $datos['INVENTARIO'] = $titulos->map(fn (Titulo $titulo, int $i) => [
                ...array_slice($filas[$i], 0, 26), $this->fecha($titulo->created_at?->copy()->startOfDay()),
            ]);
        }

        return collect($estructura)->map(fn ($hoja, $nombre) => new HojaInventarioIna(
            $nombre, $hoja, $datos[$nombre] ?? [], $encabezados[$nombre] ?? [], $estilos,
            consolidado: $this->consolidado && $nombre === 'INVENTARIO',
        ))->values()->all();
    }

    private function fecha(mixed $fecha): ?float
    {
        return $fecha === null ? null : Date::dateTimeToExcel($fecha);
    }

    private function empresa(Titulo $titulo, array $fila): array
    {
        $orden = $titulo->ordenIngresoVigente;

        return [null, $fila[0], $fila[1], $fila[3] ?: $fila[26], $fila[2], $fila[4], $fila[5],
            $titulo->beneficiario?->sexo, $fila[11], $fila[32], $fila[7], null, $fila[6], $fila[8],
            $this->fecha($orden?->fecha), $orden?->forma_pago, $fila[9], $fila[10], $fila[34], $fila[33],
            ...array_slice($fila, 12, 5), $fila[25],
            null, null, null, null, $fila[28], null, null, null, null, null, null, null, null,
            $fila[18], null, null, $fila[19], $fila[21], $fila[22], $fila[20], $fila[25]];
    }

    private function libroDiario(): iterable
    {
        $abonos = Abono::libroDiario($this->fechas)->with('orden.titulo.beneficiario')->orderBy('fecha')->orderBy('id');
        foreach ($abonos->lazy() as $i => $abono) {
            $titulo = $abono->orden?->titulo;
            $beneficiario = $titulo?->beneficiario;
            $nota = $abono->estado === Abono::ESTADO_ANULADO ? trim('Anulado. '.$abono->descripcion) : $abono->descripcion;

            yield [$i + 1, $this->fecha($abono->fecha), $abono->numero_recibo, $beneficiario?->nombre,
                $beneficiario?->identidad ?: $beneficiario?->rtn, $titulo ? (float) $titulo->area_has : null,
                (float) $abono->valor_tierra, (float) $abono->gastos_admon, (float) $abono->otros_ingresos,
                (float) $abono->monto, $beneficiario?->telefono, $nota];
        }
    }

    private function balance(Collection $titulos): array
    {
        $filas = [];
        foreach ([$titulos->where('area_has', '<=', 5), $titulos->where('area_has', '>', 5)] as $bloque => $grupo) {
            if ($bloque === 1) {
                $filas[] = [null, 'MAYORES DE 5 HAS. POR MUNICIPIO'];
                $filas[] = [null, 'Municipios', 'No. Tit.', 'Has.', 'Valor tierra', 'Gastos adm.', 'Total'];
            }
            $municipios = $grupo->groupBy(fn (Titulo $titulo) => $titulo->municipio?->nombre ?? 'Sin municipio')->sortKeys();
            foreach ($municipios->put('TOTAL', $grupo) as $nombre => $municipio) {
                $tierra = (float) $municipio->sum('valor_tierra');
                $gastos = (float) $municipio->sum('gastos_admon');
                if ($bloque === 1) {
                    $filas[] = [null, $nombre, $municipio->count(), (float) $municipio->sum('area_has'), $tierra, $gastos, $tierra + $gastos];
                    continue;
                }
                $gratis = $municipio->filter(fn (Titulo $titulo) => str_contains(mb_strtolower($titulo->tipoTitulo?->nombre ?? ''), 'gratuit'));
                $menores = $municipio->diff($gratis);
                $filas[] = [null, $nombre, $municipio->count(), $gratis->count(), (float) $gratis->sum('area_has'),
                    (float) $gratis->sum('gastos_admon'), $menores->count(), (float) $menores->sum('area_has'),
                    (float) $menores->sum('valor_tierra'), (float) $menores->sum('gastos_admon'), $tierra + $gastos];
            }
        }

        return $filas;
    }

    private function mensual(Collection $grupos): array
    {
        $filas = [];
        $meses = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
        foreach (['persona', 'empresa_campesina'] as $indice => $tipo) {
            $base = 18 * $indice;
            $grupo = $grupos->where('beneficiario', $tipo);
            $saldoCantidad = 0;
            $saldoValor = 0.0;
            $totales = [[], []];
            foreach (['Saldo inicial', ...$meses] as $mes => $nombre) {
                $movimientos = $grupo->filter(fn ($fila) => (int) $fila['mes'] === $mes);
                $valores = [];
                foreach ([MovimientoInventario::ENTRADA, MovimientoInventario::ENTREGA] as $i => $movimiento) {
                    $datos = $movimientos->where('tipo', $movimiento);
                    $tierra = (float) $datos->sum('tierra');
                    $gastos = (float) $datos->sum('gastos');
                    $valores[$i] = [(int) $datos->sum('cantidad'), null, (float) $datos->sum('hectareas'), null, $tierra, $gastos, $tierra + $gastos];
                    if ($mes) {
                        foreach ($valores[$i] as $columna => $valor) {
                            $totales[$i][$columna] = $valor === null ? null : ($totales[$i][$columna] ?? 0) + $valor;
                        }
                    }
                }
                $saldoCantidad += $valores[0][0] - $valores[1][0];
                $saldoValor += $valores[0][6] - $valores[1][6];
                $filas[$base + $mes - 1] = $mes
                    ? [null, $nombre, ...$valores[0], null, ...$valores[1], null, $saldoCantidad, round($saldoValor, 2)]
                    : [null, $nombre, ...array_fill(0, 16, null), $saldoCantidad, round($saldoValor, 2)];
            }
            $filas[$base + 12] = [null, 'TOTAL', ...$totales[0], null, ...$totales[1], null, $saldoCantidad, round($saldoValor, 2)];
        }

        return $filas;
    }

    private function antiguedad(array $reporte): array
    {
        $filas = [];
        foreach (['individuales', 'empresas_campesinas'] as $i => $grupo) {
            foreach ([...$reporte[$grupo]['filas'], ['etiqueta' => 'TOTAL'] + $reporte[$grupo]['total']] as $j => $fila) {
                $filas[10 * $i + $j] = [null, $fila['etiqueta'], $fila['cantidad'], (float) $fila['monto'],
                    $fila['cantidad_en_mora'], (float) $fila['mora'], $fila['porcentaje'] / 100];
            }
        }

        return $filas;
    }
}
