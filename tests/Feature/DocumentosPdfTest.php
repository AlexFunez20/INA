<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\OrdenIngreso;
use App\Models\Titulo;
use App\Services\DocumentosService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentosPdfTest extends TestCase
{
    use RefreshDatabase;

    private function orden(array $extra = [], array $titulo = []): OrdenIngreso
    {
        $this->seed(\Database\Seeders\CuentasBancariasSeeder::class);

        $ben = Beneficiario::create(['nombre' => 'María Núñez', 'identidad' => '0101-1990-00001', 'telefono' => '9999-0000', 'direccion' => 'Barrio El Centro, La Ceiba']);
        $t = Titulo::create($titulo + [
                'expediente' => 'EXP-100',
                'beneficiario_id' => $ben->id,
                'municipio_id' => Municipio::firstOrCreate(['nombre' => 'La Ceiba'])->id,
                'aldea' => 'El Pital',
                'area_has' => 12.5,
                'fecha_incoado' => '2020-01-10',
                'fecha_emision' => '2020-03-15',
                'valor_tierra' => 12000,
                'gastos_admon' => 345.67,
            ]);

        $id = $this->postJson('/api/v1/ordenes-ingreso', $extra + [
                'numero' => 'OI-1', 'fecha' => '2026-01-05', 'titulo_id' => $t->id, 'forma_pago' => 'contado',
            ])->assertCreated()->json('data.id');

        return OrdenIngreso::findOrFail($id);
    }

    private function abonar(OrdenIngreso $orden, string $recibo, string $fecha, array $montos): int
    {
        return $this->postJson("/api/v1/ordenes-ingreso/{$orden->id}/abonos", [
                'numero_recibo' => $recibo, 'fecha' => $fecha,
            ] + $montos)->assertCreated()->json('data.abono.id');
    }

    private function exigirPdf(): void
    {
        if (! class_exists(Pdf::class)) {
            $this->markTestSkipped('Falta instalar barryvdh/laravel-dompdf (composer require barryvdh/laravel-dompdf).');
        }
    }

    /* ---------- Formato de montos y fechas ---------- */

    public function test_los_montos_y_las_fechas_se_muestran_con_el_formato_del_ina(): void
    {
        $this->assertSame('Lps. 12,345.67', DocumentosService::lps('12345.67'));
        $this->assertSame('Lps. 0.00', DocumentosService::lps(null));
        $this->assertSame('25/11/2026', DocumentosService::fecha('2026-11-25'));
        $this->assertSame('', DocumentosService::fecha(null));
    }

    /* ---------- Encabezado institucional (req. 27) ---------- */

    public function test_el_encabezado_lleva_nombre_y_lema_aunque_falten_las_imagenes(): void
    {
        config(['institucion.escudo' => 'img/no-existe.png', 'institucion.logo' => 'img/no-existe.png']);

        $html = view('pdf._encabezado', ['encabezado' => DocumentosService::encabezado()])->render();

        $this->assertStringContainsString('Gobierno de la República de Honduras', $html);
        $this->assertStringContainsString('Instituto Nacional Agrario - INA', $html);
        $this->assertStringContainsString('Tierra y Trabajo por la Soberanía Alimentaria', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_el_encabezado_incrusta_las_imagenes_cuando_existen(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        file_put_contents(public_path('img/prueba-escudo.png'), $png);

        try {
            config(['institucion.escudo' => 'img/prueba-escudo.png', 'institucion.logo' => 'img/prueba-escudo.png']);

            $html = view('pdf._encabezado', ['encabezado' => DocumentosService::encabezado()])->render();

            $this->assertSame(2, substr_count($html, 'src="data:image/png;base64,'));
        } finally {
            @unlink(public_path('img/prueba-escudo.png'));
        }
    }

    /* ---------- Tarjeta de control de pago ---------- */

    public function test_la_tarjeta_trae_los_datos_del_deudor_y_la_tabla_de_pagos(): void
    {
        $orden = $this->orden(['forma_pago' => 'credito', 'num_cuotas' => 4, 'tipo_cuota' => 'anual']);
        $this->abonar($orden, 'R-1', '2026-02-10', ['valor_tierra' => 3000]);
        $nulo = $this->abonar($orden, 'R-2', '2026-03-10', ['gastos_admon' => 100]);
        $this->patchJson("/api/v1/abonos/{$nulo}/anular", ['motivo' => 'Recibo mal emitido'])->assertOk();

        $datos = app(DocumentosService::class)->datosTarjeta($orden->fresh());

        $this->assertSame('María Núñez', $datos['nombre']);
        $this->assertSame('Barrio El Centro, La Ceiba', $datos['direccion']);
        $this->assertSame('Litoral Atlántico', $datos['oficina_regional']);
        $this->assertSame('EXP-100', $datos['expediente']);
        $this->assertSame('12.5', $datos['hectareas']);
        $this->assertSame('El Pital, La Ceiba', $datos['ubicacion']);
        $this->assertSame('Crédito, 4 cuotas anuales', $datos['forma_pago']);
        $this->assertSame('2026-02-10', $datos['primer_pago']);
        $this->assertSame('12345.67', $datos['total']);
        $this->assertCount(2, $datos['pagos']);
        $this->assertSame('9345.67', $datos['pagos'][0]['saldo']);
        $this->assertTrue($datos['pagos'][1]['anulado']);

        $html = view('pdf.tarjeta', $datos + ['formato' => 'vertical'])->render();

        $this->assertStringContainsString('Tarjeta de control de pago', $html);
        $this->assertStringContainsString('María Núñez', $html);
        $this->assertStringContainsString('Lps. 12,345.67', $html);
        $this->assertStringContainsString('10/02/2026', $html);
        $this->assertStringContainsString('Lps. 9,345.67', $html);
        $this->assertStringContainsString('ANULADO', $html);
        $this->assertStringContainsString('Instituto Nacional Agrario - INA', $html);
    }

    public function test_la_tarjeta_sin_pagos_avisa_que_no_hay_pagos_y_el_pago_de_contado_se_nombra_contado(): void
    {
        $datos = app(DocumentosService::class)->datosTarjeta($this->orden());

        $this->assertSame('Contado', $datos['forma_pago']);
        $this->assertNull($datos['primer_pago']);

        $this->assertStringContainsString(
            'Todavía no hay pagos registrados.',
            view('pdf.tarjeta', $datos + ['formato' => 'horizontal'])->render()
        );
    }

    /* ---------- Boleta BANADESA ---------- */

    public function test_la_boleta_muestra_las_cuentas_el_total_y_los_espacios_de_firma(): void
    {
        $orden = $this->orden();
        $datos = $this->getJson("/api/v1/ordenes-ingreso/{$orden->id}/boleta")->assertOk()->json('data');

        $html = view('pdf.boleta', ['boleta' => $datos, 'encabezado' => DocumentosService::encabezado()])->render();

        $this->assertStringContainsString('Boleta de pago BANADESA', $html);
        $this->assertStringContainsString('María Núñez', $html);
        $this->assertStringContainsString('02-001-000031-4', $html);
        $this->assertStringContainsString('Lps. 12,345.67', $html);
        $this->assertStringContainsString('Preparado', $html);
        $this->assertStringContainsString('Aprobado', $html);
        $this->assertStringContainsString('Tierra y Trabajo por la Soberanía Alimentaria', $html);
    }

    /* ---------- Descarga del PDF (necesita barryvdh/laravel-dompdf) ---------- */

    public function test_la_tarjeta_se_descarga_en_pdf_vertical_y_horizontal(): void
    {
        $this->exigirPdf();
        $orden = $this->orden();
        $this->abonar($orden, 'R-1', '2026-02-10', ['valor_tierra' => 3000]);

        foreach (['', '?formato=vertical', '?formato=horizontal'] as $consulta) {
            $r = $this->get("/api/v1/ordenes-ingreso/{$orden->id}/tarjeta-pdf{$consulta}")->assertOk();

            $this->assertSame('application/pdf', $r->headers->get('content-type'));
            $this->assertStringStartsWith('%PDF', $r->getContent());
        }

        $this->getJson("/api/v1/ordenes-ingreso/{$orden->id}/tarjeta-pdf?formato=diagonal")
            ->assertStatus(422)->assertJsonValidationErrors('formato');
    }

    public function test_la_tarjeta_no_se_genera_para_una_orden_anulada(): void
    {
        $this->exigirPdf();
        $orden = $this->orden();
        $this->patchJson("/api/v1/ordenes-ingreso/{$orden->id}/anular", ['motivo' => 'Error de captura'])->assertOk();

        $this->getJson("/api/v1/ordenes-ingreso/{$orden->id}/tarjeta-pdf")->assertStatus(422);
    }

    public function test_la_boleta_se_descarga_en_pdf_y_respeta_las_reglas_de_la_boleta(): void
    {
        $this->exigirPdf();
        $orden = $this->orden();

        $r = $this->get("/api/v1/ordenes-ingreso/{$orden->id}/boleta-pdf")->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $r->getContent());

        // Cobrar de más es el mismo error 422 que da la boleta en JSON.
        $this->getJson("/api/v1/ordenes-ingreso/{$orden->id}/boleta-pdf?valor_tierra=999999")
            ->assertStatus(422)->assertJsonValidationErrors('valor_tierra');
    }

    public function test_los_pdf_exigen_sesion(): void
    {
        $this->autenticado = false;
        app('auth')->forgetGuards();

        $this->getJson('/api/v1/ordenes-ingreso/1/tarjeta-pdf')->assertStatus(401);
        $this->getJson('/api/v1/ordenes-ingreso/1/boleta-pdf')->assertStatus(401);
    }
}