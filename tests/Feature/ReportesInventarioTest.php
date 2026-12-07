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

    public function test_titulos_nuevos_usan_fecha_de_ingreso_y_no_fecha_de_carga(): void
    {
        $this->actingAs(User::factory()->create());
        $this->travelTo(now()->setDate(2026, 12, 6));
        $beneficiario = Beneficiario::create(['nombre' => 'Empresa de prueba', 'tipo' => 'empresa_campesina']);
        $municipio = Municipio::create(['nombre' => 'La Ceiba']);
        foreach (['HISTORICO', 'SIN-FECHA'] as $expediente) {
            $titulo = Titulo::create(['expediente' => $expediente, 'beneficiario_id' => $beneficiario->id, 'municipio_id' => $municipio->id]);
            $titulo->forceFill(['importado_inventario' => true])->save();
            if ($expediente === 'HISTORICO') {
                $titulo->entradaInventario()->create(['tipo' => 'entrada', 'fecha' => '2026-04-12', 'lugar' => 'Regional', 'responsable' => 'Prueba']);
            }
        }

        $this->getJson('/api/v1/titulos?ingreso_desde=2026-04-01&ingreso_hasta=2026-04-30')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.fecha_ingreso', '2026-04-12');
        $this->getJson('/api/v1/titulos?ingreso_desde=2026-12-01&ingreso_hasta=2026-12-31')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/inventario/resumen-mensual?anio=2026')
            ->assertOk()->assertJsonCount(1, 'data.grupos')
            ->assertJsonPath('data.grupos.0.beneficiario', 'empresa_campesina')->assertJsonPath('data.grupos.0.mes', '04');
    }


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
