<?php

namespace Tests\Feature;

use App\Exports\ReporteExport;
use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\TipoTitulo;
use App\Models\Titulo;
use App\Services\DocumentosService;
use App\Services\ReporteService;
use Database\Seeders\CuentasBancariasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class ReportesExportablesTest extends TestCase
{
    use RefreshDatabase;

    private function titulo(array $extra = [], string $municipio = 'La Ceiba', ?string $tipo = null, string $nombre = 'Juan Pérez'): Titulo
    {
        $ben = Beneficiario::create(['nombre' => $nombre, 'identidad' => uniqid(), 'telefono' => '9999-0000']);

        return Titulo::create($extra + [
                'expediente' => 'EXP-'.uniqid(),
                'beneficiario_id' => $ben->id,
                'municipio_id' => Municipio::firstOrCreate(['nombre' => $municipio])->id,
                'tipo_titulo_id' => $tipo ? TipoTitulo::firstOrCreate(['nombre' => $tipo])->id : null,
                'aldea' => 'El Pital',
                'area_has' => 2.5,
                'fecha_incoado' => '2020-01-10',
                'fecha_emision' => '2020-03-15',
                'valor_tierra' => 1000,
                'gastos_admon' => 200,
            ]);
    }

    private function orden(Titulo $titulo, string $fecha = '2026-01-05', array $extra = []): int
    {
        $this->seed(CuentasBancariasSeeder::class);

        return $this->postJson('/api/v1/ordenes-ingreso', $extra + [
                'numero' => 'OI-'.uniqid(), 'fecha' => $fecha, 'titulo_id' => $titulo->id, 'forma_pago' => 'contado',
            ])->assertCreated()->json('data.id');
    }

    private function abonar(int $orden, string $recibo, string $fecha, array $montos): int
    {
        return $this->postJson("/api/v1/ordenes-ingreso/{$orden}/abonos", [
                'numero_recibo' => $recibo, 'fecha' => $fecha,
            ] + $montos)->assertCreated()->json('data.abono.id');
    }

    private function seccion(array $r, int $i = 0): array
    {
        return $r['data']['secciones'][$i];
    }

    /* ---------- Existencias ---------- */

    public function test_existencias_lista_solo_los_titulos_en_existencia_con_totales(): void
    {
        $a = $this->titulo(['expediente' => 'A-1', 'area_has' => 2.5], 'La Ceiba', 'Gratuito');
        $this->titulo(['expediente' => 'B-2', 'area_has' => 1, 'valor_tierra' => 500, 'gastos_admon' => 50], 'Tela');
        $fuera = $this->titulo(['expediente' => 'C-3']);
        Titulo::whereKey($fuera->id)->update(['estado' => Titulo::ESTADO_ENTREGADO]);

        $r = $this->getJson('/api/v1/reportes/existencias')->assertOk()->json();
        $s = $this->seccion($r);

        $this->assertSame('Existencias de títulos', $r['data']['titulo']);
        $this->assertSame(['A-1', 'B-2'], array_column($s['filas'], 'expediente'));
        $this->assertSame('Gratuito', $s['filas'][0]['tipo']);
        $this->assertSame('1200.00', $s['filas'][0]['total']);
        $this->assertSame('Total: 2 títulos', $s['totales']['expediente']);
        $this->assertEquals(3.5, (float) $s['totales']['area_has']);
        $this->assertSame('1500.00', $s['totales']['valor_tierra']);
        $this->assertSame('250.00', $s['totales']['gastos_admon']);
        $this->assertSame('1750.00', $s['totales']['total']);
        $this->assertContains('Expediente', array_column($s['columnas'], 'etiqueta'));
    }

    public function test_existencias_filtra_por_municipio_y_lo_muestra_en_los_filtros(): void
    {
        $this->titulo(['expediente' => 'A-1']);
        $tela = $this->titulo(['expediente' => 'B-2'], 'Tela');

        $r = $this->getJson('/api/v1/reportes/existencias?municipio_id='.$tela->municipio_id)->assertOk()->json();

        $this->assertSame(['B-2'], array_column($this->seccion($r)['filas'], 'expediente'));
        $this->assertSame('Tela', $r['data']['filtros']['Municipio']);
    }

    public function test_existencias_sin_datos_devuelve_totales_en_cero(): void
    {
        $r = $this->getJson('/api/v1/reportes/existencias')->assertOk()->json();

        $this->assertSame([], $this->seccion($r)['filas']);
        $this->assertSame('0.00', $this->seccion($r)['totales']['total']);
    }

    /* ---------- Órdenes ---------- */

    public function test_ordenes_suma_lo_vigente_y_no_cuenta_las_anuladas(): void
    {
        $a = $this->orden($this->titulo());
        $this->orden($this->titulo(['valor_tierra' => 500, 'gastos_admon' => 0]));
        $anulada = $this->orden($this->titulo());
        $this->patchJson("/api/v1/ordenes-ingreso/{$anulada}/anular", ['motivo' => 'Error de captura'])->assertOk();
        $this->abonar($a, 'R-1', '2026-02-10', ['valor_tierra' => 400]);

        $s = $this->seccion($this->getJson('/api/v1/reportes/ordenes')->assertOk()->json());

        $this->assertCount(3, $s['filas']);
        $this->assertSame('Total: 2 órdenes vigentes', $s['totales']['numero']);
        $this->assertSame('1700.00', $s['totales']['total']);
        $this->assertSame('400.00', $s['totales']['abonado']);
        $this->assertSame('1300.00', $s['totales']['saldo']);

        $solo = $this->seccion($this->getJson('/api/v1/reportes/ordenes?estado=anulada')->json());
        $this->assertCount(1, $solo['filas']);
        $this->getJson('/api/v1/reportes/ordenes?estado=inventado')->assertStatus(422);
    }

    /* ---------- Abonos ---------- */

    public function test_abonos_marca_los_nulos_y_no_los_suma(): void
    {
        $a = $this->orden($this->titulo());
        $b = $this->orden($this->titulo(['valor_tierra' => 500, 'gastos_admon' => 0]));
        $this->abonar($a, 'R-1', '2026-01-10', ['valor_tierra' => 400]);
        $this->abonar($b, 'R-2', '2026-02-05', ['valor_tierra' => 100, 'otros_ingresos' => 0]);
        $nulo = $this->abonar($a, 'R-3', '2026-02-20', ['gastos_admon' => 50]);
        $this->patchJson("/api/v1/abonos/{$nulo}/anular", ['motivo' => 'Recibo mal emitido'])->assertOk();

        $s = $this->seccion($this->getJson('/api/v1/reportes/abonos')->assertOk()->json());

        $this->assertSame(['R-1', 'R-2', 'R-3'], array_column($s['filas'], 'recibo'));
        $this->assertSame('NULO', $s['filas'][2]['estado']);
        $this->assertNull($s['filas'][2]['total']);
        $this->assertSame('Total: 2 recibos', $s['totales']['recibo']);
        $this->assertSame('500.00', $s['totales']['valor_tierra']);
        $this->assertSame('0.00', $s['totales']['gastos_admon']);
        $this->assertSame('500.00', $s['totales']['total']);

        $feb = $this->seccion($this->getJson('/api/v1/reportes/abonos?desde=2026-02-01&hasta=2026-02-28')->json());
        $this->assertCount(2, $feb['filas']);
    }

    /* ---------- Deuda y mora ---------- */

    public function test_la_deuda_por_municipio_cuadra_con_el_reporte_de_deuda(): void
    {
        $a = $this->orden($this->titulo());
        $this->orden($this->titulo(['valor_tierra' => 500, 'gastos_admon' => 0], 'Tela'));
        $this->abonar($a, 'R-1', '2026-01-10', ['valor_tierra' => 400]);

        $fuente = $this->getJson('/api/v1/deuda/por-municipio')->json('data');
        $s = $this->seccion($this->getJson('/api/v1/reportes/deuda-municipio')->assertOk()->json());

        $this->assertSame($fuente['total_general']['deuda']['total'], $s['totales']['deuda']);
        $this->assertSame('1300.00', $s['totales']['deuda']);
        $this->assertSame('TOTAL', $s['totales']['grupo']);
        $this->assertCount(count($fuente['filas']), $s['filas']);
        $this->assertSame('Municipio', $s['columnas'][0]['etiqueta']);

        $tipo = $this->seccion($this->getJson('/api/v1/reportes/deuda-tipo')->assertOk()->json());
        $this->assertSame('Tipo de título', $tipo['columnas'][0]['etiqueta']);
        $this->assertSame('1300.00', $tipo['totales']['deuda']);
    }

    public function test_la_mora_por_antiguedad_trae_individuales_empresas_y_cartera(): void
    {
        $this->orden($this->titulo());

        $r = $this->getJson('/api/v1/reportes/mora-antiguedad?fecha_corte=2026-06-30')->assertOk()->json();

        $this->assertCount(3, $r['data']['secciones']);
        $this->assertSame('Individuales', $r['data']['secciones'][0]['titulo']);
        $this->assertSame('Empresas campesinas', $r['data']['secciones'][1]['titulo']);
        $this->assertSame('2026-06-30', $r['data']['filtros']['Fecha de corte']);

        $fila = collect($r['data']['secciones'][0]['filas'])->firstWhere('rango', 'De 5 a 10 años');
        $this->assertSame(1, $fila['cantidad']);
        $this->assertSame('1200.00', $fila['monto']);
        $this->assertSame('1200.00', $r['data']['secciones'][0]['totales']['mora']);
        $this->assertSame('TOTAL CARTERA', $r['data']['secciones'][2]['filas'][0]['rango']);
        $this->assertNull($r['data']['secciones'][2]['totales']);

        $this->getJson('/api/v1/reportes/mora-antiguedad?fecha_corte=30-06-2026')->assertStatus(422);
    }

    /* ---------- Rutas y seguridad ---------- */

    public function test_un_reporte_que_no_existe_da_404_y_los_filtros_mal_escritos_dan_422(): void
    {
        $this->getJson('/api/v1/reportes/inventado')->assertStatus(404);
        $this->getJson('/api/v1/reportes/existencias?desde=ayer')->assertStatus(422);
    }

    public function test_los_reportes_exigen_sesion(): void
    {
        $this->autenticado = false;
        app('auth')->forgetGuards();

        foreach (['', '/pdf', '/excel'] as $sufijo) {
            $this->getJson('/api/v1/reportes/existencias'.$sufijo)->assertStatus(401);
        }
    }

    /* ---------- Formato, PDF (vista) y Excel (filas) ---------- */

    public function test_el_formato_de_los_valores_es_el_del_ina(): void
    {
        $this->assertSame('Lps. 1,234.50', ReporteService::formatear('1234.5', 'monto'));
        $this->assertSame('25/11/2026', ReporteService::formatear('2026-11-25', 'fecha'));
        $this->assertSame('1,200', ReporteService::formatear(1200, 'entero'));
        $this->assertSame('12.34 %', ReporteService::formatear(12.34, 'porcentaje'));
        $this->assertSame('12.5', ReporteService::formatear('12.500000', 'decimal'));
        $this->assertSame('', ReporteService::formatear(null, 'monto'));
    }

    public function test_la_vista_del_pdf_muestra_titulo_filtros_filas_y_totales_con_el_encabezado_oficial(): void
    {
        $this->titulo(['expediente' => 'A-1'], 'La Ceiba', null, 'María Núñez');
        $reporte = $this->getJson('/api/v1/reportes/existencias?anio=2020')->json('data');

        $html = view('pdf.reporte', [
            'reporte' => $reporte, 'encabezado' => DocumentosService::encabezado(), 'generado' => '30/11/2026 18:00',
        ])->render();

        $this->assertStringContainsString('Existencias de títulos', $html);
        $this->assertStringContainsString('Año de emisión', $html);
        $this->assertStringContainsString('María Núñez', $html);
        $this->assertStringContainsString('Total: 1 títulos', $html);
        $this->assertStringContainsString('Lps. 1,200.00', $html);
        $this->assertStringContainsString('Instituto Nacional Agrario - INA', $html);
        $this->assertStringContainsString('Generado el 30/11/2026 18:00', $html);
    }

    public function test_el_pdf_y_el_excel_de_todos_los_reportes_se_arman_con_datos_y_sin_datos(): void
    {
        $service = app(ReporteService::class);

        $armar = function () use ($service): void {
            foreach (ReporteService::REPORTES as $reporte) {
                $datos = $this->getJson("/api/v1/reportes/{$reporte}")->assertOk()->json('data');

                $html = view('pdf.reporte', ['reporte' => $datos, 'encabezado' => DocumentosService::encabezado(), 'generado' => 'hoy'])->render();
                $this->assertStringContainsString($datos['titulo'], $html, $reporte);

                $filas = $service->aFilas($datos);
                $this->assertSame([config('institucion.nombre')], $filas[0], $reporte);
            }
        };

        // Sin datos: los totales y las filas vacías no deben romper nada.
        $armar();

        // Con datos: una orden, un abono y un recibo anulado.
        $orden = $this->orden($this->titulo());
        $this->abonar($orden, 'R-1', '2026-02-10', ['valor_tierra' => 400]);
        $nulo = $this->abonar($orden, 'R-2', '2026-03-10', ['gastos_admon' => 50]);
        $this->patchJson("/api/v1/abonos/{$nulo}/anular", ['motivo' => 'Recibo mal emitido'])->assertOk();
        $armar();
    }

    public function test_un_texto_en_una_columna_de_fecha_no_se_intenta_convertir(): void
    {
        $this->assertSame('Total: 0 recibos', ReporteService::formatear('Total: 0 recibos', 'fecha'));
        $this->assertSame('10/02/2026', ReporteService::formatear('2026-02-10', 'fecha'));
    }

    public function test_la_vista_del_pdf_avisa_cuando_no_hay_datos(): void
    {
        $reporte = $this->getJson('/api/v1/reportes/existencias')->json('data');

        $html = view('pdf.reporte', ['reporte' => $reporte, 'encabezado' => DocumentosService::encabezado(), 'generado' => 'hoy'])->render();

        $this->assertStringContainsString('No hay datos con estos filtros.', $html);
    }

    public function test_las_filas_de_excel_llevan_titulo_encabezados_numeros_y_totales(): void
    {
        $this->titulo(['expediente' => 'A-1', 'valor_tierra' => 1000, 'gastos_admon' => 200]);
        $reporte = $this->getJson('/api/v1/reportes/existencias?anio=2020')->json('data');

        $filas = app(ReporteService::class)->aFilas($reporte);

        $this->assertSame(['Instituto Nacional Agrario - INA'], $filas[0]);
        $this->assertSame(['Existencias de títulos'], $filas[1]);
        $this->assertSame(['Año de emisión: 2020'], $filas[2]);
        $this->assertSame([], $filas[3]);
        $this->assertSame('Expediente', $filas[4][0]);
        $this->assertSame('A-1', $filas[5][0]);
        $this->assertSame(1000.0, $filas[5][6]);
        $this->assertSame(1200.0, $filas[5][8]);
        $this->assertSame('Total: 1 títulos', $filas[6][0]);
        $this->assertSame(1200.0, $filas[6][8]);
    }

    public function test_las_filas_de_excel_de_la_mora_traen_las_tres_secciones(): void
    {
        $this->orden($this->titulo());
        $reporte = $this->getJson('/api/v1/reportes/mora-antiguedad?fecha_corte=2026-06-30')->json('data');

        $filas = app(ReporteService::class)->aFilas($reporte);
        $celdas = array_merge(...array_filter($filas));

        $this->assertContains('Individuales', $celdas);
        $this->assertContains('Empresas campesinas', $celdas);
        $this->assertContains('Total de la cartera', $celdas);
        $this->assertContains('TOTAL CARTERA', $celdas);
    }

    /* ---------- Descargas reales (necesitan dompdf y laravel-excel) ---------- */

    public function test_cada_reporte_se_descarga_en_pdf(): void
    {
        if (! class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $this->markTestSkipped('Falta instalar barryvdh/laravel-dompdf.');
        }

        $this->orden($this->titulo());

        foreach (ReporteService::REPORTES as $reporte) {
            $r = $this->get("/api/v1/reportes/{$reporte}/pdf")->assertOk();

            $this->assertSame('application/pdf', $r->headers->get('content-type'), $reporte);
            $this->assertStringStartsWith('%PDF', $r->getContent(), $reporte);
        }
    }

    public function test_cada_reporte_se_descarga_en_excel(): void
    {
        if (! class_exists(Excel::class)) {
            $this->markTestSkipped('Falta instalar maatwebsite/excel.');
        }

        $this->orden($this->titulo());

        foreach (ReporteService::REPORTES as $reporte) {
            $r = $this->get("/api/v1/reportes/{$reporte}/excel")->assertOk();

            // Un .xlsx es un zip: empieza con "PK".
            $this->assertStringStartsWith('PK', $r->streamedContent() ?: $r->getContent(), $reporte);
        }

        $this->assertSame('Existencias de títulos', (new ReporteExport([], 'Existencias de títulos'))->title());
    }
}