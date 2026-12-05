<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\TipoTitulo;
use App\Models\Titulo;
use Database\Seeders\CuentasBancariasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportesTest extends TestCase
{
    use RefreshDatabase;

    private function titulo(array $extra = [], string $municipio = 'La Ceiba', ?string $tipo = null, ?Beneficiario $ben = null): Titulo
    {
        $ben ??= Beneficiario::create(['nombre' => 'Juan Pérez', 'identidad' => '0101-1990-00001', 'telefono' => '9999-0000']);
        $mun = Municipio::firstOrCreate(['nombre' => $municipio]);
        $tipoId = $tipo ? TipoTitulo::firstOrCreate(['nombre' => $tipo])->id : null;

        return Titulo::create($extra + [
                'expediente' => 'EXP-'.uniqid(),
                'beneficiario_id' => $ben->id,
                'municipio_id' => $mun->id,
                'tipo_titulo_id' => $tipoId,
                'aldea' => 'El Pital',
                'area_has' => 12.5,
                'fecha_incoado' => '2020-01-10',
                'fecha_emision' => '2020-03-15',
                'valor_tierra' => 1000,
                'gastos_admon' => 200,
            ]);
    }

    private function orden(Titulo $titulo): int
    {
        return $this->postJson('/api/v1/ordenes-ingreso', [
            'numero' => 'OI-'.uniqid(),
            'fecha' => '2026-01-05',
            'titulo_id' => $titulo->id,
            'forma_pago' => 'contado',
        ])->assertCreated()->json('data.id');
    }

    private function abonar(int $orden, string $recibo, string $fecha, array $montos): int
    {
        return $this->postJson("/api/v1/ordenes-ingreso/{$orden}/abonos", [
                'numero_recibo' => $recibo,
                'fecha' => $fecha,
            ] + $montos)->assertCreated()->json('data.abono.id');
    }

    /* ---------- Libro diario ---------- */

    public function test_libro_diario_lista_recibos_suma_los_vigentes_y_marca_los_nulos(): void
    {
        $a = $this->orden($this->titulo());
        $b = $this->orden($this->titulo(['valor_tierra' => 500, 'gastos_admon' => 0]));

        $this->abonar($a, 'R-1', '2026-01-10', ['valor_tierra' => 400]);
        $this->abonar($b, 'R-2', '2026-02-05', ['valor_tierra' => 100]);
        $nulo = $this->abonar($a, 'R-3', '2026-02-20', ['gastos_admon' => 50]);
        $this->patchJson("/api/v1/abonos/{$nulo}/anular", ['motivo' => 'Recibo mal emitido'])->assertOk();

        $this->getJson('/api/v1/libro-diario')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('totales.recibos', 2)
            ->assertJsonPath('totales.anulados', 1)
            ->assertJsonPath('totales.valor_tierra', '500.00')
            ->assertJsonPath('totales.gastos_admon', '0.00')
            ->assertJsonPath('totales.total', '500.00')
            ->assertJsonPath('data.0.numero_recibo', 'R-1')
            ->assertJsonPath('data.0.beneficiario', 'Juan Pérez')
            ->assertJsonPath('data.0.identidad', '0101-1990-00001')
            ->assertJsonPath('data.0.area_has', '12.500000')
            ->assertJsonPath('data.0.telefono', '9999-0000')
            ->assertJsonPath('data.0.nulo', false)
            ->assertJsonPath('data.2.numero_recibo', 'R-3')
            ->assertJsonPath('data.2.nulo', true);
    }

    public function test_libro_diario_filtra_por_fechas_anio_y_busqueda(): void
    {
        $a = $this->orden($this->titulo());
        $this->abonar($a, 'R-1', '2026-01-10', ['valor_tierra' => 400]);
        $this->abonar($a, 'R-2', '2026-02-05', ['valor_tierra' => 100]);

        $this->getJson('/api/v1/libro-diario?desde=2026-02-01')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('totales.total', '100.00');

        $this->getJson('/api/v1/libro-diario?anio=2025')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/libro-diario?anio=2026')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/libro-diario?buscar=R-1')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/libro-diario?buscar=Pérez')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/libro-diario?desde=hoy')->assertStatus(422);
    }

    public function test_el_libro_diario_muestra_el_rtn_cuando_existe_y_permite_buscarlo(): void
    {
        $municipio = Municipio::firstOrCreate(['nombre' => 'La Ceiba']);
        $conRtn = Beneficiario::create(['nombre' => 'Con RTN', 'identidad' => '0101-1990-00001', 'rtn' => '0801-1990-123456']);
        $sinRtn = Beneficiario::create(['nombre' => 'Sin RTN', 'identidad' => '0101-1990-00002']);

        foreach ([[$conRtn, 'R-1'], [$sinRtn, 'R-2']] as [$ben, $recibo]) {
            $titulo = Titulo::create([
                'expediente' => 'EXP-'.$recibo,
                'beneficiario_id' => $ben->id,
                'municipio_id' => $municipio->id,
                'valor_tierra' => 1000,
                'gastos_admon' => 0,
            ]);

            $orden = $this->orden($titulo);
            $this->abonar($orden, $recibo, '2026-01-10', ['valor_tierra' => 100]);
        }

        $this->getJson('/api/v1/libro-diario')
            ->assertOk()
            ->assertJsonPath('data.0.rtn', '0801-1990-123456')
            ->assertJsonPath('data.0.identidad', '0101-1990-00001')
            ->assertJsonPath('data.1.rtn', null);

        $this->getJson('/api/v1/libro-diario?buscar=123456')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.numero_recibo', 'R-1');
    }

    /* ---------- Estado de cuenta ---------- */

    public function test_estado_de_cuenta_muestra_ordenes_abonos_titulos_sin_orden_y_deuda(): void
    {
        $ben = Beneficiario::create(['nombre' => 'Empresa Campesina Unidos', 'tipo' => 'empresa_campesina']);
        $t1 = $this->titulo(['expediente' => 'E1'], 'La Ceiba', null, $ben);
        $t2 = $this->titulo(['expediente' => 'E2', 'valor_tierra' => 500, 'gastos_admon' => 0], 'La Ceiba', null, $ben);
        $this->titulo(['expediente' => 'E3'], 'La Ceiba', null, $ben); // sin orden

        $o1 = $this->orden($t1);
        $o2 = $this->orden($t2);
        $this->abonar($o1, 'R-1', '2026-01-10', ['valor_tierra' => 300]);
        $this->patchJson("/api/v1/ordenes-ingreso/{$o2}/anular", ['motivo' => 'Duplicada'])->assertOk();

        $this->getJson("/api/v1/beneficiarios/{$ben->id}/estado-cuenta")
            ->assertOk()
            ->assertJsonPath('data.beneficiario.nombre', 'Empresa Campesina Unidos')
            ->assertJsonPath('data.resumen.ordenes_vigentes', 1)
            ->assertJsonPath('data.resumen.facturado', '1200.00')
            ->assertJsonPath('data.resumen.abonado', '300.00')
            ->assertJsonPath('data.resumen.deuda', '900.00')
            ->assertJsonCount(2, 'data.ordenes')
            ->assertJsonPath('data.ordenes.0.titulo.expediente', 'E1')
            ->assertJsonPath('data.ordenes.0.abonos.0.saldo_despues', '900.00')
            ->assertJsonPath('data.ordenes.1.estado', 'anulada')
            ->assertJsonCount(2, 'data.titulos_sin_orden');

        $this->getJson('/api/v1/beneficiarios/9999/estado-cuenta')->assertNotFound();
    }

    /* ---------- Deuda por municipio y por tipo ---------- */

    private function escenarioDeuda(): void
    {
        Municipio::create(['nombre' => 'Arizona']); // sin órdenes: debe salir en ceros

        $o1 = $this->orden($this->titulo([], 'La Ceiba', 'Gratuito'));                                          // 1200
        $this->orden($this->titulo(['valor_tierra' => 500, 'gastos_admon' => 0], 'Tela', 'Gratuito'));          // 500
        $this->orden($this->titulo(['valor_tierra' => 100, 'gastos_admon' => 0], 'Tela'));                      // 100, sin tipo

        $this->abonar($o1, 'R-1', '2026-01-10', ['valor_tierra' => 400]);
    }

    public function test_deuda_por_municipio_incluye_todos_y_un_total_general(): void
    {
        $this->escenarioDeuda();

        $this->getJson('/api/v1/deuda/por-municipio')
            ->assertOk()
            ->assertJsonPath('data.filas.0.nombre', 'Arizona')
            ->assertJsonPath('data.filas.0.ordenes', 0)
            ->assertJsonPath('data.filas.0.deuda.total', '0.00')
            ->assertJsonPath('data.filas.1.nombre', 'La Ceiba')
            ->assertJsonPath('data.filas.1.ordenes', 1)
            ->assertJsonPath('data.filas.1.facturado.total', '1200.00')
            ->assertJsonPath('data.filas.1.abonado.total', '400.00')
            ->assertJsonPath('data.filas.1.deuda.valor_tierra', '600.00')
            ->assertJsonPath('data.filas.1.deuda.total', '800.00')
            ->assertJsonPath('data.filas.2.nombre', 'Tela')
            ->assertJsonPath('data.filas.2.ordenes', 2)
            ->assertJsonPath('data.filas.2.deuda.total', '600.00')
            ->assertJsonPath('data.total_general.ordenes', 3)
            ->assertJsonPath('data.total_general.facturado.total', '1800.00')
            ->assertJsonPath('data.total_general.abonado.total', '400.00')
            ->assertJsonPath('data.total_general.deuda.total', '1400.00');
    }

    public function test_deuda_por_tipo_separa_los_titulos_sin_tipo(): void
    {
        $this->escenarioDeuda();

        $this->getJson('/api/v1/deuda/por-tipo')
            ->assertOk()
            ->assertJsonPath('data.filas.0.nombre', 'Gratuito')
            ->assertJsonPath('data.filas.0.ordenes', 2)
            ->assertJsonPath('data.filas.0.facturado.total', '1700.00')
            ->assertJsonPath('data.filas.0.deuda.total', '1300.00')
            ->assertJsonPath('data.filas.1.nombre', 'Sin tipo')
            ->assertJsonPath('data.filas.1.ordenes', 1)
            ->assertJsonPath('data.filas.1.deuda.total', '100.00')
            ->assertJsonPath('data.total_general.deuda.total', '1400.00');
    }

    /* ---------- Boleta BANADESA ---------- */

    public function test_boleta_trae_los_datos_del_titulo_y_cobra_el_saldo_por_defecto(): void
    {
        $this->seed(CuentasBancariasSeeder::class);
        $orden = $this->orden($this->titulo(['expediente' => 'EXP-77']));

        $this->getJson("/api/v1/ordenes-ingreso/{$orden}/boleta")
            ->assertOk()
            ->assertJsonPath('data.fecha', now('America/Tegucigalpa')->format('Y-m-d'))
            ->assertJsonPath('data.nombre', 'Juan Pérez')
            ->assertJsonPath('data.concepto_pago', 'Pago de título de propiedad, expediente EXP-77')
            ->assertJsonPath('data.ubicacion', 'El Pital, La Ceiba')
            ->assertJsonPath('data.extension', '12.5 Has')
            ->assertJsonPath('data.incoado', '2020-01-10')
            ->assertJsonPath('data.emitido', '2020-03-15')
            ->assertJsonPath('data.dni', '0101-1990-00001')
            ->assertJsonPath('data.cel', '9999-0000')
            ->assertJsonPath('data.exp_no', 'EXP-77')
            ->assertJsonPath('data.lineas.0.cuenta', '02-001-000031-4')
            ->assertJsonPath('data.lineas.0.descripcion', 'Fondo de Tierras')
            ->assertJsonPath('data.lineas.0.valor', '1000.00')
            ->assertJsonPath('data.lineas.1.cuenta', '02-001-000085-4')
            ->assertJsonPath('data.lineas.1.valor', '200.00')
            ->assertJsonPath('data.lineas.2.cuenta', '02-001-000013-4')
            ->assertJsonPath('data.lineas.2.valor', '0.00')
            ->assertJsonPath('data.total_a_pagar', '1200.00');
    }

    public function test_boleta_acepta_un_monto_parcial_y_no_deja_pasar_del_saldo(): void
    {
        $this->seed(CuentasBancariasSeeder::class);
        $orden = $this->orden($this->titulo());

        $this->getJson("/api/v1/ordenes-ingreso/{$orden}/boleta?concepto=Primera cuota&valor_tierra=300")
            ->assertOk()
            ->assertJsonPath('data.concepto_pago', 'Primera cuota')
            ->assertJsonPath('data.lineas.0.valor', '300.00')
            ->assertJsonPath('data.lineas.1.valor', '0.00')
            ->assertJsonPath('data.total_a_pagar', '300.00');

        $this->getJson("/api/v1/ordenes-ingreso/{$orden}/boleta?valor_tierra=1000.01")
            ->assertStatus(422)->assertJsonValidationErrors(['valor_tierra']);

        $this->abonar($orden, 'R-1', '2026-01-10', ['valor_tierra' => 400]);

        $this->getJson("/api/v1/ordenes-ingreso/{$orden}/boleta")
            ->assertOk()
            ->assertJsonPath('data.lineas.0.valor', '600.00')
            ->assertJsonPath('data.total_a_pagar', '800.00');
    }

    public function test_descarga_boleta_pdf_con_monto_parcial_y_exige_sesion(): void
    {
        $titulo = $this->titulo();
        $orden = $this->orden($titulo);
        $url = "/api/v1/ordenes-ingreso/{$orden}/boleta-pdf";

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(\App\Models\User::factory()->create(), 'web');

        $pdf = $this->get($url.'?valor_tierra=100')->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->getJson($url.'?valor_tierra=999999')->assertUnprocessable();
    }

    public function test_boleta_no_se_genera_para_ordenes_pagadas_ni_anuladas(): void
    {
        $this->seed(CuentasBancariasSeeder::class);
        $pagada = $this->orden($this->titulo());
        $this->abonar($pagada, 'R-1', '2026-01-10', ['valor_tierra' => 1000, 'gastos_admon' => 200]);

        $this->getJson("/api/v1/ordenes-ingreso/{$pagada}/boleta")
            ->assertStatus(422)
            ->assertJsonPath('message', 'La orden ya está pagada: no hay nada por cobrar.');

        $anulada = $this->orden($this->titulo());
        $this->patchJson("/api/v1/ordenes-ingreso/{$anulada}/anular", ['motivo' => 'Error'])->assertOk();

        $this->getJson("/api/v1/ordenes-ingreso/{$anulada}/boleta")
            ->assertStatus(422)
            ->assertJsonPath('message', 'La orden está anulada y no genera boleta.');
    }
}
