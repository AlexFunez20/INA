<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\Titulo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MovimientoInventarioTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventario_funciona_sin_los_modulos_de_pagos_e_ip(): void
    {
        $titulo = Titulo::create([
            'expediente' => 'EXP-MOV-1',
            'beneficiario_id' => Beneficiario::create(['nombre' => 'Beneficiario de prueba'])->id,
            'municipio_id' => Municipio::create(['nombre' => 'La Ceiba'])->id,
        ]);

        $entrada = [
            'titulos' => [$titulo->id],
            'fecha' => '2026-11-28',
            'procedencia' => 'Oficina regional',
            'responsable' => 'Archivo',
        ];

        $this->postJson('/api/v1/inventario/entradas', $entrada)
            ->assertCreated()->assertJsonPath('data.cantidad', 1);
        $this->postJson('/api/v1/inventario/entradas', $entrada)->assertUnprocessable();
        $this->getJson('/api/v1/titulos/pagados-no-entregados')->assertOk()->assertJsonCount(0, 'data');

        $titulo->forceFill(['estado' => Titulo::ESTADO_PAGADO_NO_ENTREGADO])->save();
        $this->getJson('/api/v1/titulos/pagados-no-entregados')->assertOk()
            ->assertJsonPath('data.0.id', $titulo->id);

        $entrega = [
            'titulos' => [$titulo->id],
            'destino' => 'Beneficiario',
            'responsable' => 'Archivo',
        ];
        $this->postJson('/api/v1/inventario/entregas', $entrega + ['fecha' => '2026-11-27'])
            ->assertUnprocessable();
        $titulo->update(['valor_tierra' => 500]);
        foreach (['entregas', 'entregas-pagadas'] as $ruta) {
            $this->postJson('/api/v1/inventario/'.$ruta, $entrega + ['fecha' => '2026-11-30'])
                ->assertUnprocessable()->assertJsonValidationErrors('titulos');
        }
        $titulo->update(['valor_tierra' => 0]);

        $this->postJson('/api/v1/inventario/entregas', $entrega + ['fecha' => '2026-11-30'])
            ->assertCreated();
        $this->assertSame(Titulo::ESTADO_ENTREGADO, $titulo->refresh()->estado);

        $this->getJson('/api/v1/inventario/movimientos?expediente=EXP-MOV-1')->assertOk()
            ->assertJsonCount(2, 'data')->assertJsonPath('data.0.tipo', 'entrada')
            ->assertJsonPath('data.1.tipo', 'entrega');
        $this->getJson('/api/v1/titulos/pagados-no-entregados')->assertOk()->assertJsonCount(0, 'data');
    }
}
