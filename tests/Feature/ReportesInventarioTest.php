<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\MovimientoInventario;
use App\Models\Municipio;
use App\Models\Titulo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportesInventarioTest extends TestCase
{
    use RefreshDatabase;

    protected bool $autenticado = false;

    public function test_balance_resumen_y_filtros_usan_los_datos_del_inventario(): void
    {
        $this->getJson('/api/v1/balance')->assertUnauthorized();
        $this->actingAs(User::factory()->create());

        $this->travelTo(now()->setDate(2026, 4, 15));
        $titulo = Titulo::create([
            'expediente' => 'EXP-ABRIL',
            'beneficiario_id' => Beneficiario::create(['nombre' => 'Beneficiario Abril'])->id,
            'municipio_id' => Municipio::create(['nombre' => 'La Ceiba'])->id,
            'area_has' => 6,
            'valor_tierra' => 100,
        ]);
        MovimientoInventario::create([
            'titulo_id' => $titulo->id,
            'tipo' => MovimientoInventario::ENTRADA,
            'fecha' => '2026-04-15',
            'lugar' => 'Regional',
            'responsable' => 'Archivo',
        ]);

        $this->getJson('/api/v1/titulos?beneficiario=Abril&registro_desde=2026-04-01&registro_hasta=2026-04-30')
            ->assertOk()
            ->assertJsonPath('data.0.id', $titulo->id)
            ->assertJsonPath('ingresos.confirmadas', 1);
        $this->getJson('/api/v1/balance')->assertOk()
            ->assertJsonPath('data.0.tramo', 'mayores');
        $this->getJson('/api/v1/inventario/resumen-mensual?anio=2026')->assertOk()
            ->assertJsonPath('data.grupos.0.mes', '04')
            ->assertJsonPath('data.grupos.0.cantidad', 1);
    }
}
