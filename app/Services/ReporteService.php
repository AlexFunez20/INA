<?php

namespace App\Services;

use App\Http\Controllers\Api\V1\DeudaController;
use App\Http\Controllers\Api\V1\MoraController;
use App\Models\Abono;
use App\Models\Municipio;
use App\Models\OrdenIngreso;
use App\Models\TipoTitulo;
use App\Models\Titulo;
use Illuminate\Http\Request;

/**
 * Genera los reportes exportables (req. 38). Cada reporte se arma UNA sola vez con esta forma:
 *
 *   clave, titulo, filtros (etiqueta => valor) y secciones.
 *   Cada sección trae: titulo, columnas [clave, etiqueta, tipo], filas y totales (o null).
 *
 * El mismo resultado sirve para la vista en JSON, el PDF y el Excel, así las cifras siempre coinciden.
 * Tipos de columna: texto, fecha, monto, entero, decimal (hectáreas) y porcentaje.
 */
class ReporteService
{
    public const REPORTES = ['existencias', 'ordenes', 'abonos', 'deuda-municipio', 'deuda-tipo', 'mora-antiguedad'];

    public function generar(string $reporte, Request $request): array
    {
        $f = $request->validate($this->reglas($reporte));

        return match ($reporte) {
            'existencias' => $this->existencias($f),
            'ordenes' => $this->ordenes($f),
            'abonos' => $this->abonos($f),
            'deuda-municipio' => $this->deuda('Deuda por municipio', app(DeudaController::class)->porMunicipio(), 'Municipio', 'deuda-municipio'),
            'deuda-tipo' => $this->deuda('Deuda por tipo de título', app(DeudaController::class)->porTipo(), 'Tipo de título', 'deuda-tipo'),
            'mora-antiguedad' => $this->moraAntiguedad($request, $f),
        };
    }

    /** Filtros que acepta cada reporte. */
    public function reglas(string $reporte): array
    {
        $fecha = ['nullable', 'date_format:Y-m-d'];

        return match ($reporte) {
            'existencias' => [
                'buscar' => ['nullable', 'string'],
                'municipio_id' => ['nullable', 'integer', 'min:1'],
                'tipo_titulo_id' => ['nullable', 'integer', 'min:1'],
                'anio' => ['nullable', 'integer', 'between:1,9999'],
                'desde' => $fecha,
                'hasta' => $fecha,
            ],
            'ordenes' => [
                'buscar' => ['nullable', 'string'],
                'estado' => ['nullable', 'in:'.implode(',', [
                    OrdenIngreso::ESTADO_PENDIENTE, OrdenIngreso::ESTADO_CON_ABONOS, OrdenIngreso::ESTADO_PAGADA, OrdenIngreso::ESTADO_ANULADA,
                ])],
                'desde' => $fecha,
                'hasta' => $fecha,
            ],
            'abonos' => [
                'buscar' => ['nullable', 'string'],
                'estado' => ['nullable', 'in:activo,anulado'],
                'anio' => ['nullable', 'integer', 'between:1,9999'],
                'desde' => $fecha,
                'hasta' => $fecha,
            ],
            'mora-antiguedad' => ['fecha_corte' => $fecha],
            default => [],
        };
    }

    /* ---------- Existencias ---------- */

    private function existencias(array $f): array
    {
        $titulos = Titulo::where('estado', Titulo::ESTADO_EN_EXISTENCIA)
            ->filtrar($f)
            ->with('beneficiario', 'municipio', 'tipoTitulo')
            ->orderBy('expediente')
            ->get();

        $filas = $titulos->map(fn (Titulo $t) => [
            'expediente' => $t->expediente,
            'beneficiario' => $t->beneficiario?->nombre,
            'municipio' => $t->municipio?->nombre,
            'aldea' => $t->aldea,
            'tipo' => $t->tipoTitulo?->nombre,
            'area_has' => $t->area_has,
            'valor_tierra' => $t->valor_tierra,
            'gastos_admon' => $t->gastos_admon,
            'total' => OrdenIngreso::aMonto(OrdenIngreso::centavos($t->valor_tierra) + OrdenIngreso::centavos($t->gastos_admon)),
            'ubicacion_fisica' => $t->ubicacion_fisica,
        ])->values()->all();

        $totales = [
            'expediente' => 'Total: '.count($filas).' títulos',
            'area_has' => (string) round($titulos->sum(fn ($t) => (float) $t->area_has), 6),
            'valor_tierra' => $this->sumar($filas, 'valor_tierra'),
            'gastos_admon' => $this->sumar($filas, 'gastos_admon'),
            'total' => $this->sumar($filas, 'total'),
        ];

        return $this->reporte('existencias', 'Existencias de títulos', [
            'Municipio' => isset($f['municipio_id']) ? Municipio::find($f['municipio_id'])?->nombre : null,
            'Tipo de título' => isset($f['tipo_titulo_id']) ? TipoTitulo::find($f['tipo_titulo_id'])?->nombre : null,
            'Año de emisión' => $f['anio'] ?? null,
            'Emitidos desde' => $f['desde'] ?? null,
            'Emitidos hasta' => $f['hasta'] ?? null,
            'Búsqueda' => $f['buscar'] ?? null,
        ], [[
            'titulo' => null,
            'columnas' => [
                $this->col('expediente', 'Expediente'),
                $this->col('beneficiario', 'Beneficiario'),
                $this->col('municipio', 'Municipio'),
                $this->col('aldea', 'Aldea'),
                $this->col('tipo', 'Tipo de título'),
                $this->col('area_has', 'Has', 'decimal'),
                $this->col('valor_tierra', 'Valor tierra', 'monto'),
                $this->col('gastos_admon', 'Gastos admón.', 'monto'),
                $this->col('total', 'Total', 'monto'),
                $this->col('ubicacion_fisica', 'Ubicación física'),
            ],
            'filas' => $filas,
            'totales' => $totales,
        ]]);
    }

    /* ---------- Órdenes de ingreso ---------- */

    private function ordenes(array $f): array
    {
        $ordenes = OrdenIngreso::with('titulo.beneficiario')
            ->withSum(['abonos as total_abonado' => fn ($q) => $q->where('estado', Abono::ESTADO_ACTIVO)], 'monto')
            ->filtrar($f)
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();

        $filas = $ordenes->map(fn (OrdenIngreso $o) => [
            'numero' => $o->numero,
            'fecha' => $o->fecha?->format('Y-m-d'),
            'expediente' => $o->titulo?->expediente,
            'beneficiario' => $o->titulo?->beneficiario?->nombre,
            'forma_pago' => $o->forma_pago === OrdenIngreso::FORMA_CREDITO ? 'Crédito' : 'Contado',
            'total' => $o->total,
            'abonado' => $o->totalAbonado(),
            'saldo' => $o->saldo(),
            'estado' => ucfirst(str_replace('_', ' ', $o->estado)),
            'anulada' => $o->estado === OrdenIngreso::ESTADO_ANULADA,
        ])->values()->all();

        // Las órdenes anuladas se listan pero no suman.
        $vigentes = array_values(array_filter($filas, fn ($x) => ! $x['anulada']));

        $filas = array_map(function ($x) {
            unset($x['anulada']);

            return $x;
        }, $filas);

        return $this->reporte('ordenes', 'Órdenes de ingreso', [
            'Estado' => $f['estado'] ?? null,
            'Desde' => $f['desde'] ?? null,
            'Hasta' => $f['hasta'] ?? null,
            'Búsqueda' => $f['buscar'] ?? null,
        ], [[
            'titulo' => null,
            'columnas' => [
                $this->col('numero', 'Orden'),
                $this->col('fecha', 'Fecha', 'fecha'),
                $this->col('expediente', 'Expediente'),
                $this->col('beneficiario', 'Beneficiario'),
                $this->col('forma_pago', 'Forma de pago'),
                $this->col('total', 'Total', 'monto'),
                $this->col('abonado', 'Abonado', 'monto'),
                $this->col('saldo', 'Saldo', 'monto'),
                $this->col('estado', 'Estado'),
            ],
            'filas' => $filas,
            'totales' => [
                'numero' => 'Total: '.count($vigentes).' órdenes vigentes',
                'total' => $this->sumar($vigentes, 'total'),
                'abonado' => $this->sumar($vigentes, 'abonado'),
                'saldo' => $this->sumar($vigentes, 'saldo'),
            ],
        ]]);
    }

    /* ---------- Abonos (libro diario) ---------- */

    private function abonos(array $f): array
    {
        $abonos = Abono::libroDiario($f)
            ->with('orden.titulo.beneficiario')
            ->orderBy('fecha')
            ->orderBy('id')
            ->get();

        $filas = $abonos->map(function (Abono $a) {
            $nulo = $a->estado === Abono::ESTADO_ANULADO;
            $titulo = $a->orden?->titulo;

            return [
                'fecha' => $a->fecha?->format('Y-m-d'),
                'recibo' => $a->numero_recibo,
                'beneficiario' => $titulo?->beneficiario?->nombre,
                'identidad' => $titulo?->beneficiario?->identidad,
                'expediente' => $titulo?->expediente,
                'valor_tierra' => $nulo ? null : $a->valor_tierra,
                'gastos_admon' => $nulo ? null : $a->gastos_admon,
                'otros_ingresos' => $nulo ? null : $a->otros_ingresos,
                'total' => $nulo ? null : $a->monto,
                'estado' => $nulo ? 'NULO' : 'Vigente',
            ];
        })->values()->all();

        $vigentes = array_values(array_filter($filas, fn ($x) => $x['estado'] === 'Vigente'));

        return $this->reporte('abonos', 'Abonos recibidos (libro diario)', [
            'Estado' => $f['estado'] ?? null,
            'Año' => $f['anio'] ?? null,
            'Desde' => $f['desde'] ?? null,
            'Hasta' => $f['hasta'] ?? null,
            'Búsqueda' => $f['buscar'] ?? null,
        ], [[
            'titulo' => null,
            'columnas' => [
                $this->col('fecha', 'Fecha', 'fecha'),
                $this->col('recibo', 'Recibo'),
                $this->col('beneficiario', 'Beneficiario'),
                $this->col('identidad', 'Identidad'),
                $this->col('expediente', 'Expediente'),
                $this->col('valor_tierra', 'Valor tierra', 'monto'),
                $this->col('gastos_admon', 'Gastos admón.', 'monto'),
                $this->col('otros_ingresos', 'Otros ingresos', 'monto'),
                $this->col('total', 'Total', 'monto'),
                $this->col('estado', 'Estado'),
            ],
            'filas' => $filas,
            'totales' => [
                'recibo' => 'Total: '.count($vigentes).' recibos',
                'valor_tierra' => $this->sumar($vigentes, 'valor_tierra'),
                'gastos_admon' => $this->sumar($vigentes, 'gastos_admon'),
                'otros_ingresos' => $this->sumar($vigentes, 'otros_ingresos'),
                'total' => $this->sumar($vigentes, 'total'),
            ],
        ]]);
    }

    /* ---------- Deuda por municipio o por tipo (sale del cálculo de Laura) ---------- */

    private function deuda(string $titulo, $respuesta, string $etiquetaGrupo, string $clave): array
    {
        $datos = $respuesta->getData(true)['data'];

        $fila = fn (array $x, string $nombre) => [
            'grupo' => $nombre,
            'ordenes' => $x['ordenes'],
            'facturado' => $x['facturado']['total'],
            'abonado' => $x['abonado']['total'],
            'deuda_tierra' => $x['deuda']['valor_tierra'],
            'deuda_gastos' => $x['deuda']['gastos_admon'],
            'deuda_otros' => $x['deuda']['otros_ingresos'],
            'deuda' => $x['deuda']['total'],
        ];

        return $this->reporte($clave, $titulo, [], [[
            'titulo' => null,
            'columnas' => [
                $this->col('grupo', $etiquetaGrupo),
                $this->col('ordenes', 'Órdenes', 'entero'),
                $this->col('facturado', 'Facturado', 'monto'),
                $this->col('abonado', 'Abonado', 'monto'),
                $this->col('deuda_tierra', 'Deuda tierra', 'monto'),
                $this->col('deuda_gastos', 'Deuda gastos', 'monto'),
                $this->col('deuda_otros', 'Deuda otros', 'monto'),
                $this->col('deuda', 'Deuda total', 'monto'),
            ],
            'filas' => array_map(fn ($x) => $fila($x, $x['nombre']), $datos['filas']),
            'totales' => $fila($datos['total_general'], 'TOTAL'),
        ]]);
    }

    /* ---------- Mora por antigüedad (sale del cálculo de Laura) ---------- */

    private function moraAntiguedad(Request $request, array $f): array
    {
        $datos = app(MoraController::class)->antiguedad($request)->getData(true)['data'];

        $columnas = fn (string $primera) => [
            $this->col('rango', $primera),
            $this->col('cantidad', 'Cantidad', 'entero'),
            $this->col('monto', 'Monto adeudado', 'monto'),
            $this->col('cantidad_en_mora', 'Cantidad en mora', 'entero'),
            $this->col('mora', 'Monto en mora', 'monto'),
            $this->col('porcentaje', '% en mora', 'porcentaje'),
        ];

        $fila = fn (array $x, string $nombre) => [
            'rango' => $nombre,
            'cantidad' => $x['cantidad'],
            'monto' => $x['monto'],
            'cantidad_en_mora' => $x['cantidad_en_mora'],
            'mora' => $x['mora'],
            'porcentaje' => $x['porcentaje'],
        ];

        $tabla = fn (string $titulo, array $t) => [
            'titulo' => $titulo,
            'columnas' => $columnas('Antigüedad'),
            'filas' => array_map(fn ($x) => $fila($x, $x['etiqueta']), $t['filas']),
            'totales' => $fila($t['total'], 'TOTAL'),
        ];

        return $this->reporte('mora-antiguedad', 'Mora por antigüedad', [
            'Fecha de corte' => $datos['fecha_corte'],
        ], [
            $tabla('Individuales', $datos['individuales']),
            $tabla('Empresas campesinas', $datos['empresas_campesinas']),
            [
                'titulo' => 'Total de la cartera',
                'columnas' => $columnas('Cartera'),
                'filas' => [$fila($datos['cartera'], 'TOTAL CARTERA')],
                'totales' => null,
            ],
        ]);
    }

    /* ---------- Formato para PDF y Excel ---------- */

    /** Texto que se ve en el PDF: Lps. 12,345.67, 25/11/2026, etc. */
    public static function formatear(mixed $valor, string $tipo): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        return match ($tipo) {
            'monto' => DocumentosService::lps($valor),
            'fecha' => self::esFecha($valor) ? DocumentosService::fecha($valor) : (string) $valor,
            'entero' => number_format((int) $valor, 0, '.', ','),
            'porcentaje' => number_format((float) $valor, 2, '.', ',').' %',
            'decimal' => rtrim(rtrim(number_format((float) $valor, 6, '.', ''), '0'), '.') ?: '0',
            default => (string) $valor,
        };
    }

    /** True si el valor es una fecha Y-m-d (así no se intenta formatear un texto como "Total: 3 recibos"). */
    private static function esFecha(mixed $valor): bool
    {
        return is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2}/', $valor) === 1;
    }

    /** Valor de una celda de Excel: los montos y números van como número, para poder sumarlos. */
    private static function valorExcel(mixed $valor, string $tipo): mixed
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        return match ($tipo) {
            'monto', 'decimal', 'porcentaje' => (float) $valor,
            'entero' => (int) $valor,
            'fecha' => self::esFecha($valor) ? DocumentosService::fecha($valor) : (string) $valor,
            default => (string) $valor,
        };
    }

    /** Filas de la hoja de Excel: encabezado, filtros y cada sección con sus títulos y totales. */
    public function aFilas(array $reporte): array
    {
        $filas = [[config('institucion.nombre')], [$reporte['titulo']]];

        foreach ($reporte['filtros'] as $etiqueta => $valor) {
            $filas[] = [$etiqueta.': '.$valor];
        }

        $filas[] = [];

        foreach ($reporte['secciones'] as $s) {
            if ($s['titulo']) {
                $filas[] = [$s['titulo']];
            }

            $filas[] = array_column($s['columnas'], 'etiqueta');

            foreach ($s['filas'] as $f) {
                $filas[] = array_map(fn ($c) => self::valorExcel($f[$c['clave']] ?? null, $c['tipo']), $s['columnas']);
            }

            if ($s['totales']) {
                $filas[] = array_map(fn ($c) => self::valorExcel($s['totales'][$c['clave']] ?? null, $c['tipo']), $s['columnas']);
            }

            $filas[] = [];
        }

        return $filas;
    }

    /* ---------- Ayudas ---------- */

    private function reporte(string $clave, string $titulo, array $filtros, array $secciones): array
    {
        return [
            'clave' => $clave,
            'titulo' => $titulo,
            'filtros' => array_filter($filtros, fn ($v) => filled($v)),
            'secciones' => $secciones,
        ];
    }

    private function col(string $clave, string $etiqueta, string $tipo = 'texto'): array
    {
        return ['clave' => $clave, 'etiqueta' => $etiqueta, 'tipo' => $tipo];
    }

    /** Suma de una columna de montos, sin errores de decimales. */
    private function sumar(array $filas, string $campo): string
    {
        return OrdenIngreso::aMonto(array_sum(array_map(fn ($f) => OrdenIngreso::centavos($f[$campo] ?? 0), $filas)));
    }
}