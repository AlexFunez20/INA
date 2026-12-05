<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\MovimientoInventario;
use App\Models\Municipio;
use App\Models\Regional;
use App\Models\Titulo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdministracionRegionalTest extends TestCase
{
    use RefreshDatabase;

    protected bool $autenticado = false;

    public function test_operador_solo_puede_consultar_expedientes_de_su_regional(): void
    {
        $regional = Regional::firstOrFail();
        $otra = Regional::create(['nombre' => 'Regional de prueba']);
        $municipio = Municipio::create(['nombre' => 'Municipio de prueba']);

        $titulos = [];
        foreach ([$regional, $otra] as $oficina) {
            $beneficiario = new Beneficiario(['nombre' => 'Beneficiario '.$oficina->id]);
            $beneficiario->regional_id = $oficina->id;
            $beneficiario->save();
            $titulo = new Titulo([
                'expediente' => 'EXP-'.$oficina->id,
                'beneficiario_id' => $beneficiario->id,
                'municipio_id' => $municipio->id,
            ]);
            $titulo->regional_id = $oficina->id;
            $titulo->save();
            $titulos[] = $titulo;
            MovimientoInventario::create([
                'titulo_id' => $titulo->id,
                'tipo' => MovimientoInventario::ENTRADA,
                'fecha' => '2026-04-15',
                'lugar' => $oficina->nombre,
                'responsable' => 'Archivo',
            ]);
        }

        Sanctum::actingAs(User::factory()->create([
            'rol' => 'operador_regional',
            'regional_id' => $regional->id,
        ]));

        $this->withHeader('X-Regional-Id', (string) $otra->id)->getJson('/api/v1/titulos')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $titulos[0]->id);
        $this->getJson('/api/v1/titulos/'.$titulos[1]->id)->assertNotFound();
        $this->getJson('/api/v1/inventario/movimientos')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.titulo_id', $titulos[0]->id);
        $this->getJson('/api/v1/administracion/regionales')->assertForbidden();
    }

    public function test_administrador_puede_crear_regiones_y_una_cuenta_deshabilitada_no_accede(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/administracion/regionales', ['nombre' => 'Regional nueva'])
            ->assertCreated()->assertJsonPath('data.nombre', 'Regional nueva');

        Sanctum::actingAs(User::factory()->create(['activo' => false]));
        $this->getJson('/api/v1/titulos')->assertForbidden();
    }
}
