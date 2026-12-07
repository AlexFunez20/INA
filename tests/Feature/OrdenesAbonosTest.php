<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\Titulo;
use Database\Seeders\CuentasBancariasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrdenesAbonosTest extends TestCase
{
    use RefreshDatabase;

    private function titulo(array $extra = []): Titulo
    {
        $beneficiario = Beneficiario::create(['nombre' => 'Juan Pérez', 'identidad' => '0101-1990-00001']);
        $municipio = Municipio::firstOrCreate(['nombre' => 'La Ceiba']);

        return Titulo::create($extra + [
                'expediente' => 'EXP-'.uniqid(),
                'beneficiario_id' => $beneficiario->id,
                'municipio_id' => $municipio->id,
                'valor_tierra' => 1000,
                'gastos_admon' => 200,
            ]);
    }

    private function crearOrden(Titulo $titulo, array $extra = []): array
    {
        $r = $this->postJson('/api/v1/ordenes-ingreso', $extra + [
                'numero' => 'OI-'.uniqid(),
                'fecha' => '2026-11-29',
                'titulo_id' => $titulo->id,
                'forma_pago' => 'contado',
            ]);

        return [$r, $r->json('data.id')];
    }

    public function test_la_orden_toma_los_montos_del_titulo_y_calcula_el_total(): void
    {
        [$r] = $this->crearOrden($this->titulo(), ['otros_ingresos' => 50]);

        $r->assertCreated()
            ->assertJsonPath('data.valor_tierra', '1000.00')
            ->assertJsonPath('data.total', '1250.00')
            ->assertJsonPath('data.saldo', '1250.00')
            ->assertJsonPath('data.estado', 'pendiente');
    }

    public function test_a_credito_exige_cuotas_y_calcula_el_valor_de_la_cuota(): void
    {
        $titulo = $this->titulo();

        [$r] = $this->crearOrden($titulo, ['forma_pago' => 'credito']);
        $r->assertStatus(422)->assertJsonValidationErrors(['num_cuotas', 'tipo_cuota']);

        [$r] = $this->crearOrden($titulo, ['forma_pago' => 'credito', 'num_cuotas' => 4, 'tipo_cuota' => 'anual']);
        $r->assertCreated()->assertJsonPath('data.valor_cuota', '300.00');
    }

    public function test_un_titulo_solo_puede_tener_una_orden_vigente(): void
    {
        $titulo = $this->titulo();
        [, $id] = $this->crearOrden($titulo);

        [$r] = $this->crearOrden($titulo);
        $r->assertStatus(422)->assertJsonValidationErrors(['titulo_id']);

        $this->patchJson("/api/v1/ordenes-ingreso/{$id}/anular", ['motivo' => 'Error de digitación'])->assertOk();

        [$r] = $this->crearOrden($titulo);
        $r->assertCreated();
    }

    public function test_los_abonos_restan_y_cambian_el_estado(): void
    {
        [, $id] = $this->crearOrden($this->titulo());

        $r = $this->postJson("/api/v1/ordenes-ingreso/{$id}/abonos", [
            'numero_recibo' => 'R-1', 'fecha' => '2026-11-29', 'valor_tierra' => 400,
        ]);
        $r->assertCreated()
            ->assertJsonPath('data.orden.estado', 'con_abonos')
            ->assertJsonPath('data.orden.saldo', '800.00');

        $r = $this->postJson("/api/v1/ordenes-ingreso/{$id}/abonos", [
            'numero_recibo' => 'R-2', 'fecha' => '2026-11-30', 'valor_tierra' => 600, 'gastos_admon' => 200,
        ]);
        $r->assertCreated()
            ->assertJsonPath('data.orden.estado', 'pagada')
            ->assertJsonPath('data.orden.saldo', '0.00')
            ->assertJsonPath('data.abono.monto', '800.00');

        $this->getJson("/api/v1/ordenes-ingreso/{$id}/abonos")
            ->assertOk()
            ->assertJsonPath('data.abonos.0.saldo_despues', '800.00')
            ->assertJsonPath('data.abonos.1.saldo_despues', '0.00');
    }

    public function test_libro_diario_conserva_un_recibo_historico_distinto_con_el_mismo_numero(): void
    {
        [, $orden] = $this->crearOrden($this->titulo());
        $this->postJson("/api/v1/ordenes-ingreso/{$orden}/abonos", [
            'numero_recibo' => 'R-1', 'fecha' => '2026-11-29', 'valor_tierra' => 400,
        ])->assertCreated();
        $titulo = \App\Models\OrdenIngreso::findOrFail($orden)->titulo;
        $nombre = $titulo->beneficiario->nombre;
        $importador = app(\App\Services\ImportacionInventarioService::class);
        $datos = $importador->analizar([], complementos: ['libro_diario' => [
            ...array_fill(0, 4, []),
            [1, '2026-11-29', 'R-1', $nombre, null, null, 400, 0, 0, 400],
            [2, '2025-11-29', 'R-1', $nombre, null, null, 150, 0, 0, 150],
        ]]);
        $importador->importar($datos['filas']);

        $this->getJson('/api/v1/libro-diario?buscar=R-1')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.estado_cobro', 'historico')->assertJsonPath('totales.total', '550.00');
    }

    public function test_no_deja_abonar_mas_de_lo_que_falta_ni_sobre_orden_pagada(): void
    {
        [, $id] = $this->crearOrden($this->titulo());

        $this->postJson("/api/v1/ordenes-ingreso/{$id}/abonos", [
            'numero_recibo' => 'R-1', 'fecha' => '2026-11-29', 'valor_tierra' => 1000.01,
        ])->assertStatus(422)->assertJsonValidationErrors(['valor_tierra']);

        $this->postJson("/api/v1/ordenes-ingreso/{$id}/abonos", [
            'numero_recibo' => 'R-1', 'fecha' => '2026-11-29',
        ])->assertStatus(422);

        $this->postJson("/api/v1/ordenes-ingreso/{$id}/abonos", [
            'numero_recibo' => 'R-1', 'fecha' => '2026-11-29', 'valor_tierra' => 1000, 'gastos_admon' => 200,
        ])->assertCreated();

        $this->postJson("/api/v1/ordenes-ingreso/{$id}/abonos", [
            'numero_recibo' => 'R-2', 'fecha' => '2026-11-29', 'valor_tierra' => 1,
        ])->assertStatus(422)->assertJsonPath('message', 'La orden ya está pagada y no admite más abonos.');
    }

    public function test_anular_un_abono_recalcula_el_saldo_y_conserva_el_numero_de_recibo(): void
    {
        [, $id] = $this->crearOrden($this->titulo());

        $abono = $this->postJson("/api/v1/ordenes-ingreso/{$id}/abonos", [
            'numero_recibo' => 'R-1', 'fecha' => '2026-11-29', 'valor_tierra' => 1000, 'gastos_admon' => 200,
        ])->json('data.abono.id');

        $this->patchJson("/api/v1/abonos/{$abono}/anular", [])->assertStatus(422)->assertJsonValidationErrors(['motivo']);

        $this->patchJson("/api/v1/abonos/{$abono}/anular", ['motivo' => 'Recibo mal emitido'])
            ->assertOk()
            ->assertJsonPath('data.orden.estado', 'pendiente')
            ->assertJsonPath('data.orden.saldo', '1200.00')
            ->assertJsonPath('data.abono.estado', 'anulado');

        $this->postJson("/api/v1/ordenes-ingreso/{$id}/abonos", [
            'numero_recibo' => 'R-1', 'fecha' => '2026-11-29', 'valor_tierra' => 10,
        ])->assertStatus(422)->assertJsonValidationErrors(['numero_recibo']);
    }

    public function test_no_se_anula_una_orden_con_abonos_vigentes(): void
    {
        [, $id] = $this->crearOrden($this->titulo());

        $this->postJson("/api/v1/ordenes-ingreso/{$id}/abonos", [
            'numero_recibo' => 'R-1', 'fecha' => '2026-11-29', 'valor_tierra' => 100,
        ])->assertCreated();

        $this->patchJson("/api/v1/ordenes-ingreso/{$id}/anular", ['motivo' => 'x'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'La orden tiene abonos vigentes. Anule primero los abonos.');
    }

    public function test_deuda_total_suma_lo_que_falta_de_las_ordenes_vigentes(): void
    {
        [, $a] = $this->crearOrden($this->titulo());                                  // 1200
        [, $b] = $this->crearOrden($this->titulo(['valor_tierra' => 500, 'gastos_admon' => 0])); // 500
        [, $c] = $this->crearOrden($this->titulo());                                  // anulada
        $this->patchJson("/api/v1/ordenes-ingreso/{$c}/anular", ['motivo' => 'Duplicada'])->assertOk();

        $this->postJson("/api/v1/ordenes-ingreso/{$a}/abonos", [
            'numero_recibo' => 'R-1', 'fecha' => '2026-11-29', 'valor_tierra' => 200,
        ])->assertCreated();

        $this->getJson('/api/v1/deuda/total')
            ->assertOk()
            ->assertJsonPath('data.ordenes_vigentes', 2)
            ->assertJsonPath('data.facturado.total', '1700.00')
            ->assertJsonPath('data.abonado.total', '200.00')
            ->assertJsonPath('data.deuda.valor_tierra', '1300.00')
            ->assertJsonPath('data.deuda.total', '1500.00');
    }

    public function test_listado_y_detalle_muestran_saldo_y_filtran(): void
    {
        [, $a] = $this->crearOrden($this->titulo());
        [, $b] = $this->crearOrden($this->titulo());

        $this->postJson("/api/v1/ordenes-ingreso/{$a}/abonos", [
            'numero_recibo' => 'R-1', 'fecha' => '2026-11-29', 'valor_tierra' => 300,
        ])->assertCreated();

        $lista = $this->getJson('/api/v1/ordenes-ingreso')->assertOk()->assertJsonPath('meta.total', 2);
        $fila = collect($lista->json('data'))->firstWhere('id', $a);
        $this->assertSame('300.00', $fila['total_abonado']);
        $this->assertSame('900.00', $fila['saldo']);

        $this->getJson('/api/v1/ordenes-ingreso?estado=con_abonos')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/ordenes-ingreso?buscar=Juan')->assertJsonPath('meta.total', 2);

        $this->getJson("/api/v1/ordenes-ingreso/{$a}")
            ->assertOk()
            ->assertJsonPath('data.titulo.beneficiario.nombre', 'Juan Pérez')
            ->assertJsonPath('data.abonos.0.numero_recibo', 'R-1')
            ->assertJsonPath('data.abonos.0.saldo_despues', '900.00');
    }

    public function test_las_cuentas_de_la_boleta_vienen_cargadas_y_se_pueden_cambiar(): void
    {
        $this->seed(CuentasBancariasSeeder::class);

        $this->getJson('/api/v1/cuentas-bancarias')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.numero_cuenta', '02-001-000031-4');

        $id = $this->getJson('/api/v1/cuentas-bancarias')->json('data.0.id');

        $this->putJson("/api/v1/cuentas-bancarias/{$id}", ['numero_cuenta' => '02-001-999999-9'])
            ->assertOk()
            ->assertJsonPath('data.numero_cuenta', '02-001-999999-9');

        $this->putJson("/api/v1/cuentas-bancarias/{$id}", ['numero_cuenta' => 'abc'])->assertStatus(422);
    }
}
