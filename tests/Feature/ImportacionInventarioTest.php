<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\Titulo;
use App\Services\ImportacionInventarioService;
use App\Services\LectorExcel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImportacionInventarioTest extends TestCase
{
    use RefreshDatabase;

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private function servicio(): ImportacionInventarioService
    {
        return app(ImportacionInventarioService::class);
    }

    /** Una fila de la hoja INVENTARIO con las columnas en su lugar (A=0, B=1...). */
    private function fila(array $valores): array
    {
        $fila = array_fill(0, 26, null);

        foreach ($valores as $campo => $valor) {
            $fila[$this->servicio()->indiceDeLetra(config("importacion.columnas_inventario.{$campo}"))] = $valor;
        }

        return $fila;
    }

    private function titulo(array $extra = []): array
    {
        static $n = 0;
        $n++;

        return $this->fila($extra + [
            'nombre' => "Beneficiario {$n}", 'expediente' => "EXP-{$n}", 'identidad' => sprintf('0101-1990-%05d', $n),
            'municipio' => 'La Ceiba', 'aldea' => 'El Pital', 'area_has' => 2.5,
            'fecha_incoado' => '10/01/2020', 'fecha_emision' => '15/03/2020',
            'valor_tierra' => 1000, 'gastos_admon' => 200,
        ]);
    }

    /** Hoja como la del INA: títulos, fila de encabezados en la 9 y datos desde la 10. */
    private function hoja(array ...$filas): array
    {
        $hoja = array_fill(0, 7, array_fill(0, 26, null));
        $hoja[0][0] = 'INVENTARIO DE TÍTULOS DE PROPIEDAD - CARTERA DE TÍTULOS, DEUDA AGRARIA';
        $hoja[7] = array_fill(0, 26, null);
        $hoja[8] = $this->fila(['nombre' => 'NOMBRE DEL BENEFICIARIO', 'expediente' => 'Nº EXPEDIENTE', 'municipio' => 'MUNICIPIO']);

        return array_merge($hoja, $filas);
    }

    private function usarHoja(array $hoja): void
    {
        $this->app->instance(LectorExcel::class, new class($hoja) extends LectorExcel {
            public function __construct(private array $hoja)
            {
            }

            public function leerHoja(string $ruta, string $hoja): array
            {
                return [$this->hoja, 'INVENTARIO'];
            }
        });
    }

    private function archivo(): UploadedFile
    {
        return UploadedFile::fake()->create('inventario.xlsx', 10, self::XLSX);
    }

    /* ---------- Análisis de las filas ---------- */

    public function test_cartera_eacp_conserva_valor_pagado_y_calcula_con_la_fecha_ina(): void
    {
        $principal = $this->hoja($this->titulo([
            'expediente' => 'CARTERA-INA', 'fecha_emision' => '01/02/2024', 'ina_fecha' => '31/01/2025',
            'valor_tierra' => 1000, 'gastos_admon' => 200,
        ]));
        $fila = array_fill(0, 20, null);
        $fila[2] = 'Empresa de prueba';
        $fila[4] = 'CARTERA-INA';
        $fila[5] = 'La Ceiba';
        $fila[8] = 1500;
        $fila[9] = 5;
        $fila[19] = 350;
        $extras = ['empresas' => [...array_fill(0, 8, []), $fila]];
        $servicio = $this->servicio();
        $servicio->importar($servicio->analizar($principal, 'INVENTARIO', false, $extras)['filas']);
        $servicio->importar($servicio->analizar($principal, 'INVENTARIO', false, $extras)['filas']);

        $data = $this->getJson('/api/v1/cartera-empresas')->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        $this->assertEquals(1200, $data['saldo']);
        $this->assertEquals(350, $data['pagado']);
        $this->assertSame('31/01/2025', $data['corte']);
        $this->assertSame(365, $data['dias']);
        $this->assertEqualsWithDelta(365 / 360, $data['anios'], 0.0000001);
        $this->assertEquals(300, $data['cuota']);
        $this->assertEquals(1200, $data['mora']);
    }


    public function test_separadores_sin_numeros_se_leen_como_fecha_vacia(): void
    {
        $resultado = $this->servicio()->analizar($this->hoja($this->titulo([
            'fecha_incoado' => '/ /',
        ])));

        $this->assertTrue($resultado['resultado']['puede_confirmar']);
        $this->assertEmpty($resultado['resultado']['avisos']);
        $this->assertNull($resultado['filas'][0]['fecha_incoado']);
    }

    public function test_invent_eacp_importa_empresas_y_su_fecha_de_recepcion_sin_duplicados(): void
    {
        $principal = $this->hoja($this->titulo(['expediente' => 'EACP-EXISTENTE']));
        $servicio = $this->servicio();
        $servicio->importar($servicio->analizar($principal)['filas']);

        $encabezado = array_fill(0, 14, null);
        $encabezado[8] = 'INCOADO';
        $encabezado[13] = 'RECIBIDO REGIONAL';
        $empresa = function (string $expediente): array {
            $fila = array_fill(0, 14, null);
            $fila[2] = 'Cooperativa de prueba';
            $fila[4] = $expediente;
            $fila[5] = 'La Ceiba';
            $fila[8] = '01/02/2026';
            $fila[12] = '02/02/2026';
            $fila[13] = '03/02/2026';

            return $fila;
        };

        $extras = ['empresas' => [...array_fill(0, 8, []), $encabezado, $empresa('EACP-EXISTENTE'), $empresa('EACP-NUEVO')]];
        foreach (range(1, 2) as $intento) {
            $analisis = $servicio->analizar($principal, 'INVENTARIO', false, $extras);
            $this->assertTrue($analisis['resultado']['puede_confirmar']);
            $servicio->importar($analisis['filas']);
        }
        $this->assertDatabaseCount('titulos', 2);
        $this->assertDatabaseCount('movimientos_inventario', 2);
        $this->assertSame(2, Titulo::whereHas('beneficiario', fn ($q) => $q->where('tipo', 'empresa_campesina'))->count());
        $this->getJson('/api/v1/inventario/resumen-mensual?anio=2026')->assertOk()
            ->assertJsonPath('data.grupos.0.beneficiario', 'empresa_campesina')
            ->assertJsonPath('data.grupos.0.mes', '02')->assertJsonPath('data.grupos.0.cantidad', 2);
    }


    public function test_reimportar_complementa_titulos_sin_inventar_fechas_de_envio_o_entrega(): void
    {
        $hoja = $this->hoja($this->titulo(['expediente' => 'TEG-1']), $this->titulo(['expediente' => 'ENT-1']));
        $servicio = $this->servicio();
        $servicio->importar($servicio->analizar($hoja)['filas']);
        $tegus = $hoja[9];
        array_splice($tegus, 17, 0, [null]);
        $entrada = array_fill(0, 14, null);
        $entrada[2] = 'ENT-1';
        $entrada[13] = '12/04/2026';
        $entrega = [null, null, null, 'ENT-1'];

        $analisis = $servicio->analizar($hoja, 'INVENTARIO', false, [
            'tegus' => [...array_fill(0, 9, []), $tegus],
            'nuevos' => [...array_fill(0, 9, []), $entrada],
            'entregados' => [...array_fill(0, 6, []), $entrega],
            'gratuitos' => ['ENT-1'],
        ]);
        $this->assertTrue($analisis['resultado']['puede_confirmar']);
        $servicio->importar($analisis['filas']);
        $servicio->importar($analisis['filas']);

        $this->assertDatabaseCount('titulos', 2);
        $this->assertDatabaseCount('movimientos_inventario', 1);
        $this->assertDatabaseHas('movimientos_inventario', ['tipo' => 'entrada', 'fecha' => '2026-04-12']);
        $this->assertSame('Gratuito', Titulo::where('expediente', 'ENT-1')->firstOrFail()->tipoTitulo->nombre);
        $this->getJson('/api/v1/ip/titulos')->assertOk()
            ->assertJsonPath('data.0.expediente', 'TEG-1')->assertJsonPath('data.0.fecha_envio', null);
        $this->getJson('/api/v1/inventario/resumen-mensual?anio=2026')->assertOk()
            ->assertJsonCount(1, 'data.grupos')->assertJsonPath('data.grupos.0.mes', '04');
    }


    public function test_libro_importa_historial_y_estados_sin_duplicar_ni_crear_abonos(): void
    {
        $hoja = $this->hoja($this->titulo(['expediente' => 'BASE-1']));
        $nuevos = [1, 'Beneficiario nuevo', 'NUEVO-1', 'Aldea', 'Tela', 2, '02/01/2026',
            null, 100, 10, 110, null, null, '05/01/2026'];
        $entregados = [null, 1, 'Otro beneficiario', 'ENT-2', null, null, 'Tela', null, 'Aldea', 3,
            '02/01/2025', null, '05/01/2025', 200, 10];
        $pagados = $this->titulo(['expediente' => 'PAG-3', 'municipio' => 'Tela']);
        $recibo = [1, '21/01/2026', '0081', 'Beneficiario nuevo', '0012', 2, 100, 10, 0, 110];
        $auxiliar = $this->titulo(['expediente' => 'AUX-4', 'municipio' => 'Tela']);
        $resumen = [...array_fill(0, 8, []), [null, 'ENERO']];
        $resumen[3][1] = 'DEL 1 DE ENERO 2026 AL 31 DE DICIEMBRE DEL 2026';
        $resumen[8][18] = 1;
        $resumen[8][19] = 110;
        $comp = [
            'nuevos' => [...array_fill(0, 9, []), $nuevos],
            'entregados' => [...array_fill(0, 6, []), $entregados],
            'pagados' => [$pagados],
            'resumen' => [...array_fill(0, 9, []), $auxiliar],
            'libro_diario' => [...array_fill(0, 4, []), $recibo, $recibo],
            'hoja4' => [...array_fill(0, 6, []), $auxiliar],
            'resumen_mensual' => $resumen,
        ];

        $servicio = $this->servicio();
        for ($i = 0; $i < 2; $i++) {
            $analisis = $servicio->analizar($hoja, 'INVENTARIO', false, $comp);
            $this->assertTrue($analisis['resultado']['puede_confirmar']);
            $servicio->importar($analisis['filas']);
        }

        $this->assertDatabaseCount('titulos', 5);
        $this->assertDatabaseCount('abonos', 0);
        $this->assertDatabaseHas('titulos', ['expediente' => 'ENT-2', 'estado' => Titulo::ESTADO_ENTREGADO]);
        $this->assertDatabaseHas('titulos', ['expediente' => 'PAG-3', 'estado' => Titulo::ESTADO_PAGADO_NO_ENTREGADO]);
        $this->assertDatabaseHas('movimientos_inventario', ['tipo' => 'entrada', 'fecha' => '2026-01-05']);
        $this->assertDatabaseMissing('movimientos_inventario', ['tipo' => 'entrega']);
        $this->getJson('/api/v1/libro-diario?buscar=0081')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.estado_cobro', 'historico')
            ->assertJsonPath('data.0.numero_recibo', '0081')->assertJsonPath('totales.total', '110.00');
        $this->getJson('/api/v1/inventario/resumen-mensual?anio=2026')->assertOk()
            ->assertJsonPath('data.referencia_excel.0.valor', 110);
    }

    public function test_operador_importa_en_su_regional_aunque_envie_otra_en_el_encabezado(): void
    {
        $regional = \App\Models\Regional::firstOrFail();
        $otra = \App\Models\Regional::create(['nombre' => 'Otra regional']);
        \Laravel\Sanctum\Sanctum::actingAs(\App\Models\User::factory()->create([
            'rol' => 'operador_regional', 'regional_id' => $regional->id,
        ]));
        $this->usarHoja($this->hoja($this->titulo(['expediente' => 'IMPORT-OPERADOR'])));
        $ruta = '/api/v1/importaciones/inventario/';
        $encabezados = ['X-Regional-Id' => (string) $otra->id];
        $token = $this->postJson($ruta.'previsualizar', ['archivo' => $this->archivo()], $encabezados)
            ->assertOk()->json('data.token');
        $this->assertNotEmpty($token);
        $this->postJson($ruta.'confirmar', ['token' => $token], $encabezados)->assertCreated();
        $this->assertDatabaseHas('titulos', ['expediente' => 'IMPORT-OPERADOR', 'regional_id' => $regional->id]);
    }


    public function test_analiza_filas_validas_con_totales_y_omite_subtotales_y_filas_en_blanco(): void
    {
        $hoja = $this->hoja(
            $this->titulo(['expediente' => 'A-1', 'nombre' => 'María Núñez']),
            $this->titulo(['expediente' => 'A-2', 'municipio' => 'Tela', 'area_has' => 1, 'valor_tierra' => 500, 'gastos_admon' => 50]),
            array_fill(0, 26, null),
            $this->fila(['nombre' => 'TOTAL', 'area_has' => 3.5, 'valor_tierra' => 1500, 'gastos_admon' => 250]),
        );

        $a = $this->servicio()->analizar($hoja, 'INVENTARIO');
        $r = $a['resultado'];

        $this->assertSame(10, $r['primera_fila_de_datos']);
        $this->assertSame(2, $r['resumen']['filas_leidas']);
        $this->assertSame(2, $r['resumen']['validas']);
        $this->assertSame(1, $r['resumen']['subtotales_omitidos']);
        $this->assertSame(0, $r['resumen']['con_errores']);
        $this->assertSame('3.500000', $r['resumen']['area_has']);
        $this->assertSame('1500.00', $r['resumen']['valor_tierra']);
        $this->assertSame('250.00', $r['resumen']['gastos_admon']);
        $this->assertSame('1750.00', $r['resumen']['total']);
        $this->assertSame(['La Ceiba', 'Tela'], $r['nuevos']['municipios']);
        $this->assertSame(2, $r['nuevos']['beneficiarios']);
        $this->assertTrue($r['puede_confirmar']);
        $this->assertSame('2020-01-10', $a['filas'][0]['fecha_incoado']);
        $this->assertSame(0, Titulo::count(), 'Analizar no debe escribir en la base de datos.');
    }

    public function test_si_no_hay_fila_de_encabezados_los_datos_empiezan_en_la_fila_10(): void
    {
        $hoja = array_fill(0, 9, array_fill(0, 26, null));
        $hoja[] = $this->titulo(['expediente' => 'B-1']);

        $r = $this->servicio()->analizar($hoja)['resultado'];

        $this->assertSame(1, $r['resumen']['validas']);
        $this->assertSame(10, $r['primera_fila_de_datos']);
    }

    public function test_lista_cada_fila_con_error_con_su_numero_y_no_deja_confirmar(): void
    {
        $hoja = $this->hoja(
            $this->titulo(['expediente' => 'OK-1']),                                              // fila 10
            $this->titulo(['expediente' => 'MAL-1', 'area_has' => '500. MZ']),                   // fila 11
            $this->titulo(['expediente' => 'MAL-2', 'nombre' => null]),                          // fila 12
            $this->titulo(['expediente' => 'MAL-3', 'fecha_emision' => 'ayer']),                 // fila 13
            $this->titulo(['expediente' => 'MAL-4', 'fecha_incoado' => '01/01/2021', 'fecha_emision' => '01/01/2020']), // fila 14
            $this->titulo(['expediente' => 'OK-1']),                                              // fila 15 repetido
            $this->titulo(['expediente' => 'MAL-5', 'valor_tierra' => -10, 'municipio' => null]), // fila 16
            $this->titulo(['expediente' => null]),                                                // fila 17
        );

        $r = $this->servicio()->analizar($hoja)['resultado'];
        $porFila = collect($r['errores'])->keyBy('fila');

        $this->assertSame(3, $r['resumen']['validas']);
        $this->assertSame(5, $r['resumen']['con_errores']);
        $this->assertFalse($r['puede_confirmar']);

        $this->assertStringContainsString('El área (Has) no es un número (dice «500. MZ»)', $porFila[11]['errores'][0]);
        $this->assertSame(['Falta el nombre del beneficiario.'], $porFila[12]['errores']);
        $this->assertStringContainsString('La fecha de emisión no es una fecha válida', $porFila[13]['errores'][0]);
        $avisos = collect($r['avisos'])->keyBy('fila');
        $this->assertStringContainsString('Se intercambiaron las fechas', $avisos[14]['mensajes'][0]);
        $this->assertStringContainsString('Expediente repetido', $avisos[15]['mensajes'][0]);
        $this->assertStringContainsString('Sin municipio asignado', $avisos[16]['mensajes'][0]);
        $this->assertCount(1, $porFila[16]['errores']);
        $this->assertSame(['Falta el número de expediente.'], $porFila[17]['errores']);
    }

    public function test_conserva_la_emision_cuando_coincide_con_la_incoacion(): void
    {
        $hoja = $this->hoja($this->titulo([
            'fecha_incoado' => '10/01/2020',
            'fecha_emision' => '10/01/2020',
        ]));

        $fila = $this->servicio()->analizar($hoja)['filas'][0];

        $this->assertSame('2020-01-10', $fila['fecha_incoado']);
        $this->assertSame('2020-01-10', $fila['fecha_emision']);
    }

    public function test_acepta_fechas_de_excel_como_numero_de_serie_y_montos_con_texto(): void
    {
        $hoja = $this->hoja($this->titulo([
            'fecha_incoado' => 44927, 'fecha_emision' => 44958.0, 'valor_tierra' => 'Lps. 1,500.50', 'gastos_admon' => '350',
        ]));

        $f = $this->servicio()->analizar($hoja)['filas'][0];

        $this->assertSame('2023-01-01', $f['fecha_incoado']);
        $this->assertSame('2023-02-01', $f['fecha_emision']);
        $this->assertSame(1500.5, $f['valor_tierra']);
        $this->assertSame(350.0, $f['gastos_admon']);
    }

    public function test_los_expedientes_que_ya_existen_se_omiten_y_no_son_error(): void
    {
        $ben = Beneficiario::create(['nombre' => 'Ya Estaba', 'identidad' => '0101-1980-00001']);
        Titulo::create(['expediente' => 'EXISTE-1', 'beneficiario_id' => $ben->id, 'municipio_id' => Municipio::create(['nombre' => 'La Ceiba'])->id]);

        $hoja = $this->hoja($this->titulo(['expediente' => 'existe-1']), $this->titulo(['expediente' => 'NUEVO-1']), $this->titulo(['expediente' => 'NUEVO-2']));

        $r = $this->servicio()->analizar($hoja)['resultado'];

        $this->assertSame(2, $r['resumen']['validas']);
        $this->assertSame(1, $r['resumen']['ya_existentes']);
        $this->assertSame(0, $r['resumen']['con_errores']);
        $this->assertSame('existe-1', $r['ya_existentes'][0]['expediente']);
        $this->assertSame([], $r['nuevos']['municipios'], 'La Ceiba ya existe.');
    }

    /* ---------- Carga ---------- */

    public function test_la_carga_crea_titulos_beneficiarios_y_catalogos_y_reutiliza_lo_que_ya_existe(): void
    {
        $existente = Municipio::create(['nombre' => 'La Ceiba']);
        $ben = Beneficiario::create(['nombre' => 'Persona Vieja', 'identidad' => '0101-1990-99999']);

        $hoja = $this->hoja(
            $this->titulo(['expediente' => 'C-1', 'municipio' => 'LA CEIBA', 'nombre' => 'Persona Vieja', 'identidad' => '0101-1990-99999']),
            $this->titulo(['expediente' => 'C-2', 'municipio' => 'Jutiapa', 'nombre' => 'Persona Vieja', 'identidad' => '0101-1990-99999']),
            $this->titulo(['expediente' => 'C-3', 'municipio' => 'Jutiapa', 'nombre' => 'Empresa El Jazmín', 'identidad' => null, 'tipo' => 'E.A.C.P.']),
            $this->titulo(['expediente' => 'C-4', 'municipio' => 'Jutiapa', 'nombre' => 'Empresa El Jazmín', 'identidad' => null, 'tipo' => 'E.A.C.P.', 'observaciones' => 'CON PROBLEMAS']),
        );

        $a = $this->servicio()->analizar($hoja);
        $this->assertSame(['Jutiapa'], $a['resultado']['nuevos']['municipios']);
        $this->assertSame(['E.A.C.P.'], $a['resultado']['nuevos']['tipos_titulo']);
        $this->assertSame(1, $a['resultado']['nuevos']['beneficiarios']);

        $creados = $this->servicio()->importar($a['filas']);

        $this->assertSame(['titulos' => 4, 'beneficiarios' => 1, 'municipios' => 1, 'tipos_titulo' => 1, 'omitidos_ya_existentes' => 0], $creados);
        $this->assertSame(4, Titulo::count());
        $this->assertSame(2, Beneficiario::count());
        $this->assertSame(2, Municipio::count());

        $c1 = Titulo::where('expediente', 'C-1')->first();
        $this->assertSame($existente->id, $c1->municipio_id);
        $this->assertSame($ben->id, $c1->beneficiario_id);
        $this->assertSame(Titulo::ESTADO_EN_EXISTENCIA, $c1->estado);
        $this->assertSame('1200.00', number_format($c1->total, 2, '.', ''));
        $this->assertSame('2.500000', $c1->area_has);

        $empresa = Beneficiario::where('nombre', 'Empresa El Jazmín')->first();
        $this->assertSame('empresa_campesina', $empresa->tipo);
        $this->assertSame($empresa->id, Titulo::where('expediente', 'C-3')->value('beneficiario_id'));
        $this->assertSame('CON PROBLEMAS', Titulo::where('expediente', 'C-4')->value('observaciones'));
    }

    public function test_lee_el_registro_de_la_propiedad_y_el_registro_ina(): void
    {
        $hoja = $this->hoja($this->titulo([
            'expediente' => 'R-1', 'reg_prop_numero' => 123, 'reg_prop_tomo' => '45', 'reg_prop_fecha' => '05/06/2021',
            'ina_numero' => '77', 'ina_lista' => '9', 'ina_rollo' => '3', 'ina_fecha' => 44562,
        ]));

        $a = $this->servicio()->analizar($hoja);
        $this->servicio()->importar($a['filas']);

        $t = Titulo::where('expediente', 'R-1')->first();
        $this->assertSame('123', $t->reg_prop_numero);
        $this->assertSame('2021-06-05', $t->reg_prop_fecha->toDateString());
        $this->assertSame('2022-01-01', $t->ina_fecha->toDateString());
        $this->assertSame('3', $t->ina_rollo);
    }

    /* ---------- Endpoints ---------- */

    public function test_previsualizar_y_confirmar_cargan_el_inventario_una_sola_vez(): void
    {
        $this->usarHoja($this->hoja($this->titulo(['expediente' => 'E-1']), $this->titulo(['expediente' => 'E-2'])));

        $vista = $this->post('/api/v1/importaciones/inventario/previsualizar', ['archivo' => $this->archivo()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.resumen.validas', 2)
            ->assertJsonPath('data.puede_confirmar', true)
            ->assertJsonPath('message', 'Archivo revisado sin errores. Confirma para cargar los datos.');

        $this->assertSame(0, Titulo::count());
        $token = $vista->json('data.token');

        $this->postJson('/api/v1/importaciones/inventario/confirmar', ['token' => $token])
            ->assertCreated()
            ->assertJsonPath('data.titulos', 2);

        $this->assertSame(2, Titulo::count());

        $this->postJson('/api/v1/importaciones/inventario/confirmar', ['token' => $token])
            ->assertStatus(422)
            ->assertJsonPath('message', 'La vista previa venció o no existe. Sube el archivo otra vez para revisarlo.');
        $this->assertSame(2, Titulo::count());

        // Subir el mismo libro de nuevo no duplica nada.
        $this->post('/api/v1/importaciones/inventario/previsualizar', ['archivo' => $this->archivo()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.resumen.ya_existentes', 2)
            ->assertJsonPath('data.puede_confirmar', false)
            ->assertJsonPath('data.token', null)
            ->assertJsonPath('message', 'No hay títulos nuevos para cargar.');
    }

    public function test_con_errores_no_se_entrega_token_y_no_se_carga_nada(): void
    {
        $this->usarHoja($this->hoja($this->titulo(['expediente' => 'OK-1']), $this->titulo(['expediente' => 'MAL-1', 'nombre' => null])));

        $r = $this->post('/api/v1/importaciones/inventario/previsualizar', ['archivo' => $this->archivo()], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.resumen.con_errores', 1)
            ->assertJsonPath('data.errores.0.fila', 11)
            ->assertJsonPath('data.token', null)
            ->assertJsonPath('data.puede_confirmar', false);

        $this->assertStringContainsString('filas con errores', $r->json('message'));

        $this->postJson('/api/v1/importaciones/inventario/confirmar', ['token' => '2f1c6f3e-8d44-4b8e-9a0b-1c2d3e4f5a6b'])->assertStatus(422);
        $this->postJson('/api/v1/importaciones/inventario/confirmar', ['token' => 'cualquiera'])->assertStatus(422);
        $this->assertSame(0, Titulo::count());
    }

    public function test_pide_el_archivo_y_valida_el_tipo(): void
    {
        $this->postJson('/api/v1/importaciones/inventario/previsualizar', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['archivo']);

        $this->post('/api/v1/importaciones/inventario/previsualizar',
            ['archivo' => UploadedFile::fake()->create('datos.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('errors.archivo.0', 'El archivo debe ser un libro de Excel (.xlsx o .xls).');
    }

    public function test_si_la_hoja_no_existe_responde_con_las_hojas_del_libro(): void
    {
        $this->app->instance(LectorExcel::class, new class extends LectorExcel {
            public function leerHoja(string $ruta, string $hoja): array
            {
                throw new \RuntimeException("El libro no tiene una hoja llamada «{$hoja}». Hojas encontradas: RESUMEN.");
            }
        });

        $this->post('/api/v1/importaciones/inventario/previsualizar', ['archivo' => $this->archivo(), 'hoja' => 'Otra'], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'El libro no tiene una hoja llamada «Otra». Hojas encontradas: RESUMEN.');
    }

    public function test_la_importacion_exige_sesion(): void
    {
        $this->autenticado = false;
        app('auth')->forgetGuards();

        $this->postJson('/api/v1/importaciones/inventario/previsualizar')->assertStatus(401);
        $this->postJson('/api/v1/importaciones/inventario/confirmar')->assertStatus(401);
    }

    public function test_el_indice_de_las_letras_de_columna(): void
    {
        $s = $this->servicio();

        $this->assertSame(0, $s->indiceDeLetra('A'));
        $this->assertSame(25, $s->indiceDeLetra('Z'));
        $this->assertSame(26, $s->indiceDeLetra('AA'));
    }

    /* ---------- Archivo .xlsx real (necesita maatwebsite/excel) ---------- */

    public function test_rechaza_excel_que_supera_el_limite_de_columnas(): void
    {
        $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $libro->getActiveSheet()->setTitle('INVENTARIO')->setCellValue([513, 1], 'Fuera de rango');
        $ruta = tempnam(sys_get_temp_dir(), 'ina');
        try {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->save($ruta);
            $archivo = new UploadedFile($ruta, 'inventario.xlsx', self::XLSX, null, true);
            $this->post('/api/v1/importaciones/inventario/previsualizar', ['archivo' => $archivo], ['Accept' => 'application/json'])
                ->assertUnprocessable()->assertJsonPath('message', 'El libro excede el límite de hojas, filas o celdas permitido.');
        } finally {
            unlink($ruta);
        }
    }

    public function test_lee_un_xlsx_real_y_lo_importa(): void
    {
        if (! LectorExcel::disponible()) {
            $this->markTestSkipped('Falta instalar maatwebsite/excel.');
        }

        $libro = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $libro->getActiveSheet()->setTitle('RESUMEN');
        $hoja = $libro->createSheet()->setTitle('INVENTARIO');

        foreach ($this->hoja($this->titulo(['expediente' => 'X-1', 'fecha_incoado' => 44927, 'fecha_emision' => 44958])) as $i => $fila) {
            foreach ($fila as $j => $valor) {
                if ($valor !== null) {
                    $hoja->setCellValue([$j + 1, $i + 1], $valor);
                }
            }
        }

        $ruta = tempnam(sys_get_temp_dir(), 'ina').'.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($libro))->save($ruta);

        $archivo = new UploadedFile($ruta, 'inventario.xlsx', self::XLSX, null, true);

        $vista = $this->post('/api/v1/importaciones/inventario/previsualizar', ['archivo' => $archivo], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.hoja', 'INVENTARIO')
            ->assertJsonPath('data.resumen.validas', 1)
            ->assertJsonPath('data.resumen.con_errores', 0);

        $this->postJson('/api/v1/importaciones/inventario/confirmar', ['token' => $vista->json('data.token')])->assertCreated();

        $this->assertSame('2023-01-01', Titulo::where('expediente', 'X-1')->first()->fecha_incoado->toDateString());

        @unlink($ruta);
    }
}
