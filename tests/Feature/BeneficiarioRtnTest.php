<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BeneficiarioRtnTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_rtn_es_opcional_y_se_guarda_cuando_viene(): void
    {
        $this->postJson('/api/v1/beneficiarios', ['nombre' => 'Sin RTN'])
            ->assertCreated()
            ->assertJsonPath('data.rtn', null);

        $this->postJson('/api/v1/beneficiarios', ['nombre' => 'Con RTN', 'rtn' => '0801-1990-123456'])
            ->assertCreated()
            ->assertJsonPath('data.rtn', '0801-1990-123456');
    }

    public function test_el_rtn_se_puede_agregar_despues_y_quitar(): void
    {
        $id = $this->postJson('/api/v1/beneficiarios', ['nombre' => 'Pedro'])->json('data.id');

        $this->putJson("/api/v1/beneficiarios/{$id}", ['rtn' => '08011990123456'])
            ->assertOk()
            ->assertJsonPath('data.rtn', '08011990123456');

        $this->putJson("/api/v1/beneficiarios/{$id}", ['rtn' => null])
            ->assertOk()
            ->assertJsonPath('data.rtn', null);
    }

    public function test_rechaza_un_rtn_con_letras_o_demasiado_largo(): void
    {
        $this->postJson('/api/v1/beneficiarios', ['nombre' => 'X', 'rtn' => 'ABC123'])
            ->assertStatus(422)->assertJsonValidationErrors(['rtn']);

        $this->postJson('/api/v1/beneficiarios', ['nombre' => 'X', 'rtn' => str_repeat('1', 21)])
            ->assertStatus(422)->assertJsonValidationErrors(['rtn']);
    }

    public function test_se_busca_beneficiarios_por_rtn(): void
    {
        Beneficiario::create(['nombre' => 'Uno', 'rtn' => '0801-1990-123456']);
        Beneficiario::create(['nombre' => 'Dos']);

        $this->getJson('/api/v1/beneficiarios?buscar=123456')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Uno');
    }
}
