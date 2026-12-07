<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\Titulo;
use Carbon\Carbon;
use Database\Seeders\CuentasBancariasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-06-30 18:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function titulo(array $extra = [], ?string $estado = null): Titulo
    {
        $ben = Beneficiario::firstOrCreate(['identidad' => '0101-1990-00001'], ['nombre' => 'Juan Pérez', 'telefono' => '9999-0000']);

        $t = Titulo::create($extra + [
                'expediente' => 'EXP-'.uniqid(),
                'beneficiario_id' => $ben->id,
                'municipio_id' => Municipio::firstOrCreate(['nombre' => 'La Ceiba'])->id,
                'area_has' => 2,
                'valor_tierra' => 1000,
                'gastos_admon' => 200,
            ]);

        if ($estado) {
            Titulo::whereKey($t->id)->update(['estado' => $estado]);
        }

        return $t;
    }

    public function test_el_panel_exige_sesion(): void
    {
        $this->autenticado = false;
        app('auth')->forgetGuards();

        $this->getJson('/api/v1/panel')->assertStatus(401);
    }

    public function test_el_panel_cuenta_los_titulos_por_estado_y_no_cuenta_los_eliminados(): void
    {
        $this->titulo();
        $this->titulo();
        $this->titulo([], Titulo::ESTADO_EN_IP);
        $this->titulo([], Titulo::ESTADO_PAGADO_NO_ENTREGADO);
        $this->titulo([], Titulo::ESTADO_ENTREGADO);
        $this->titulo([], Titulo::ESTADO_ENTREGADO);
        $this->titulo([], Titulo::ESTADO_ANULADO);
        $this->titulo()->delete();

        $this->getJson('/api/v1/panel')
            ->assertOk()
            ->assertJsonPath('data.fecha', '2026-06-30')
            ->assertJsonPath('data.titulos.en_existencia', 2)
            ->assertJsonPath('data.titulos.en_ip', 1)
            ->assertJsonPath('data.titulos.pagado_no_entregado', 1)
            ->assertJsonPath('data.titulos.entregado', 2)
            ->assertJsonPath('data.titulos.anulado', 1)
            ->assertJsonPath('data.titulos.total', 7);
    }

    public function test_el_panel_sin_datos_devuelve_ceros(): void
    {
        $this->getJson('/api/v1/panel')
            ->assertOk()
            ->assertJsonPath('data.titulos.total', 0)
            ->assertJsonPath('data.instituto_propiedad.en_ip', 0)
            ->assertJsonPath('data.deuda.ordenes_vigentes', 0)
            ->assertJsonPath('data.deuda.total', '0.00');
    }

    public function test_el_panel_cuenta_los_pasados_de_plazo_del_ip(): void
    {
        $viejo = $this->titulo();
        $reciente = $this->titulo();

        $this->postJson('/api/v1/ip/envios', ['fecha' => '2026-05-01', 'referencia' => 'A', 'responsable' => 'Laura', 'titulos' => [$viejo->id]])->assertCreated();
        $this->postJson('/api/v1/ip/envios', ['fecha' => '2026-06-20', 'referencia' => 'B', 'responsable' => 'Laura', 'titulos' => [$reciente->id]])->assertCreated();

        $this->getJson('/api/v1/panel')
            ->assertOk()
            ->assertJsonPath('data.instituto_propiedad.en_ip', 2)
            ->assertJsonPath('data.instituto_propiedad.pasados_de_plazo', 1)
            ->assertJsonPath('data.instituto_propiedad.plazo_dias', 30);

        // Si el título regresa, deja de contar.
        $this->postJson('/api/v1/ip/retornos', ['fecha' => '2026-06-25', 'titulos' => [$viejo->id]])->assertOk();
        $this->getJson('/api/v1/panel')->assertJsonPath('data.instituto_propiedad.pasados_de_plazo', 0);
    }

    public function test_la_deuda_del_panel_coincide_con_la_de_deuda_total(): void
    {
        $this->seed(CuentasBancariasSeeder::class);

        $a = $this->titulo();
        $b = $this->titulo(['valor_tierra' => 500, 'gastos_admon' => 0]);

        foreach ([$a, $b] as $t) {
            $orden = $this->postJson('/api/v1/ordenes-ingreso', [
                'numero' => 'OI-'.uniqid(), 'fecha' => '2026-01-05', 'titulo_id' => $t->id, 'forma_pago' => 'contado',
            ])->assertCreated()->json('data.id');

            if ($t->is($a)) {
                $this->postJson("/api/v1/ordenes-ingreso/{$orden}/abonos", [
                    'numero_recibo' => 'R-1', 'fecha' => '2026-01-10', 'valor_tierra' => 400,
                ])->assertCreated();
            }
        }

        $this->titulo(['valor_tierra' => 500, 'gastos_admon' => 0]);
        $this->titulo(['valor_tierra' => 100, 'gastos_admon' => 15.25], Titulo::ESTADO_EN_IP);
        $this->titulo([], Titulo::ESTADO_ENTREGADO);
        $this->titulo([], Titulo::ESTADO_PAGADO_NO_ENTREGADO);
        $this->titulo([], Titulo::ESTADO_ANULADO);
        $this->titulo()->delete();

        $deuda = $this->getJson('/api/v1/deuda/total')->json('data');

        $this->getJson('/api/v1/panel')
            ->assertOk()
            ->assertJsonPath('data.deuda.ordenes_vigentes', 2)
            ->assertJsonPath('data.saldo_cartera', '1915.25')
            ->assertJsonPath('data.deuda.total', '1300.00')
            ->assertJsonPath('data.deuda.total', $deuda['deuda']['total'])
            ->assertJsonPath('data.deuda.total_sin_otros_ingresos', $deuda['deuda']['total_sin_otros_ingresos']);
    }
}