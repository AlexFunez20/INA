<?php

namespace App\Exports;

use App\Http\Controllers\Api\V1\MoraController;
use App\Http\Controllers\Api\V1\ResumenMensualController;
use App\Models\Abono;
use App\Models\AnexoInventarioExcel;
use App\Models\EmpresaAlDiaExcel;
use App\Models\MovimientoInventario;
use App\Models\OrdenIngreso;
use App\Models\Titulo;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
        $mensual = app(ResumenMensualController::class)($this->request)->getData(true)['data'];
        $cartera = $titulos->whereIn('estado', [Titulo::ESTADO_EN_EXISTENCIA, Titulo::ESTADO_PAGADO_NO_ENTREGADO]);

        $datos = [
            'INVENTARIO' => $filas->map(fn ($fila) => array_slice($fila, 0, 26)),
            'Invent EACP' => $empresas->map(fn (Titulo $titulo, int $i) => $this->empresa($titulo, $filas[$i]))->values(),
            'BALANCE' => $this->balance($cartera),
            'Hoja4' => AnexoInventarioExcel::filasDe('hoja4'),
            'Titulos Nuevos' => $titulos->map(function (Titulo $titulo, int $i) use ($filas, $entradas) {
                $fecha = $entradas->get($titulo->id) ?? ($titulo->importado_inventario ? null : $titulo->created_at);
                if ($fecha?->format('Y-m') !== substr($this->corte, 0, 7)) {
                    return null;
                }
                [$numero, $nombre, $expediente, , $municipio, $aldea, $area, $incoado, $emision, $tierra, $gastos, $total] = $filas[$i];

                return [$numero, $nombre, $expediente, $aldea, $municipio, $area, $incoado, $emision,
                    $tierra, $gastos, $total, null, $titulo->beneficiario?->sexo, $this->fecha($fecha)];
            })->filter()->values(),
            'TIT.RECIB Y ENTREG' => $this->mensual(collect($mensual['grupos'])),
            'MORA' => $this->antiguedad($titulos),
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
                })->concat($this->empresasAlDiaExcel()),
            'TITULOS EN TEGUS' => $porEstado->get(Titulo::ESTADO_EN_IP, collect())->map(function (Titulo $titulo) {
                $fila = $this->inventario->map($titulo);

                $historico = $titulo->datos_ip_excel ?? [];
                if (isset($historico['corte'])) {
                    $fila[12] = $this->fecha(Carbon::parse($historico['corte']));
                }
                foreach (['dias' => 13, 'anios' => 14, 'cuota' => 15, 'mora' => 16, 'tipo' => 24] as $campo => $columna) {
                    $fila[$columna] = $historico[$campo] ?? $fila[$columna];
                }

                return [...array_slice($fila, 0, 17), $historico['saldo'] ?? $fila[34], ...array_slice($fila, 17, 9)];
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
            'MORA' => [
                'B4' => 'MORA POR ANTIGÜEDAD DE TÍTULOS DE PROPIEDAD',
                'B5' => 'REGIONAL DE: '.mb_strtoupper($this->regional),
                'B6' => mb_strtoupper('Al '.$fechaCorte),
            ],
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

    private function empresasAlDiaExcel(): iterable
    {
        foreach (EmpresaAlDiaExcel::query()->orderBy('id')->cursor() as $empresa) {
            foreach ($empresa->filas as $fila) {
                yield [
                    $fila['numero'], $fila['cabecera'] ? $empresa->nombre : null,
                    $fila['cabecera'] ? $empresa->expediente : null,
                    $fila['fecha'] === null ? null : $this->fecha(Carbon::parse($fila['fecha'])),
                    $fila['referencia'], $fila['area'], $fila['saldo_inicial'],
                    $fila['tierra'], $fila['gastos'], $fila['total'],
                ];
            }
        }
    }

    private function fecha(mixed $fecha): ?float
    {
        return $fecha === null ? null : Date::dateTimeToExcel($fecha);
    }

    private function empresa(Titulo $titulo, array $fila): array
    {
        $orden = $titulo->ordenIngresoVigente;

        $cartera = $titulo->datosCarteraEmpresa();
        $detalle = $titulo->cartera_empresa_excel ?? [];
        $fechaDetalle = fn (string $campo) => isset($detalle[$campo])
            ? $this->fecha(\Illuminate\Support\Carbon::parse($detalle[$campo])) : null;

        return [null, $fila[0], $fila[1], $fila[3] ?: $fila[26], $fila[2], $fila[4], $fila[5],
            $titulo->beneficiario?->sexo, (float) $cartera['original'], $cartera['cuotas'], $fechaDetalle('fecha_expediente'), $detalle['tipo_cuota'] ?? null, $fila[6], $fila[8],
            $fechaDetalle('fecha_factura') ?? $this->fecha($orden?->fecha), $detalle['forma_pago'] ?? $orden?->forma_pago, $cartera['tierra'], $cartera['gastos'], $cartera['saldo'],
            $cartera['pagado'] === null ? null : (float) $cartera['pagado'],
            $this->fecha($cartera['corte']), $cartera['dias'], $cartera['anios'], $cartera['cuota'], $cartera['mora'], $fila[25],
            $detalle['modalidad'] ?? null, $detalle['fondo'] ?? null, $detalle['tramite'] ?? null, $fila[7],
            $fila[28], $detalle['objeto'] ?? null, $detalle['grupo'] ?? null, $detalle['organizacion'] ?? null,
            $detalle['personeria'] ?? null, $detalle['naturaleza'] ?? null, $detalle['prima'] ?? null,
            $fechaDetalle('vence'), $detalle['vencido'] ?? null,
            $fila[18], $detalle['protocolo'] ?? null, $detalle['folio'] ?? null, $fila[19],
            $fila[21], $fila[22], $detalle['registro_agrario'] ?? $fila[20], $fila[25]];
    }

    private function libroDiario(): iterable
    {
        $abonos = Abono::libroDiario($this->fechas)->with('orden.titulo.beneficiario')->orderBy('fecha')->orderBy('id');
        $i = 0;
        foreach ($abonos->lazy() as $abono) {
            $titulo = $abono->orden?->titulo;
            $beneficiario = $titulo?->beneficiario;
            $nota = $abono->estado === Abono::ESTADO_ANULADO ? trim('Anulado. '.$abono->descripcion) : $abono->descripcion;

            yield [++$i, $this->fecha($abono->fecha), $abono->numero_recibo, $beneficiario?->nombre,
                $beneficiario?->identidad ?: $beneficiario?->rtn, $titulo ? (float) $titulo->area_has : null,
                (float) $abono->valor_tierra, (float) $abono->gastos_admon, (float) $abono->otros_ingresos,
                (float) $abono->monto, $beneficiario?->telefono, $nota];
        }

        $historicos = AnexoInventarioExcel::recibos($this->fechas);
        $numeros = Abono::libroDiario([])->whereIn('numero_recibo', $historicos->pluck('numero_recibo'))
            ->pluck('numero_recibo')->map(fn ($numero) => (string) $numero)->flip();
        foreach ($historicos as $recibo) {
            if ($numeros->has($recibo['numero_recibo'])) {
                continue;
            }
            yield [++$i, $recibo['fecha'] === null ? null : $this->fecha(Carbon::parse($recibo['fecha'])),
                $recibo['numero_recibo'], $recibo['beneficiario'], $recibo['identidad'], $recibo['area_has'],
                $recibo['valor_tierra'], $recibo['gastos_admon'], $recibo['otros_ingresos'], $recibo['total'],
                $recibo['telefono'], $recibo['descripcion']];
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

    private function antiguedad(Collection $titulos): array
    {
        $corte = Carbon::parse($this->corte);
        $limites = collect([1, 5, 10, 15, 20])->mapWithKeys(fn (int $anios) => [
            $anios => $corte->copy()->subYearsNoOverflow($anios)->toDateString(),
        ]);
        $rangos = ['De 1 a 5 años', 'Más de 5 a 10 años', 'Más de 10 a 15 años', 'Más de 15 a 20 años', 'Más de 20 años'];
        $grupos = $titulos->filter(fn (Titulo $titulo) => $titulo->ina_fecha !== null
            && $titulo->ina_fecha->toDateString() <= $limites[1])
            ->groupBy([
                fn (Titulo $titulo) => $titulo->beneficiario?->tipo === 'empresa_campesina' ? 1 : 0,
                function (Titulo $titulo) use ($limites): int {
                    $fecha = $titulo->ina_fecha->toDateString();

                    return match (true) {
                        $fecha >= $limites[5] => 0,
                        $fecha >= $limites[10] => 1,
                        $fecha >= $limites[15] => 2,
                        $fecha >= $limites[20] => 3,
                        default => 4,
                    };
                },
            ]);

        $filas = [];
        foreach ([0, 1] as $indice) {
            $grupo = $grupos->get($indice, collect());
            $cantidadTotal = 0;
            $montoTotal = 0;
            foreach ($rangos as $i => $etiqueta) {
                $titulosRango = $grupo->get($i, collect());
                $cantidad = $titulosRango->count();
                $centavos = $titulosRango->sum(fn (Titulo $titulo) => OrdenIngreso::centavos($titulo->valor_tierra)
                    + OrdenIngreso::centavos($titulo->gastos_admon));
                $monto = $centavos / 100;
                $filas[10 * $indice + $i] = [null, $etiqueta, $cantidad, $monto, $cantidad, $monto, $cantidad > 0 ? 1 : null];
                $cantidadTotal += $cantidad;
                $montoTotal += $centavos;
            }
            $total = $montoTotal / 100;
            $filas[10 * $indice + count($rangos)] = [null, 'TOTAL', $cantidadTotal, $total,
                $cantidadTotal, $total, $cantidadTotal > 0 ? 1 : null];
        }

        return $filas;
    }
}
