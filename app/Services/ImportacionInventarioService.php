<?php

namespace App\Services;

use App\Models\AnexoInventarioExcel;
use App\Models\Beneficiario;
use App\Models\EmpresaAlDiaExcel;
use App\Models\Regional;
use App\Models\MovimientoInventario;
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

    public function analizar(array $hoja, ?string $nombreHoja = null, bool $prueba = false, array $complementos = []): array
    {
        $this->catalogos = [];
        $columnas = $this->indicesDeColumnas();
        [$hoja, $metadatos] = $this->prepararComplementos($hoja, $complementos);
        $esLibro = (bool) array_filter($complementos);
        $empresasAlDia = $this->leerEmpresasAlDia($complementos['empresas_al_dia'] ?? []);
        $anexos = array_filter([
            'libro_diario' => $this->leerLibroDiario($complementos['libro_diario'] ?? []),
            'hoja4' => $this->copiarFilasExcel($complementos['hoja4'] ?? [], 6, 34),
            'resumen_mensual' => $this->leerResumenHistorico($complementos['resumen_mensual'] ?? []),
        ]);
        $inicio = $this->filaInicial($hoja, $columnas['expediente']);

        $existentes = Titulo::pluck('expediente')->mapWithKeys(fn ($e) => [$this->clave($e) => true])->all();

        $validas = [];
        $actualizaciones = [];
        $errores = [];
        $yaExistentes = [];
        $vistos = [];
        $avisos = [];
        $leidas = 0;
        $omitidasEmpresas = 0;
        $pendientes = [];
        $subtotales = 0;
        $encabezados = 0;

        for ($i = $inicio; $i < count($hoja); $i++) {
            $fila = $hoja[$i];
            $filaEmpresa = $fila['fila_empresa'] ?? null;
            $nFila = $filaEmpresa ?? $i + 1;

            $nombre = $this->texto($fila[$columnas['nombre']] ?? null);
            $expediente = $this->texto($fila[$columnas['expediente']] ?? null);

            if ($nombre === null && $expediente === null) {
                continue; // fila en blanco o de relleno
            }

            if ($this->esEncabezadoRepetido($fila, $columnas, $expediente)) {
                $encabezados++;
                continue;
            }

            if ($this->esSubtotal($nombre) || $this->esSubtotal($expediente)) {
                $subtotales++;

                continue;
            }

            $leidas++;
            $historica = $esLibro || $prueba || $filaEmpresa !== null;
            [$datos, $fallas, $avisosFila] = $this->leerFila($fila, $columnas, $historica);
            if ($filaEmpresa !== null) {
                $avisosFila = array_map(fn (string $aviso) => str_replace(' en la carga de prueba.', ' porque la fecha del Excel es inválida.', $aviso), $avisosFila);
            }

            if ($expediente !== null) {
                $k = $this->clave($expediente);

                if (isset($vistos[$k])) {
                    $avisosFila[] = "Expediente repetido en el archivo (también en la fila {$vistos[$k]}).";
                } else {
                    $vistos[$k] = $nFila;
                }

                if ($esLibro && isset($existentes[$k])) {
                    if ($avisosFila !== []) {
                        $avisos[] = ['fila' => $nFila, 'expediente' => $expediente, 'mensajes' => $avisosFila];
                    }
                    $actualizaciones[$k] = ['expediente' => $expediente, 'complementos' => $metadatos[$k] ?? []];

                    continue;
                }
                if (! $fallas && isset($existentes[$k])) {
                    $avisos[] = ['fila' => $nFila, 'expediente' => $expediente, 'mensajes' => ['El expediente ya estaba en la base y se omitirá.']];
                    $yaExistentes[] = ['fila' => $nFila, 'expediente' => $expediente];

                    continue;
                }
            }

            if ($historica && $fallas && ($esLibro || $filaEmpresa !== null)) {
                $omitidasEmpresas += (int) ($filaEmpresa !== null);
                $pendientes[] = ['fila' => $nFila, 'expediente' => $expediente, 'errores' => $fallas,
                    'datos_excel' => array_slice($fila, 0, 26)];
                $avisos[] = ['fila' => $nFila, 'expediente' => $expediente, 'mensajes' => [
                    'Fila pendiente de corrección: '.implode(' · ', $fallas),
                ]];

                continue;
            }

            if ($avisosFila) {
                $avisos[] = ['fila' => $nFila, 'expediente' => $expediente, 'mensajes' => $avisosFila];
            }

            if ($fallas) {
                $errores[] = ['fila' => $nFila, 'expediente' => $expediente, 'errores' => $fallas];

                continue;
            }

            if ($esLibro) {
                $datos['complementos'] = $metadatos[$this->clave($expediente)] ?? [];
                $datos['es_empresa'] = $datos['es_empresa'] || ! empty($datos['complementos']['empresa']);
            }
            $datos['fila'] = $nFila;
            $validas[] = $datos;
        }

        $resultado = $this->resultado($validas, $errores, $yaExistentes, $leidas, $subtotales, $inicio, $nombreHoja, $encabezados);
        $resultado['resumen']['para_actualizar'] = count($actualizaciones);
        $resultado['resumen']['empresas_omitidas'] = $omitidasEmpresas;
        if ($pendientes !== []) {
            $anexos['filas_pendientes'] = $pendientes;
        }
        $resultado['resumen']['filas_pendientes'] = count($pendientes);
        $resultado['resumen']['empresas_al_dia'] = count($empresasAlDia);
        $resultado['puede_confirmar'] = ($prueba || $errores === [])
            && ($validas !== [] || $actualizaciones !== [] || $empresasAlDia !== [] || $anexos !== []);

        return [
            'filas' => [...$validas, ...array_values($actualizaciones),
                ...($empresasAlDia === [] ? [] : [['empresas_al_dia' => $empresasAlDia]]),
                ...($anexos === [] ? [] : [['anexos_excel' => $anexos]])],
            'resultado' => $resultado + ['avisos' => $avisos, 'modo_prueba' => $prueba],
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

            $existentes = Titulo::pluck('expediente', 'id')->mapWithKeys(fn ($e, $id) => [$this->clave($e) => $id])->all();

            foreach ($filas as $f) {
                if (isset($f['anexos_excel'])) {
                    $regional = request()->attributes->get('regional_id') ?? Regional::query()->oldest('id')->value('id');
                    $registros = [];
                    foreach ($f['anexos_excel'] as $hoja => $datos) {
                        $registros[] = ['regional_id' => $regional, 'hoja' => $hoja,
                            'filas' => json_encode($datos, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)];
                    }
                    AnexoInventarioExcel::upsert($registros, ['regional_id', 'hoja'], ['filas']);
                    $creados['recibos_historicos'] = count($f['anexos_excel']['libro_diario'] ?? []);

                    continue;
                }
                if (isset($f['empresas_al_dia'])) {
                    $regional = request()->attributes->get('regional_id') ?? Regional::query()->oldest('id')->value('id');
                    $registros = array_map(fn ($empresa) => [
                        'regional_id' => $regional, 'expediente' => $empresa['expediente'],
                        'nombre' => $empresa['nombre'], 'filas' => json_encode($empresa['filas'], JSON_THROW_ON_ERROR),
                    ], $f['empresas_al_dia']);
                    EmpresaAlDiaExcel::upsert($registros, ['regional_id', 'expediente'], ['nombre', 'filas']);
                    $creados['empresas_al_dia'] = count($registros);

                    continue;
                }
                if (isset($existentes[$this->clave($f['expediente'])])) {
                    $creados['omitidos_ya_existentes']++;
                    if (isset($f['complementos'])) {
                        $registrado = Titulo::find($existentes[$this->clave($f['expediente'])]);
                        if ($registrado) {
                            $this->aplicarComplementos($registrado, $f['complementos']);
                        }
                    }

                    continue;
                }
                if (! array_key_exists('municipio', $f)) {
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

                $titulo = Titulo::create([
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

                $existentes[$this->clave($f['expediente'])] = $titulo->id;
                if (isset($f['complementos'])) {
                    $this->aplicarComplementos($titulo, $f['complementos']);
                }
                $creados['titulos']++;
            }

            return $creados;
        });
    }

    private function prepararComplementos(array $hoja, array $complementos): array
    {
        if (! array_filter($complementos)) {
            return [$hoja, []];
        }

        $metadatos = [];
        $indices = $this->indicesDeColumnas();
        $expedientes = [];
        foreach ($hoja as $fila) {
            $expedientes[$this->clave($this->texto($fila[2] ?? null))] = true;
        }
        $columnasEmpresa = [
            'area_has' => 12, 'fecha_emision' => 13, 'valor_tierra' => 16, 'gastos_admon' => 17,
            'fecha_incoado' => 29, 'observaciones' => 25,
        ];
        $ingresoEmpresa = null;
        foreach (array_slice($complementos['empresas'] ?? [], 8, null, true) as $indice => $fila) {
            foreach ($fila as $columna => $celda) {
                if (in_array($this->clave($this->texto($celda)), ['RECIBIDO', 'RECIBIDO REGIONAL', 'FECHA DE INGRESO'], true)
                    && $this->clave($this->texto($fila[8] ?? null)) === 'INCOADO') {
                    $columnasEmpresa = ['fecha_incoado' => 8, 'fecha_emision' => 12];
                    $ingresoEmpresa = $columna;
                    continue 2;
                }
            }
            $nombre = $this->texto($fila[2] ?? null);
            $codigo = $this->texto($fila[4] ?? null);
            $municipio = $this->texto($fila[5] ?? null);
            if ($nombre === null || $codigo === null || $municipio === null
                || $this->esSubtotal($nombre) || $this->esSubtotal($codigo)
                || in_array($this->clave($codigo), ['EXPEDIENTE', 'NO.', 'NO'], true)) {
                continue;
            }

            $expediente = $this->clave($codigo);
            $metadatos[$expediente]['empresa'] = true;
            if ($ingresoEmpresa === null) {
                $cartera = $this->leerCarteraEmpresa($fila);
                if ($cartera !== []) {
                    $metadatos[$expediente]['cartera'] = ($metadatos[$expediente]['cartera'] ?? []) + $cartera;
                }
            }

            if ($ingresoEmpresa !== null) {
                $fallas = [];
                $fecha = $this->fecha($fila[$ingresoEmpresa] ?? null, 'Fecha de ingreso', $fallas);
                if ($fecha !== null) {
                    $metadatos[$expediente]['entrada'] ??= $fecha;
                }
            }
            if (isset($expedientes[$expediente])) {
                continue;
            }

            $normalizada = array_fill(0, 26, null);
            foreach (['nombre' => 2, 'identidad' => 3, 'expediente' => 4, 'municipio' => 5, 'aldea' => 6]
                + $columnasEmpresa as $campo => $columna) {
                $normalizada[$indices[$campo]] = $fila[$columna] ?? null;
            }
            $normalizada['fila_empresa'] = $indice + 1;
            $hoja[] = $normalizada;
            $expedientes[$expediente] = true;
        }


        foreach ($complementos['gratuitos'] ?? [] as $expediente) {
            $metadatos[$this->clave($this->texto($expediente))]['gratuito'] = true;
        }
        $columnaEntrega = null;
        foreach (array_slice($complementos['entregados'] ?? [], 0, 6) as $encabezado) {
            foreach ($encabezado as $indice => $celda) {
                if (in_array($this->clave($this->texto($celda)), ['FECHA DE ENTREGA', 'FECHA ENTREGA'], true)) {
                    $columnaEntrega = $indice;
                }
            }
        }
        $fuentes = [
            'resumen' => [9, 1, 2, 4, [], null],
            'nuevos' => [9, 1, 2, 4, ['aldea' => 3, 'area_has' => 5, 'fecha_incoado' => 6,
                'valor_tierra' => 8, 'gastos_admon' => 9], 13],
            'entregados' => [6, 2, 3, 6, ['identidad' => 5, 'aldea' => 8, 'area_has' => 9,
                'fecha_incoado' => 10, 'fecha_emision' => 12, 'valor_tierra' => 13, 'gastos_admon' => 14], $columnaEntrega],
            'pagados' => [0, 1, 2, 4, [], null],
        ];
        foreach ($fuentes as $fuente => [$inicio, $colNombre, $colExpediente, $colMunicipio, $campos, $colFecha]) {
            foreach (array_slice($complementos[$fuente] ?? [], $inicio) as $fila) {
                $nombre = $this->texto($fila[$colNombre] ?? null);
                $codigo = $this->texto($fila[$colExpediente] ?? null);
                $municipio = $this->texto($fila[$colMunicipio] ?? null);
                $expediente = $this->clave($codigo);
                if ($codigo === null || ! preg_match('/[0-9]/', $codigo)
                    || $this->esSubtotal($nombre) || $this->esSubtotal($codigo)
                    || (! isset($expedientes[$expediente]) && ($nombre === null || $municipio === null))) {
                    continue;
                }
                if ($fuente === 'entregados' || $fuente === 'pagados') {
                    $metadatos[$expediente][$fuente] = true;
                }
                if ($colFecha !== null) {
                    $fallas = [];
                    $fecha = $this->fecha($fila[$colFecha] ?? null, 'Fecha del movimiento', $fallas);
                    $tipo = $fuente === 'nuevos' ? 'entrada' : 'entrega';
                    if ($fecha !== null && (! isset($metadatos[$expediente][$tipo]) || $fecha < $metadatos[$expediente][$tipo])) {
                        $metadatos[$expediente][$tipo] = $fecha;
                    }
                }
                if (isset($expedientes[$expediente])) {
                    continue;
                }
                if ($campos !== []) {
                    $normalizada = array_fill(0, 26, null);
                    foreach (['nombre' => $colNombre, 'expediente' => $colExpediente, 'municipio' => $colMunicipio] + $campos as $campo => $indice) {
                        $normalizada[$indices[$campo]] = $fila[$indice] ?? null;
                    }
                } else {
                    $normalizada = array_slice($fila, 0, 26);
                }
                $hoja[] = $normalizada;
                $expedientes[$expediente] = true;
            }
        }

        foreach (array_slice($complementos['tegus'] ?? [], 9) as $fila) {
            $nombre = $this->texto($fila[1] ?? null);
            $codigo = $this->texto($fila[2] ?? null);
            $expediente = $this->clave($codigo);
            if ($nombre === null || $codigo === null || $this->texto($fila[4] ?? null) === null
                || $this->esEncabezadoRepetido($fila, $indices, $codigo)
                || $this->esSubtotal($codigo) || $this->esSubtotal($nombre)) {
                continue;
            }
            $metadatos[$expediente]['tegus'] = true;

            $historico = [];
            $fallasFecha = [];
            $historico['corte'] = $this->fecha($fila[12] ?? null, 'Corte de mora', $fallasFecha);
            foreach (['dias' => 13, 'anios' => 14, 'cuota' => 15, 'mora' => 16, 'saldo' => 17] as $campo => $columna) {
                $celda = $fila[$columna] ?? null;
                if ($this->texto($celda) === null || ! is_numeric($celda)) {
                    continue;
                }
                $historico[$campo] = (float) $celda;
            }
            $tipoExcel = $this->texto($fila[25] ?? null);
            $historico['tipo'] = $tipoExcel;
            $metadatos[$expediente]['ip_excel'] = array_filter($historico, fn ($valor) => $valor !== null);

            array_splice($fila, 17, 1);
            [$datosTitulo] = $this->leerFila($fila, $indices, true);
            $camposIp = ['aldea', 'fecha_incoado', 'fecha_emision', 'observaciones',
                'reg_prop_numero', 'reg_prop_tomo', 'reg_prop_fecha', 'ina_numero', 'ina_lista', 'ina_rollo', 'ina_fecha'];
            $metadatos[$expediente]['campos_ip'] = array_intersect_key($datosTitulo, array_flip($camposIp));
            if (! isset($expedientes[$expediente])) {
                $hoja[] = $fila;
                $expedientes[$expediente] = true;
            }
        }

        return [$hoja, $metadatos];
    }

    private function copiarFilasExcel(array $hoja, int $inicio, int $columnas): array
    {
        $filas = array_map(fn ($fila) => array_slice($fila, 0, $columnas), array_slice($hoja, $inicio));
        while ($filas !== [] && ! array_filter(end($filas), fn ($valor) => $this->texto($valor) !== null)) {
            array_pop($filas);
        }

        return $filas;
    }

    private function leerResumenHistorico(array $hoja): array
    {
        if (! preg_match('/\b(20[0-9]{2})\b/', $this->texto($hoja[3][1] ?? null) ?? '', $partes)) {
            return [];
        }

        $filas = [];
        foreach (['persona' => 7, 'empresa_campesina' => 25] as $tipo => $inicio) {
            foreach (array_slice($hoja, $inicio, 13) as $mes => $fila) {
                if ($this->texto($fila[1] ?? null) === null) {
                    continue;
                }
                $filas[] = [
                    'anio' => (int) $partes[1], 'beneficiario' => $tipo, 'mes' => $mes,
                    'etiqueta' => $this->texto($fila[1]), 'cantidad' => is_numeric($fila[18] ?? null) ? (int) $fila[18] : null,
                    'valor' => is_numeric($fila[19] ?? null) ? round((float) $fila[19], 2) : null,
                    'recibidos' => is_numeric($fila[2] ?? null) ? (int) $fila[2] : null,
                    'entregados' => is_numeric($fila[10] ?? null) ? (int) $fila[10] : null,
                ];
            }
        }

        return $filas;
    }

    private function leerLibroDiario(array $hoja): array
    {
        $recibos = [];
        foreach (array_slice($hoja, 4, null, true) as $indice => $fila) {
            $numero = $this->texto($fila[2] ?? null);
            $nombre = $this->texto($fila[3] ?? null);
            if ($numero === null || $nombre === null || ! preg_match('/[0-9]/', $numero) || $this->esSubtotal($nombre)) {
                continue;
            }

            $fallas = [];
            $nota = $this->texto($fila[11] ?? null);
            $anulado = preg_match('/\b(?:NULO|ANULAD[OA])\b/i', ($nota ?? '').' '.$nombre) === 1;
            $datos = [
                'id' => 'excel-'.($indice + 1), 'numero_recibo' => $numero, 'beneficiario' => $nombre,
                'fecha' => $this->fecha($fila[1] ?? null, 'Fecha del recibo', $fallas),
                'identidad' => $this->texto($fila[4] ?? null), 'telefono' => $this->texto($fila[10] ?? null),
                'descripcion' => $nota, 'estado' => $anulado ? 'anulado' : 'activo',
                'estado_cobro' => $anulado ? 'anulado' : 'historico', 'nulo' => $anulado,
                'banco' => null, 'expediente' => null,
            ];
            foreach (['area_has' => 5, 'valor_tierra' => 6, 'gastos_admon' => 7, 'otros_ingresos' => 8, 'total' => 9] as $campo => $columna) {
                $fallas = [];
                $valor = $fila[$columna] ?? null;
                $datos[$campo] = $this->texto($valor) === null ? null : $this->decimal($valor, $campo, $fallas, $campo === 'area_has' ? 6 : 2);
                if ($fallas) {
                    $datos[$campo] = null;
                }
            }
            $clave = hash('sha256', serialize(array_diff_key($datos, ['id' => true])));
            $recibos[$clave] ??= $datos;
        }

        return array_values($recibos);
    }

    private function leerEmpresasAlDia(array $hoja): array
    {
        $empresas = [];
        $expediente = null;

        foreach ($hoja as $fila) {
            $nombre = $this->texto($fila[1] ?? null);
            $codigo = $this->texto($fila[2] ?? null);
            $numero = $fila[0] ?? null;

            if ($nombre !== null || $codigo !== null || $numero !== null) {
                $expediente = null;
                if (is_numeric($numero) && $nombre !== null && $codigo !== null
                    && mb_strlen($nombre) <= 200 && mb_strlen($codigo) <= 50
                    && ! $this->esSubtotal($nombre) && ! $this->esSubtotal($codigo)) {
                    $expediente = $this->clave($codigo);
                    $empresas[$expediente] ??= ['expediente' => $codigo, 'nombre' => $nombre, 'filas' => []];
                }
            }

            if ($expediente === null) {
                continue;
            }
            $fallas = [];
            $datos = [
                'numero' => $nombre !== null ? (int) $numero : null,
                'fecha' => $this->fecha($fila[3] ?? null, 'Fecha del pago', $fallas),
                'referencia' => $this->texto($fila[4] ?? null),
            ];
            foreach (['area' => 5, 'saldo_inicial' => 6, 'tierra' => 7, 'gastos' => 8, 'total' => 9] as $campo => $columna) {
                $celda = $fila[$columna] ?? null;
                $fallas = [];
                $datos[$campo] = $this->texto($celda) === null ? null : $this->decimal($celda, $campo, $fallas, $campo === 'area' ? 6 : 2);
                if ($fallas) {
                    $datos[$campo] = null;
                }
            }
            if (array_filter($datos, fn ($valor) => $valor !== null) !== []) {
                $empresas[$expediente]['filas'][] = $datos + ['cabecera' => $nombre !== null];
            }
        }

        return array_values($empresas);
    }

    private function leerCarteraEmpresa(array $fila): array
    {
        $columnas = [
            'a_pagar' => 8, 'cuotas' => 9, 'fecha_expediente' => 10, 'tipo_cuota' => 11,
            'fecha_factura' => 14, 'forma_pago' => 15, 'pagado' => 19, 'fecha_al_excel' => 20,
            'modalidad' => 26, 'fondo' => 27, 'tramite' => 28, 'objeto' => 31, 'grupo' => 32,
            'organizacion' => 33, 'personeria' => 34, 'naturaleza' => 35, 'prima' => 36,
            'vence' => 37, 'vencido' => 38, 'protocolo' => 40, 'folio' => 41, 'registro_agrario' => 45,
        ];
        $cartera = [];

        foreach ($columnas as $campo => $columna) {
            $celda = $fila[$columna] ?? null;
            $texto = $this->texto($celda);
            if ($texto === null || preg_match('#^[/\.\-\s]+$#u', $texto) === 1) {
                continue;
            }
            $fallas = [];
            $valor = match ($campo) {
                'fecha_expediente', 'fecha_factura', 'fecha_al_excel', 'vence' => $this->fecha($celda, $campo, $fallas),
                'a_pagar', 'pagado', 'prima', 'cuotas' => $this->decimal($celda, $campo, $fallas, 2),
                default => $texto,
            };
            if ($campo === 'cuotas') {
                $valor = $valor >= 0 && floor($valor) === $valor ? (int) $valor : null;
            }
            if (! $fallas && $valor !== null) {
                $cartera[$campo] = $valor;
            }
        }

        return $cartera;
    }

    private function aplicarComplementos(Titulo $titulo, array $datos): void
    {
        $titulo->importado_inventario = true;
        if (! empty($datos['ip_excel'])) {
            $titulo->datos_ip_excel = array_replace($titulo->datos_ip_excel ?? [], $datos['ip_excel']);
        }
        foreach ($datos['campos_ip'] ?? [] as $campo => $valor) {
            if ($titulo->{$campo} === null && $valor !== null) {
                $titulo->{$campo} = $valor;
            }
        }
        if (! empty($datos['cartera'])) {
            $titulo->cartera_empresa_excel = array_replace($titulo->cartera_empresa_excel ?? [], $datos['cartera']);
        }
        if (! empty($datos['empresa']) && $titulo->beneficiario?->tipo === 'persona') {
            $titulo->beneficiario->update(['tipo' => 'empresa_campesina']);
        }
        if (! empty($datos['tegus']) && $titulo->estado === Titulo::ESTADO_EN_EXISTENCIA
            && ! MovimientoInventario::where('titulo_id', $titulo->id)->where('tipo', 'retorno_ip')->exists()
            && ! \App\Models\EnvioIpTitulo::where('titulo_id', $titulo->id)->whereNotNull('fecha_retorno')->exists()) {
            $titulo->estado = Titulo::ESTADO_EN_IP;
        }
        if (in_array($titulo->estado, [Titulo::ESTADO_EN_EXISTENCIA, Titulo::ESTADO_PAGADO_NO_ENTREGADO], true)) {
            if (! empty($datos['entregados'])) {
                $titulo->estado = Titulo::ESTADO_ENTREGADO;
            } elseif (! empty($datos['pagados'])) {
                $titulo->estado = Titulo::ESTADO_PAGADO_NO_ENTREGADO;
            }
        }
        if (! empty($datos['gratuito'])) {
            $titulo->tipo_titulo_id = TipoTitulo::firstOrCreate(['nombre' => 'Gratuito'])->id;
        }
        $titulo->save();

        foreach ([MovimientoInventario::ENTRADA, MovimientoInventario::ENTREGA] as $tipo) {
            if (! isset($datos[$tipo]) || ($tipo === MovimientoInventario::ENTREGA && $titulo->estado !== Titulo::ESTADO_ENTREGADO)) {
                continue;
            }
            MovimientoInventario::firstOrCreate(['titulo_id' => $titulo->id, 'tipo' => $tipo], [
                'fecha' => $datos[$tipo], 'lugar' => $titulo->municipio?->nombre ?? 'Regional',
                'responsable' => auth()->user()?->name ?? 'Importación Excel',
                'observaciones' => 'Fecha registrada en el libro de inventario del INA',
            ]);
        }
    }

    /* ---------------------------------------------------------------- lectura de una fila */

    /** @return array{0: array, 1: array<int, string>, 2: array<int, string>} datos normalizados, errores y avisos */
    private function leerFila(array $fila, array $c, bool $prueba): array
    {
        $fallas = [];
        $avisos = [];
        $get = fn (string $campo) => $fila[$c[$campo]] ?? null;
        $leerFecha = function (string $campo, string $etiqueta) use ($get, $prueba, &$avisos, &$fallas): ?string {
            $problemas = [];
            $fecha = $this->fecha($get($campo), $etiqueta, $problemas);
            if ($problemas) {
                if ($prueba) {
                    $avisos[] = $problemas[0].' Se guardará vacía en la carga de prueba.';
                } else {
                    $fallas[] = $problemas[0];
                }
            }

            return $fecha;
        };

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
            $municipio = 'Sin municipio asignado';
            $avisos[] = 'Falta el municipio. Se guardará como Sin municipio asignado.';
        } elseif (preg_match('/\p{N}/u', $municipio)) {
            $fallas[] = 'El nombre del municipio no puede contener números.';
        }

        $identidad = $this->texto($get('identidad'));
        if ($prueba && $identidad !== null && mb_strlen($identidad) > 30) {
            $avisos[] = 'La identidad del Excel excede la longitud permitida y requiere revisión.';
            $identidad = null;
        }

        $datos = [
            'nombre' => $nombre,
            'expediente' => $expediente,
            'identidad' => $this->limitar($identidad, 30, 'La identidad', $fallas),
            'municipio' => $municipio,
            'aldea' => $this->limitar($this->texto($get('aldea')), 150, 'La ubicación (aldea)', $fallas),
            'area_has' => $this->decimal($get('area_has'), 'El área (Has)', $fallas, 6),
            'fecha_incoado' => $leerFecha('fecha_incoado', 'La fecha de incoación'),
            'fecha_emision' => $leerFecha('fecha_emision', 'La fecha de emisión'),
            'valor_tierra' => $this->decimal($get('valor_tierra'), 'El valor de la tierra', $fallas, 2),
            'gastos_admon' => $this->decimal($get('gastos_admon'), 'Los gastos administrativos', $fallas, 2),
            'reg_prop_numero' => $this->limitar($this->texto($get('reg_prop_numero')), 50, 'El número del Registro de la Propiedad', $fallas),
            'reg_prop_tomo' => $this->limitar($this->texto($get('reg_prop_tomo')), 50, 'El tomo del Registro de la Propiedad', $fallas),
            'reg_prop_fecha' => $leerFecha('reg_prop_fecha', 'La fecha del Registro de la Propiedad'),
            'ina_numero' => $this->limitar($this->texto($get('ina_numero')), 50, 'El número del registro INA', $fallas),
            'ina_lista' => $this->limitar($this->texto($get('ina_lista')), 50, 'La lista del registro INA', $fallas),
            'ina_rollo' => $this->limitar($this->texto($get('ina_rollo')), 50, 'El rollo del registro INA', $fallas),
            'ina_fecha' => $leerFecha('ina_fecha', 'La fecha del registro INA'),
            'tipo' => $this->limitar($this->texto($get('tipo')), 100, 'El tipo', $fallas),
            'observaciones' => $this->texto($get('observaciones')),
        ];

        if ($datos['fecha_incoado'] && $datos['fecha_emision'] && $datos['fecha_emision'] < $datos['fecha_incoado']) {
            [$datos['fecha_incoado'], $datos['fecha_emision']] = [$datos['fecha_emision'], $datos['fecha_incoado']];
            $avisos[] = 'Se intercambiaron las fechas de incoación y emisión porque estaban invertidas.';
        }

        $datos['es_empresa'] = $datos['tipo'] !== null && preg_match(self::PATRON_EMPRESA, $datos['tipo']) === 1;

        return [$datos, $fallas, $avisos];
    }

    private function resultado(array $validas, array $errores, array $yaExistentes, int $leidas, int $subtotales, int $inicio, ?string $hoja, int $encabezados): array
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
                'encabezados_omitidos' => $encabezados,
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

    private function esEncabezadoRepetido(array $fila, array $columnas, ?string $expediente): bool
    {
        return preg_match('/\bEXP(?:EDIENTE)?\.?$/', $this->clave($expediente)) === 1
            && preg_match('/^AREA\b/', $this->clave($this->texto($fila[$columnas['area_has']] ?? null))) === 1
            && preg_match('/^VALOR\b/', $this->clave($this->texto($fila[$columnas['valor_tierra']] ?? null))) === 1;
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
            if ($decimales === 6) {
                $limpio = preg_replace('/(?i)ha(?:s)?\.?$/', '', $limpio);
                if (preg_match('/^-?\d{1,3}(?:\.\d{3})+,\d+$/', $limpio)) {
                    $limpio = str_replace('.', '', $limpio);
                } elseif (preg_match('/^-?\d{1,3}(?:,\d{3})+\.\d+$/', $limpio)) {
                    $limpio = str_replace(',', '', $limpio);
                }
                $limpio = str_replace(',', '.', $limpio);
                if (preg_match('/^-?\d+(?:\.\d+){2,}$/', $limpio)) {
                    [$entero, $fraccion] = explode('.', $limpio, 2);
                    $limpio = $entero.'.'.str_replace('.', '', $fraccion);
                }
            } else {
                $limpio = str_replace(',', '', $limpio);
            }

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

                if ($t === '' || preg_match('#^[/\.\-\s]+$#u', $t) === 1) {
                    return null;
                }

                $t = preg_replace('#\s*([/.-])\s*#', '$1', $t);
                $t = preg_replace('#/{2,}#', '/', $t);
                $t = preg_replace('#^(\d{2})(\d{2})/(\d{2}|\d{4})$#', '$1/$2/$3', $t);
                $t = preg_replace('#^(\d{1,2})/(\d{2})(\d{4})$#', '$1/$2/$3', $t);

                // En el libro hay años del siglo XXI con el cero omitido, como 226 por 2026.
                if (preg_match('#^(\d{1,2})[/\-.](\d{1,2})[/\-.](\d{2}|2\d{2}|\d{4})$#', $t, $m)) {
                    $dia = (int) $m[1];
                    $mes = (int) $m[2];
                    $anio = (int) $m[3];
                    if (strlen($m[3]) === 2) {
                        $anio += $anio >= 69 ? 1900 : 2000;
                    } elseif (strlen($m[3]) === 3) {
                        $anio += 1800;
                    }
                    if ($mes > 12 && $dia <= 12) {
                        [$dia, $mes] = [$mes, $dia];
                    }
                    $fecha = Carbon::createSafe($anio, $mes, $dia);
                } elseif (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})$#', $t, $m)) {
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
