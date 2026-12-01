<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\HistorialCambio;
use App\Models\Municipio;
use App\Models\Titulo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Req. 10: datos de inscripción (Registro de la Propiedad) y del registro interno del INA. */
class RegistroTituloTest extends TestCase
{
    use RefreshDatabase;

    private function base(array $extra = []): array
    {
        return $extra + [
            'expediente' => 'REG-'.uniqid(),
            'beneficiario_id' => Beneficiario::create(['nombre' => 'Ana López', 'identidad' => uniqid()])->id,
            'municipio_id' => Municipio::firstOrCreate(['nombre' => 'La Ceiba'])->id,
            'area_has' => 2,
            'valor_tierra' => 1000,
            'gastos_admon' => 200,
        ];
    }

    private function titulo(array $extra = []): int
    {
        return $this->postJson('/api/v1/titulos', $this->base($extra))->assertCreated()->json('data.id');
    }

    public function test_guarda_los_datos_de_inscripcion_y_del_registro_interno_y_los_devuelve_agrupados(): void
    {
        $r = $this->postJson('/api/v1/titulos', $this->base([
            'reg_prop_numero' => '1234', 'reg_prop_tomo' => '56', 'reg_prop_fecha' => '2021-06-05',
            'ina_numero' => '77', 'ina_lista' => '9', 'ina_rollo' => '3', 'ina_fecha' => '2022-01-10',
        ]))->assertCreated();

        $r->assertJsonPath('data.registro_propiedad', ['numero' => '1234', 'tomo' => '56', 'fecha' => '2021-06-05'])
            ->assertJsonPath('data.registro_ina', ['numero' => '77', 'lista' => '9', 'rollo' => '3', 'fecha' => '2022-01-10']);

        $this->getJson('/api/v1/titulos/'.$r->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.registro_propiedad.tomo', '56')
            ->assertJsonPath('data.registro_ina.rollo', '3');
    }

    public function test_acepta_los_datos_anidados_igual_que_los_devuelve_la_api(): void
    {
        $id = $this->titulo([
            'registro_propiedad' => ['numero' => '900', 'tomo' => '12', 'fecha' => '2020-03-01'],
            'registro_ina' => ['numero' => '5', 'lista' => '2', 'rollo' => '8', 'fecha' => '2020-04-02'],
        ]);

        $t = Titulo::find($id);

        $this->assertSame('900', $t->reg_prop_numero);
        $this->assertSame('12', $t->reg_prop_tomo);
        $this->assertSame('2020-03-01', $t->reg_prop_fecha->toDateString());
        $this->assertSame('5', $t->ina_numero);
        $this->assertSame('2', $t->ina_lista);
        $this->assertSame('8', $t->ina_rollo);
        $this->assertSame('2020-04-02', $t->ina_fecha->toDateString());
    }

    public function test_un_titulo_sin_registro_devuelve_los_campos_vacios(): void
    {
        $this->postJson('/api/v1/titulos', $this->base())
            ->assertCreated()
            ->assertJsonPath('data.registro_propiedad', ['numero' => null, 'tomo' => null, 'fecha' => null])
            ->assertJsonPath('data.registro_ina', ['numero' => null, 'lista' => null, 'rollo' => null, 'fecha' => null]);
    }

    public function test_se_puede_completar_el_registro_despues_sin_tocar_el_resto(): void
    {
        $id = $this->titulo(['reg_prop_numero' => '111', 'ina_numero' => '22']);

        $this->putJson("/api/v1/titulos/{$id}", ['registro_ina' => ['rollo' => '4', 'fecha' => '2023-02-01']])
            ->assertOk()
            ->assertJsonPath('data.registro_ina', ['numero' => '22', 'lista' => null, 'rollo' => '4', 'fecha' => '2023-02-01'])
            ->assertJsonPath('data.registro_propiedad.numero', '111');
    }

    public function test_enviar_vacio_o_null_borra_el_dato(): void
    {
        $id = $this->titulo(['reg_prop_numero' => '111', 'reg_prop_tomo' => '5', 'reg_prop_fecha' => '2021-01-01']);

        $this->putJson("/api/v1/titulos/{$id}", ['registro_propiedad' => ['numero' => '', 'fecha' => null]])
            ->assertOk()
            ->assertJsonPath('data.registro_propiedad', ['numero' => null, 'tomo' => '5', 'fecha' => null]);
    }

    public function test_valida_fechas_y_largos_con_mensajes_en_espanol(): void
    {
        $r = $this->postJson('/api/v1/titulos', $this->base([
            'registro_propiedad' => ['numero' => str_repeat('9', 51), 'fecha' => 'ayer'],
            'registro_ina' => ['rollo' => str_repeat('8', 51), 'fecha' => '31/02/2020'],
        ]))->assertStatus(422);

        $r->assertJsonValidationErrors(['reg_prop_numero', 'reg_prop_fecha', 'ina_rollo', 'ina_fecha']);

        $this->assertStringContainsString('número del Registro de la Propiedad', $r->json('errors.reg_prop_numero.0'));
        $this->assertStringContainsString('fecha del Registro de la Propiedad', $r->json('errors.reg_prop_fecha.0'));
        $this->assertStringContainsString('rollo del registro INA', $r->json('errors.ina_rollo.0'));
        $this->assertStringContainsString('fecha del registro INA', $r->json('errors.ina_fecha.0'));
        $this->assertSame(0, Titulo::count());
    }

    public function test_un_dato_anidado_que_no_es_un_objeto_se_ignora_sin_romper(): void
    {
        $id = $this->titulo(['registro_ina' => 'texto suelto']);

        $this->assertNull(Titulo::find($id)->ina_numero);
    }

    public function test_los_cambios_del_registro_quedan_en_el_historial_con_etiquetas_claras(): void
    {
        $id = $this->titulo(['ina_rollo' => '3']);

        $this->putJson("/api/v1/titulos/{$id}", ['registro_ina' => ['rollo' => '7']])->assertOk();

        $r = $this->getJson("/api/v1/historial/titulo/{$id}")->assertOk();
        $cambio = collect($r->json('data.0.cambios'))->firstWhere('campo', 'ina_rollo');

        $this->assertSame('Registro INA: rollo', $cambio['etiqueta']);
        $this->assertSame('3', $cambio['antes']);
        $this->assertSame('7', $cambio['despues']);
        $this->assertSame('modificado', $r->json('data.0.accion'));
        $this->assertSame(2, HistorialCambio::where('modelo', 'titulo')->where('registro_id', $id)->count());
    }
}