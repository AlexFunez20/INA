<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\Titulo;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstitutoPropiedadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // "Hoy" fijo para que los días en el IP sean siempre los mismos.
        Carbon::setTestNow(Carbon::parse('2026-06-30 18:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function titulo(array $extra = [], string $municipio = 'La Ceiba'): Titulo
    {
        $ben = Beneficiario::create(['nombre' => 'Juan Pérez', 'identidad' => uniqid(), 'telefono' => '9999-0000']);

        return Titulo::create($extra + [
                'expediente' => 'EXP-'.uniqid(),
                'beneficiario_id' => $ben->id,
                'municipio_id' => Municipio::firstOrCreate(['nombre' => $municipio])->id,
                'area_has' => 2,
                'valor_tierra' => 1000,
                'gastos_admon' => 200,
            ]);
    }

    private function enviar(array $titulos, string $fecha = '2026-06-20', array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/ip/envios', $extra + [
                'fecha' => $fecha,
                'referencia' => 'TRAMITE-'.uniqid(),
                'responsable' => 'Laura Pérez',
                'titulos' => collect($titulos)->map->id->all(),
            ]);
    }

    public function test_registra_titulo_directamente_en_tegucigalpa_y_permite_su_retorno(): void
    {
        $existente = $this->titulo();
        $datos = [
            'expediente' => 'TEGUS-NUEVO',
            'beneficiario_id' => $existente->beneficiario_id,
            'municipio_id' => $existente->municipio_id,
            'aldea' => 'El Centro',
            'valor_tierra' => 1000,
            'gastos_admon' => 200,
            'envio_ip' => ['fecha' => '2026-06-20', 'referencia' => 'IP-NUEVO', 'responsable' => 'Operador regional'],
        ];

        $this->postJson('/api/v1/titulos', array_replace($datos, ['envio_ip' => []]))
            ->assertUnprocessable();
        $this->assertDatabaseMissing('titulos', ['expediente' => 'TEGUS-NUEVO']);

        $id = $this->postJson('/api/v1/titulos', $datos)
            ->assertCreated()->assertJsonPath('data.estado', Titulo::ESTADO_EN_IP)->json('data.id');

        $this->getJson('/api/v1/ip/titulos?buscar=TEGUS-NUEVO')->assertOk()
            ->assertJsonPath('data.0.titulo_id', $id)
            ->assertJsonPath('data.0.aldea', 'El Centro')
            ->assertJsonPath('data.0.referencia', 'IP-NUEVO');

        $this->postJson('/api/v1/ip/retornos', [
            'titulos' => [$id], 'fecha' => '2026-06-30', 'ubicacion' => 'Archivo regional',
        ])->assertOk();

        $this->assertDatabaseHas('titulos', [
            'id' => $id, 'estado' => Titulo::ESTADO_EN_EXISTENCIA, 'ubicacion_fisica' => 'Archivo regional',
        ]);
    }

    public function test_enviar_varios_titulos_los_pasa_a_en_ip(): void
    {
        $a = $this->titulo();
        $b = $this->titulo();
        $c = $this->titulo();

        $r = $this->enviar([$a, $b], '2026-06-20', ['referencia' => 'IP-2026-045', 'observaciones' => 'Primer lote'])
            ->assertCreated()
            ->assertJsonPath('data.referencia', 'IP-2026-045')
            ->assertJsonPath('data.responsable', 'Laura Pérez')
            ->assertJsonPath('data.total_titulos', 2);

        $this->assertSame(Titulo::ESTADO_EN_IP, $a->fresh()->estado);
        $this->assertSame(Titulo::ESTADO_EN_IP, $b->fresh()->estado);
        $this->assertSame(Titulo::ESTADO_EN_EXISTENCIA, $c->fresh()->estado);
        $this->assertCount(2, $r->json('data.titulos'));
    }

    public function test_solo_se_envian_titulos_en_existencia_y_si_uno_falla_no_se_envia_ninguno(): void
    {
        $libre = $this->titulo();
        $anulado = $this->titulo();
        Titulo::whereKey($anulado->id)->update(['estado' => Titulo::ESTADO_ANULADO]);
        $entregado = $this->titulo();
        Titulo::whereKey($entregado->id)->update(['estado' => Titulo::ESTADO_ENTREGADO]);

        $r = $this->enviar([$libre, $anulado, $entregado])->assertStatus(422);

        $this->assertCount(2, $r->json('errors.titulos'));
        $this->assertStringContainsString('anulado', $r->json('errors.titulos.0'));
        $this->assertSame(Titulo::ESTADO_EN_EXISTENCIA, $libre->fresh()->estado);
        $this->assertDatabaseCount('envios_ip', 0);

        // Un título que ya está en el IP tampoco se puede enviar otra vez.
        $this->enviar([$libre])->assertCreated();
        $this->enviar([$libre])->assertStatus(422);
    }

    public function test_el_envio_valida_los_datos(): void
    {
        $t = $this->titulo();

        $this->enviar([$t], '2026-07-15')->assertStatus(422)->assertJsonValidationErrors('fecha');
        $this->enviar([$t], '2026-06-20', ['referencia' => ''])->assertStatus(422)->assertJsonValidationErrors('referencia');
        $this->enviar([$t], '2026-06-20', ['responsable' => ''])->assertStatus(422)->assertJsonValidationErrors('responsable');
        $this->postJson('/api/v1/ip/envios', [
            'fecha' => '2026-06-20', 'referencia' => 'X', 'responsable' => 'Y', 'titulos' => [],
        ])->assertStatus(422)->assertJsonValidationErrors('titulos');
        $this->postJson('/api/v1/ip/envios', [
            'fecha' => '2026-06-20', 'referencia' => 'X', 'responsable' => 'Y', 'titulos' => [$t->id, $t->id],
        ])->assertStatus(422);
        $this->postJson('/api/v1/ip/envios', [
            'fecha' => '2026-06-20', 'referencia' => 'X', 'responsable' => 'Y', 'titulos' => [9999],
        ])->assertStatus(422);

        $this->assertSame(Titulo::ESTADO_EN_EXISTENCIA, $t->fresh()->estado);
    }

    public function test_la_lista_de_titulos_en_el_ip_muestra_dias_y_marca_los_pasados_de_plazo(): void
    {
        $viejo = $this->titulo(['expediente' => 'EXP-VIEJO']);
        $reciente = $this->titulo(['expediente' => 'EXP-RECIENTE']);
        $exacto = $this->titulo(['expediente' => 'EXP-EXACTO']);

        $this->enviar([$viejo], '2026-05-01');     // 60 días
        $this->enviar([$reciente], '2026-06-20');  // 10 días
        $this->enviar([$exacto], '2026-05-31');    // 30 días: justo en el plazo, no pasa

        $r = $this->getJson('/api/v1/ip/titulos')->assertOk();

        $filas = collect($r->json('data'));
        $this->assertSame(['EXP-VIEJO', 'EXP-EXACTO', 'EXP-RECIENTE'], $filas->pluck('expediente')->all());
        $this->assertSame(60, $filas->firstWhere('expediente', 'EXP-VIEJO')['dias_en_ip']);
        $this->assertTrue($filas->firstWhere('expediente', 'EXP-VIEJO')['pasado_de_plazo']);
        $this->assertSame(30, $filas->firstWhere('expediente', 'EXP-VIEJO')['dias_de_retraso']);
        $this->assertFalse($filas->firstWhere('expediente', 'EXP-EXACTO')['pasado_de_plazo']);
        $this->assertFalse($filas->firstWhere('expediente', 'EXP-RECIENTE')['pasado_de_plazo']);
        $this->assertSame(3, $r->json('resumen.en_ip'));
        $this->assertSame(1, $r->json('resumen.pasados_de_plazo'));
        $this->assertSame(30, $r->json('resumen.plazo_dias'));

        $solo = $this->getJson('/api/v1/ip/titulos?solo_pasados=1')->assertOk();
        $this->assertSame(['EXP-VIEJO'], collect($solo->json('data'))->pluck('expediente')->all());

        // El plazo se puede probar con otro valor sin cambiar la configuración.
        $this->getJson('/api/v1/ip/titulos?plazo_dias=5')->assertJsonPath('resumen.pasados_de_plazo', 3);
    }

    public function test_el_plazo_sale_de_la_configuracion(): void
    {
        config(['ip.plazo_dias' => 90]);
        $t = $this->titulo();
        $this->enviar([$t], '2026-05-01');

        $this->getJson('/api/v1/ip/titulos')->assertJsonPath('resumen.plazo_dias', 90)
            ->assertJsonPath('resumen.pasados_de_plazo', 0);
    }

    public function test_la_lista_filtra_por_municipio_y_texto(): void
    {
        $ceiba = $this->titulo(['expediente' => 'A-100']);
        $tela = $this->titulo(['expediente' => 'B-200'], 'Tela');
        $this->enviar([$ceiba, $tela]);

        $this->getJson('/api/v1/ip/titulos?municipio_id='.$tela->municipio_id)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/ip/titulos?buscar=A-100')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/ip/titulos?buscar=Juan')->assertJsonCount(2, 'data');
    }

    public function test_el_retorno_devuelve_el_titulo_a_existencia_y_guarda_fecha_y_observaciones(): void
    {
        $a = $this->titulo();
        $b = $this->titulo();
        $this->enviar([$a, $b], '2026-06-01');

        $this->postJson('/api/v1/ip/retornos', [
            'fecha' => '2026-06-25', 'observaciones' => 'Inscrito sin problemas', 'titulos' => [$a->id],
        ])->assertOk()->assertJsonPath('data.titulos_retornados', 1);

        $this->assertSame(Titulo::ESTADO_EN_EXISTENCIA, $a->fresh()->estado);
        $this->assertSame(Titulo::ESTADO_EN_IP, $b->fresh()->estado);
        $this->assertDatabaseHas('envio_ip_titulos', [
            'titulo_id' => $a->id, 'fecha_retorno' => '2026-06-25', 'observaciones_retorno' => 'Inscrito sin problemas',
        ]);

        // Ya no aparece en la lista de los que están en el IP.
        $this->getJson('/api/v1/ip/titulos')->assertJsonCount(1, 'data')->assertJsonPath('data.0.titulo_id', $b->id);
    }

    public function test_el_retorno_valida_estado_y_fechas(): void
    {
        $a = $this->titulo();
        $libre = $this->titulo();
        $this->enviar([$a], '2026-06-10');

        // Un título que no está en el IP no puede regresar.
        $this->postJson('/api/v1/ip/retornos', ['fecha' => '2026-06-25', 'titulos' => [$libre->id]])
            ->assertStatus(422)->assertJsonValidationErrors('titulos');

        // Fecha anterior al envío y fecha futura.
        $this->postJson('/api/v1/ip/retornos', ['fecha' => '2026-06-05', 'titulos' => [$a->id]])->assertStatus(422);
        $this->postJson('/api/v1/ip/retornos', ['fecha' => '2026-07-30', 'titulos' => [$a->id]])
            ->assertStatus(422)->assertJsonValidationErrors('fecha');

        // Si uno falla no regresa ninguno.
        $this->postJson('/api/v1/ip/retornos', ['fecha' => '2026-06-25', 'titulos' => [$a->id, $libre->id]])->assertStatus(422);
        $this->assertSame(Titulo::ESTADO_EN_IP, $a->fresh()->estado);
    }

    public function test_un_titulo_puede_ir_al_ip_varias_veces_y_el_historial_las_muestra(): void
    {
        $t = $this->titulo();

        $this->enviar([$t], '2026-03-01', ['referencia' => 'PRIMERO']);
        $this->postJson('/api/v1/ip/retornos', ['fecha' => '2026-03-11', 'titulos' => [$t->id]])->assertOk();
        $this->enviar([$t], '2026-06-20', ['referencia' => 'SEGUNDO'])->assertCreated();

        $h = $this->getJson("/api/v1/titulos/{$t->id}/historial-ip")->assertOk()
            ->assertJsonPath('data.estado', Titulo::ESTADO_EN_IP);

        $envios = $h->json('data.envios');
        $this->assertCount(2, $envios);
        $this->assertSame('PRIMERO', $envios[0]['referencia']);
        $this->assertSame(10, $envios[0]['dias']);
        $this->assertSame('2026-03-11', $envios[0]['fecha_retorno']);
        $this->assertSame('SEGUNDO', $envios[1]['referencia']);
        $this->assertNull($envios[1]['fecha_retorno']);
        $this->assertSame(10, $envios[1]['dias']);
    }

    public function test_listado_y_detalle_de_envios(): void
    {
        $a = $this->titulo();
        $b = $this->titulo();
        $primero = $this->enviar([$a, $b], '2026-06-01', ['referencia' => 'IP-001', 'responsable' => 'Carlos'])->json('data.id');
        $this->enviar([$this->titulo()], '2026-06-15', ['referencia' => 'IP-002']);
        $this->postJson('/api/v1/ip/retornos', ['fecha' => '2026-06-10', 'titulos' => [$a->id]])->assertOk();

        $lista = $this->getJson('/api/v1/ip/envios')->assertOk();
        $this->assertSame(['IP-002', 'IP-001'], collect($lista->json('data'))->pluck('referencia')->all());
        $this->assertSame(2, $lista->json('data.1.total_titulos'));
        $this->assertSame(1, $lista->json('data.1.retornados'));
        $this->assertSame(1, $lista->json('data.1.pendientes'));

        $this->getJson('/api/v1/ip/envios?buscar=Carlos')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/ip/envios?desde=2026-06-10')->assertJsonCount(1, 'data');

        $detalle = $this->getJson("/api/v1/ip/envios/{$primero}")->assertOk();
        $porId = collect($detalle->json('data.titulos'))->keyBy('titulo_id');
        $this->assertSame(9, $porId[$a->id]['dias']);
        $this->assertSame('2026-06-10', $porId[$a->id]['fecha_retorno']);
        $this->assertSame(29, $porId[$b->id]['dias']);
        $this->assertNull($porId[$b->id]['fecha_retorno']);

        $this->getJson('/api/v1/ip/envios/9999')->assertStatus(404);
    }

    public function test_los_titulos_en_el_ip_no_salen_en_existencias(): void
    {
        $en = $this->titulo();
        $fuera = $this->titulo();
        $this->enviar([$en]);

        $ids = collect($this->getJson('/api/v1/titulos/existencias')->assertOk()->json('data'))->pluck('id')->all();

        $this->assertContains($fuera->id, $ids);
        $this->assertNotContains($en->id, $ids);
    }
}