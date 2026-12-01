<?php

namespace App\Services;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\TipoTitulo;
use App\Models\Titulo;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Importación de la hoja INVENTARIO del Excel del INA (req. 39).
 *
 * Trabaja sobre las filas ya leídas (arreglo de arreglos, la fila 1 del Excel es el índice 0),
 * así que no depende de ninguna librería de Excel. La lectura del archivo está en LectorExcel.
 *
 * Paso 1, analizar(): valida todas las filas y no escribe nada en la base de datos.
 * Paso 2, importar(): crea municipios, beneficiarios y títulos dentro de una transacción.
 */
class ImportacionInventarioService
{
    public const MAX_ERRORES_EN_RESPUESTA = 200;

    /** Texto en la columna Tipo que marca una empresa campesina. */
    private const PATRON_EMPRESA = '/E\.?\s?A\.?\s?C\.?\s?P|GRUP/i';

    /** Municipios y tipos que ya existen, cargados una vez por operación: [modelo => [clave => id]]. */
    private array $catalogos = [];

    public function analizar(array $hoja, ?string $nombreHoja = null): array
    {
        $this->catalogos = [];
        $columnas = $this->indicesDeColumnas();
        $inicio = $this->filaInicial($hoja, $columnas['expediente']);

        $existentes = Titulo::pluck('expediente')->mapWithKeys(fn ($e) => [$this->clave($e) => true])->all();

        $validas = [];
        $errores = [];
        $yaExistentes = [];
        $vistos = [];
        $leidas = 0;
        $subtotales = 0;

        for ($i = $inicio; $i < count($hoja); $i++) {
            $fila = $hoja[$i];
            $nFila = $i + 1;

            $nombre = $this->texto($fila[$columnas['nombre']] ?? null);
            $expediente = $this->texto($fila[$columnas['expediente']] ?? null);

            if ($nombre === null && $expediente === null) {
                continue; // fila en blanco o de relleno
            }

            if ($this->esSubtotal($nombre) || $this->esSubtotal($expediente)) {
                $subtotales++;

                continue;
            }

            $leidas++;
            [$datos, $fallas] = $this->leerFila($fila, $columnas);

            if ($expediente !== null) {
                $k = $this->clave($expediente);

                if (isset($vistos[$k])) {
                    $fallas[] = "El expediente {$expediente} está repetido en el archivo (también en la fila {$vistos[$k]}).";
                } else {
                    $vistos[$k] = $nFila;
                }

                if (! $fallas && isset($existentes[$k])) {
                    $yaExistentes[] = ['fila' => $nFila, 'expediente' => $expediente];

                    continue;
                }
            }

            if ($fallas) {
                $errores[] = ['fila' => $nFila, 'expediente' => $expediente, 'errores' => $fallas];

                continue;
            }

            $datos['fila'] = $nFila;
            $validas[] = $datos;
        }

        return [
            'filas' => $validas,
            'resultado' => $this->resultado($validas, $errores, $yaExistentes, $leidas, $subtotales, $inicio, $nombreHoja),
        ];
    }

    /** Crea todo dentro de una transacción: o entra completo o no entra nada. */
    public function importar(array $filas): array
    {
        $this->catalogos = [];

        return DB::transaction(function () use ($filas) {
            $municipios = [];
            $tipos = [];
            $beneficiarios = [];
            $creados = ['titulos' => 0, 'beneficiarios' => 0, 'municipios' => 0, 'tipos_titulo' => 0, 'omitidos_ya_existentes' => 0];

            $existentes = Titulo::pluck('expediente')->mapWithKeys(fn ($e) => [$this->clave($e) => true])->all();

            foreach ($filas as $f) {
                if (isset($existentes[$this->clave($f['expediente'])])) {
                    $creados['omitidos_ya_existentes']++;

                    continue;
                }

                $mk = $this->clave($f['municipio']);
                if (! isset($municipios[$mk])) {
                    $municipios[$mk] = $this->buscarMunicipio($f['municipio']) ?? $this->crearMunicipio($f['municipio'], $creados);
                }

                $tipoId = null;
                if ($f['tipo'] !== null) {
                    $tk = $this->clave($f['tipo']);
                    if (! isset($tipos[$tk])) {
                        $tipos[$tk] = $this->buscarTipo($f['tipo']) ?? $this->crearTipo($f['tipo'], $creados);
                    }
                    $tipoId = $tipos[$tk];
                }

                $bk = $this->claveBeneficiario($f);
                if (! isset($beneficiarios[$bk])) {
                    $beneficiarios[$bk] = $this->buscarBeneficiario($f) ?? $this->crearBeneficiario($f, $creados);
                }

                Titulo::create([
                    'expediente' => $f['expediente'],
                    'beneficiario_id' => $beneficiarios[$bk],
                    'municipio_id' => $municipios[$mk],
                    'tipo_titulo_id' => $tipoId,
                    'aldea' => $f['aldea'],
                    'area_has' => $f['area_has'],
                    'fecha_incoado' => $f['fecha_incoado'],
                    'fecha_emision' => $f['fecha_emision'],
                    'valor_tierra' => $f['valor_tierra'],
                    'gastos_admon' => $f['gastos_admon'],
                    'observaciones' => $f['observaciones'],
                    'reg_prop_numero' => $f['reg_prop_numero'],
                    'reg_prop_tomo' => $f['reg_prop_tomo'],
                    'reg_prop_fecha' => $f['reg_prop_fecha'],
                    'ina_numero' => $f['ina_numero'],
                    'ina_lista' => $f['ina_lista'],
                    'ina_rollo' => $f['ina_rollo'],
                    'ina_fecha' => $f['ina_fecha'],
                ]);

                $existentes[$this->clave($f['expediente'])] = true;
                $creados['titulos']++;
            }

            return $creados;
        });
    }

    /* ---------------------------------------------------------------- lectura de una fila */

    /** @return array{0: array, 1: array<int, string>} datos normalizados y lista de errores */
    private function leerFila(array $fila, array $c): array
    {
        $fallas = [];
        $get = fn (string $campo) => $fila[$c[$campo]] ?? null;

        $nombre = $this->texto($get('nombre'));
        $expediente = $this->texto($get('expediente'));
        $municipio = $this->texto($get('municipio'));

        if ($nombre === null) {
            $fallas[] = 'Falta el nombre del beneficiario.';
        } elseif (mb_strlen($nombre) > 200) {
            $fallas[] = 'El nombre del beneficiario pasa de 200 caracteres.';
        }

        if ($expediente === null) {
            $fallas[] = 'Falta el número de expediente.';
        } elseif (mb_strlen($expediente) > 50) {
            $fallas[] = 'El número de expediente pasa de 50 caracteres.';
        }

        if ($municipio === null) {
            $fallas[] = 'Falta el municipio.';
        }

        $datos = [
            'nombre' => $nombre,
            'expediente' => $expediente,
            'identidad' => $this->limitar($this->texto($get('identidad')), 30, 'La identidad', $fallas),
            'municipio' => $municipio,
            'aldea' => $this->limitar($this->texto($get('aldea')), 150, 'La ubicación (aldea)', $fallas),
            'area_has' => $this->decimal($get('area_has'), 'El área (Has)', $fallas, 6),
            'fecha_incoado' => $this->fecha($get('fecha_incoado'), 'La fecha de incoación', $fallas),
            'fecha_emision' => $this->fecha($get('fecha_emision'), 'La fecha de emisión', $fallas),
            'valor_tierra' => $this->decimal($get('valor_tierra'), 'El valor de la tierra', $fallas, 2),
            'gastos_admon' => $this->decimal($get('gastos_admon'), 'Los gastos administrativos', $fallas, 2),
            'reg_prop_numero' => $this->limitar($this->texto($get('reg_prop_numero')), 50, 'El número del Registro de la Propiedad', $fallas),
            'reg_prop_tomo' => $this->limitar($this->texto($get('reg_prop_tomo')), 50, 'El tomo del Registro de la Propiedad', $fallas),
            'reg_prop_fecha' => $this->fecha($get('reg_prop_fecha'), 'La fecha del Registro de la Propiedad', $fallas),
            'ina_numero' => $this->limitar($this->texto($get('ina_numero')), 50, 'El número del registro INA', $fallas),
            'ina_lista' => $this->limitar($this->texto($get('ina_lista')), 50, 'La lista del registro INA', $fallas),
            'ina_rollo' => $this->limitar($this->texto($get('ina_rollo')), 50, 'El rollo del registro INA', $fallas),
            'ina_fecha' => $this->fecha($get('ina_fecha'), 'La fecha del registro INA', $fallas),
            'tipo' => $this->limitar($this->texto($get('tipo')), 100, 'El tipo', $fallas),
            'observaciones' => $this->texto($get('observaciones')),
        ];

        if ($datos['fecha_incoado'] && $datos['fecha_emision'] && $datos['fecha_emision'] < $datos['fecha_incoado']) {
            $fallas[] = 'La fecha de emisión es anterior a la fecha de incoación.';
        }

        $datos['es_empresa'] = $datos['tipo'] !== null && preg_match(self::PATRON_EMPRESA, $datos['tipo']) === 1;

        return [$datos, $fallas];
    }

    private function resultado(array $validas, array $errores, array $yaExistentes, int $leidas, int $subtotales, int $inicio, ?string $hoja): array
    {
        $area = $tierra = $gastos = 0;
        $municipiosNuevos = [];
        $tiposNuevos = [];
        $beneficiariosNuevos = [];

        foreach ($validas as $f) {
            $area += (int) round($f['area_has'] * 1000000);
            $tierra += (int) round($f['valor_tierra'] * 100);
            $gastos += (int) round($f['gastos_admon'] * 100);

            $mk = $this->clave($f['municipio']);
            if (! isset($municipiosNuevos[$mk]) && $this->buscarMunicipio($f['municipio']) === null) {
                $municipiosNuevos[$mk] = $f['municipio'];
            }

            if ($f['tipo'] !== null) {
                $tk = $this->clave($f['tipo']);
                if (! isset($tiposNuevos[$tk]) && $this->buscarTipo($f['tipo']) === null) {
                    $tiposNuevos[$tk] = $f['tipo'];
                }
            }

            $bk = $this->claveBeneficiario($f);
            if (! isset($beneficiariosNuevos[$bk]) && $this->buscarBeneficiario($f) === null) {
                $beneficiariosNuevos[$bk] = true;
            }
        }

        return [
            'hoja' => $hoja,
            'primera_fila_de_datos' => $inicio + 1,
            'resumen' => [
                'filas_leidas' => $leidas,
                'validas' => count($validas),
                'con_errores' => count($errores),
                'ya_existentes' => count($yaExistentes),
                'subtotales_omitidos' => $subtotales,
                'area_has' => number_format($area / 1000000, 6, '.', ''),
                'valor_tierra' => number_format($tierra / 100, 2, '.', ''),
                'gastos_admon' => number_format($gastos / 100, 2, '.', ''),
                'total' => number_format(($tierra + $gastos) / 100, 2, '.', ''),
            ],
            'nuevos' => [
                'municipios' => array_values($municipiosNuevos),
                'tipos_titulo' => array_values($tiposNuevos),
                'beneficiarios' => count($beneficiariosNuevos),
            ],
            'errores' => array_slice($errores, 0, self::MAX_ERRORES_EN_RESPUESTA),
            'errores_ocultos' => max(count($errores) - self::MAX_ERRORES_EN_RESPUESTA, 0),
            'ya_existentes' => array_slice($yaExistentes, 0, self::MAX_ERRORES_EN_RESPUESTA),
            'muestra' => array_map(
                fn ($f) => array_intersect_key($f, array_flip(['fila', 'expediente', 'nombre', 'municipio', 'area_has', 'valor_tierra', 'gastos_admon'])),
                array_slice($validas, 0, 5)
            ),
            'puede_confirmar' => count($errores) === 0 && count($validas) > 0,
        ];
    }

    /* ---------------------------------------------------------------- catálogos */

    private function buscarMunicipio(string $nombre): ?int
    {
        return $this->buscarPorNombre(Municipio::class, $nombre);
    }

    private function buscarTipo(string $nombre): ?int
    {
        return $this->buscarPorNombre(TipoTitulo::class, $nombre);
    }

    /** Compara sin importar mayúsculas, tildes ni espacios de más. */
    private function buscarPorNombre(string $modelo, string $nombre): ?int
    {
        $this->catalogos[$modelo] ??= $modelo::query()->get(['id', 'nombre'])
            ->mapWithKeys(fn ($m) => [$this->clave($m->nombre) => $m->id])->all();

        return $this->catalogos[$modelo][$this->clave($nombre)] ?? null;
    }

    private function crearMunicipio(string $nombre, array &$creados): int
    {
        $creados['municipios']++;

        return Municipio::create(['nombre' => $this->nombrePropio($nombre)])->id;
    }

    private function crearTipo(string $nombre, array &$creados): int
    {
        $creados['tipos_titulo']++;

        return TipoTitulo::create(['nombre' => $this->nombrePropio($nombre)])->id;
    }

    private function buscarBeneficiario(array $f): ?int
    {
        $q = Beneficiario::query();

        if ($f['identidad'] !== null) {
            return $q->where('identidad', $f['identidad'])->value('id');
        }

        return $q->whereNull('identidad')->whereRaw('UPPER(nombre) = ?', [mb_strtoupper($f['nombre'])])->value('id');
    }

    private function crearBeneficiario(array $f, array &$creados): int
    {
        $creados['beneficiarios']++;

        return Beneficiario::create([
            'nombre' => $f['nombre'],
            'identidad' => $f['identidad'],
            'tipo' => $f['es_empresa'] ? 'empresa_campesina' : 'persona',
        ])->id;
    }

    /* ---------------------------------------------------------------- limpieza de celdas */

    private function indicesDeColumnas(): array
    {
        return array_map(fn (string $letra) => $this->indiceDeLetra($letra), config('importacion.columnas_inventario'));
    }

    public function indiceDeLetra(string $letra): int
    {
        $n = 0;
        foreach (str_split(strtoupper(trim($letra))) as $c) {
            $n = $n * 26 + (ord($c) - 64);
        }

        return $n - 1;
    }

    /** Busca la fila de encabezados (la que dice "Expediente") y devuelve el índice de la primera fila de datos. */
    private function filaInicial(array $hoja, int $colExpediente): int
    {
        foreach (array_slice($hoja, 0, 40, true) as $i => $fila) {
            $celda = $this->clave($fila[$colExpediente] ?? '');

            if (preg_match('/EXPEDIENTE|\bEXP\b/', $celda) === 1) {
                return $i + 1;
            }
        }

        return max((int) config('importacion.fila_inicio', 10) - 1, 0);
    }

    private function esSubtotal(?string $texto): bool
    {
        return $texto !== null && preg_match('/^\s*(SUB\s*)?TOTAL(ES)?\b/i', $texto) === 1;
    }

    private function texto(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }

        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }

        if (is_float($v) || is_int($v)) {
            $v = floor((float) $v) == (float) $v ? sprintf('%.0f', $v) : (string) $v;
        }

        $v = trim(preg_replace('/\s+/u', ' ', (string) $v));

        return $v === '' ? null : $v;
    }

    private function limitar(?string $texto, int $max, string $etiqueta, array &$fallas): ?string
    {
        if ($texto !== null && mb_strlen($texto) > $max) {
            $fallas[] = "{$etiqueta} pasa de {$max} caracteres.";
        }

        return $texto;
    }

    /** Devuelve el número con los decimales pedidos, 0 si la celda está vacía. */
    private function decimal(mixed $v, string $etiqueta, array &$fallas, int $decimales): float
    {
        if ($v === null || (is_string($v) && trim($v) === '')) {
            return 0.0;
        }

        if (is_string($v)) {
            $limpio = preg_replace('/(?i)lps\.?|l\.|\s/', '', $v);
            $limpio = str_replace(',', '', $limpio);

            if (! preg_match('/^-?\d+(\.\d+)?$/', $limpio)) {
                $fallas[] = "{$etiqueta} no es un número (dice «".trim($v).'»).';

                return 0.0;
            }

            $v = (float) $limpio;
        }

        if (! is_numeric($v)) {
            $fallas[] = "{$etiqueta} no es un número.";

            return 0.0;
        }

        if ((float) $v < 0) {
            $fallas[] = "{$etiqueta} no puede ser negativo.";

            return 0.0;
        }

        return round((float) $v, $decimales);
    }

    private function fecha(mixed $v, string $etiqueta, array &$fallas): ?string
    {
        if ($v === null || $v === '' || $v === 0 || $v === 0.0) {
            return null;
        }

        try {
            if ($v instanceof \DateTimeInterface) {
                $fecha = Carbon::instance($v);
            } elseif (is_int($v) || is_float($v)) {
                $fecha = Carbon::create(1899, 12, 30)->addDays((int) floor($v)); // número de serie de Excel
            } else {
                $t = trim((string) $v);

                if ($t === '') {
                    return null;
                }

                if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{4})$#', $t, $m)) {
                    $fecha = Carbon::createSafe((int) $m[3], (int) $m[2], (int) $m[1]);
                } elseif (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})#', $t, $m)) {
                    $fecha = Carbon::createSafe((int) $m[1], (int) $m[2], (int) $m[3]);
                } else {
                    $fecha = false;
                }
            }
        } catch (\Throwable) {
            $fecha = false;
        }

        if (! $fecha || $fecha->year < 1900 || $fecha->year > 2100) {
            $fallas[] = "{$etiqueta} no es una fecha válida (dice «".(is_scalar($v) ? trim((string) $v) : '?').'»).';

            return null;
        }

        return $fecha->toDateString();
    }

    /** Llave para comparar nombres: mayúsculas, sin tildes y sin espacios repetidos. */
    private function clave(?string $texto): string
    {
        return mb_strtoupper(preg_replace('/\s+/', ' ', trim(Str::ascii((string) $texto))));
    }

    private function claveBeneficiario(array $f): string
    {
        return $f['identidad'] !== null ? 'ID:'.$f['identidad'] : 'NOM:'.$this->clave($f['nombre']);
    }

    private function nombrePropio(string $texto): string
    {
        return mb_convert_case(mb_strtolower(trim($texto)), MB_CASE_TITLE);
    }
}