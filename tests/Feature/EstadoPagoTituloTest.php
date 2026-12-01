<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\Titulo;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** El estado guardado del título "pagado no entregado" sigue al pago de su orden de ingreso. */
class EstadoPagoTituloTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-05 18:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function titulo(): Titulo
    {
        return Titulo::create([
            'expediente' => 'EXP-'.uniqid(),
            'beneficiario_id' => Beneficiario::create(['nombre' => 'Juan Pérez', 'identidad' => uniqid()])->id,
            'municipio_id' => Municipio::firstOrCreate(['nombre' => 'La Ceiba'])->id,
            'valor_tierra' => 1000,
            'gastos_admon' => 200,
        ]);
    }

    private function orden(Titulo $titulo): int
    {
        return $this->postJson('/api/v1/ordenes-ingreso', [
            'numero' => 'OI-'.uniqid(), 'fecha' => '2026-11-29', 'titulo_id' => $titulo->id, 'forma_pago' => 'contado',
        ])->assertCreated()->json('data.id');
    }

    private function abonar(int $orden, array $montos, string $recibo = 'R-1'): int
    {
        return $this->postJson("/api/v1/ordenes-ingreso/{$orden}/abonos", $montos + [
                'numero_recibo' => $recibo, 'fecha' => '2026-11-30',
            ])->assertCreated()->json('data.abono.id');
    }

    private function pagarTodo(int $orden, string $recibo = 'R-PAGO'): int
    {
        return $this->abonar($orden, ['valor_tierra' => 1000, 'gastos_admon' => 200], $recibo);
    }

    public function test_al_liquidar_la_orden_el_titulo_pasa_a_pagado_no_entregado(): void
    {
        $titulo = $this->titulo();
        $orden = $this->orden($titulo);

        $this->abonar($orden, ['valor_tierra' => 400]);
        $this->assertSame('en_existencia', $titulo->fresh()->estado);

        $this->abonar($orden, ['valor_tierra' => 600, 'gastos_admon' => 200], 'R-2');
        $this->assertSame('pagado_no_entregado', $titulo->fresh()->estado);
    }

    public function test_al_anular_un_abono_de_una_orden_pagada_el_titulo_vuelve_a_existencia(): void
    {
        $titulo = $this->titulo();
        $orden = $this->orden($titulo);
        $abono = $this->pagarTodo($orden);

        $this->assertSame('pagado_no_entregado', $titulo->fresh()->estado);

        $this->patchJson("/api/v1/abonos/{$abono}/anular", ['motivo' => 'Recibo mal digitado'])->assertOk();

        $this->assertSame('en_existencia', $titulo->fresh()->estado);
    }

    public function test_al_anular_un_abono_de_una_orden_con_varios_abonos_el_titulo_deja_de_estar_pagado(): void
    {
        $titulo = $this->titulo();
        $orden = $this->orden($titulo);
        $this->abonar($orden, ['valor_tierra' => 400], 'R-1');
        $this->abonar($orden, ['valor_tierra' => 600, 'gastos_admon' => 200], 'R-2');

        $this->assertSame('pagado_no_entregado', $titulo->fresh()->estado);

        // Se anula el primero y la orden queda con saldo: el título ya no está pagado.
        $primero = \App\Models\Abono::where('numero_recibo', 'R-1')->first();
        $this->patchJson("/api/v1/abonos/{$primero->id}/anular", ['motivo' => 'Error'])->assertOk();

        $this->assertSame('en_existencia', $titulo->fresh()->estado);
    }

    public function test_el_listado_de_pagados_no_entregados_sigue_funcionando_con_el_estado_guardado(): void
    {
        $pagado = $this->titulo();
        $this->pagarTodo($this->orden($pagado));
        $this->titulo();

        $this->getJson('/api/v1/titulos/existencias')
            ->assertOk()
            ->assertJsonPath('totales.cantidad', 1);

        $this->getJson('/api/v1/titulos?estado=pagado_no_entregado')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $pagado->id);
    }

    public function test_un_titulo_entregado_conserva_su_estado_aunque_se_anule_un_abono(): void
    {
        $titulo = $this->titulo();
        $abono = $this->pagarTodo($this->orden($titulo));
        Titulo::whereKey($titulo->id)->first()->forceFill(['estado' => Titulo::ESTADO_ENTREGADO])->save();

        $this->patchJson("/api/v1/abonos/{$abono}/anular", ['motivo' => 'Error'])->assertOk();

        $this->assertSame('entregado', $titulo->fresh()->estado);
    }

    public function test_el_comando_corrige_los_titulos_que_ya_estaban_pagados_antes_del_cambio(): void
    {
        $titulo = $this->titulo();
        $this->pagarTodo($this->orden($titulo));
        Titulo::whereKey($titulo->id)->first()->forceFill(['estado' => Titulo::ESTADO_EN_EXISTENCIA])->save();

        $this->artisan('titulos:sincronizar-estados')->expectsOutput('Títulos actualizados: 1.')->assertExitCode(0);

        $this->assertSame('pagado_no_entregado', $titulo->fresh()->estado);
    }
}
