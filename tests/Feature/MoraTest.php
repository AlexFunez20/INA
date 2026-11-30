<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\Titulo;
use App\Services\MoraService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MoraTest extends TestCase
{
    use RefreshDatabase;

    private const CORTE = '2026-01-01';

    private function titulo(string $incoado, array $extra = [], string $tipo = 'persona'): Titulo
    {
        $ben = Beneficiario::create([
            'nombre' => 'Beneficiario '.uniqid(),
            'identidad' => uniqid(),
            'telefono' => '9999-0000',
            'tipo' => $tipo,
        ]);

        return Titulo::create($extra + [
                'expediente' => 'EXP-'.uniqid(),
                'beneficiario_id' => $ben->id,
                'municipio_id' => Municipio::firstOrCreate(['nombre' => 'La Ceiba'])->id,
                'aldea' => 'El Pital',
                'area_has' => 3,
                'fecha_incoado' => $incoado,
                'fecha_emision' => $incoado,
                'valor_tierra' => 1000,
                'gastos_admon' => 200,
            ]);
    }

    private function orden(Titulo $titulo, array $extra = [], string $fecha = '2020-02-01'): int
    {
        return $this->postJson('/api/v1/ordenes-ingreso', $extra + [
                'numero' => 'OI-'.uniqid(),
                'fecha' => $fecha,
                'titulo_id' => $titulo->id,
                'forma_pago' => 'contado',
            ])->assertCreated()->json('data.id');
    }

    private function credito(Titulo $titulo, int $cuotas = 4): int
    {
        return $this->orden($titulo, ['forma_pago' => 'credito', 'num_cuotas' => $cuotas, 'tipo_cuota' => 'anual']);
    }

    private function abonar(int $orden, float $tierra, string $fecha = '2025-06-01'): int
    {
        return $this->postJson("/api/v1/ordenes-ingreso/{$orden}/abonos", [
            'numero_recibo' => 'R-'.uniqid(),
            'fecha' => $fecha,
            'valor_tierra' => $tierra,
        ])->assertCreated()->json('data.abono.id');
    }

    private function fila(array $json, int $ordenId): array
    {
        return collect($json['data']['filas'])->firstWhere('orden_id', $ordenId);
    }

    private function mora(array $query = []): array
    {
        return $this->getJson('/api/v1/mora?'.http_build_query(['fecha_corte' => self::CORTE] + $query))
            ->assertOk()->json();
    }

    public function test_contado_la_mora_es_el_saldo_y_calcula_dias_y_anios_desde_el_incoado(): void
    {
        $orden = $this->orden($this->titulo('2021-01-01'));
        $this->abonar($orden, 200);

        $f = $this->fila($this->mora(), $orden);

        $this->assertSame(1826, $f['dias']);
        $this->assertEqualsWithDelta(5.0722, $f['anios'], 0.0001);
        $this->assertSame('5_10', $f['rango']);
        $this->assertSame('1200.00', $f['monto']);
        $this->assertSame('1000.00', $f['saldo']);
        $this->assertSame('1000.00', $f['mora']);
        $this->assertNull($f['valor_cuota']);
    }

    public function test_credito_mora_es_cuota_por_anios_menos_lo_pagado(): void
    {
        $orden = $this->credito($this->titulo('2024-01-01'));

        $f = $this->fila($this->mora(), $orden);

        // cuota 1200 / 4 = 300; 731 dias / 360 = 2.0306 anios; 300 x 2.0306 = 609.17
        $this->assertSame('300.00', $f['valor_cuota']);
        $this->assertSame('609.17', $f['mora']);

        $this->abonar($orden, 100);

        $this->assertSame('509.17', $this->fila($this->mora(), $orden)['mora']);
    }

    public function test_credito_la_mora_no_baja_de_cero_ni_pasa_del_saldo(): void
    {
        $adelantado = $this->credito($this->titulo('2024-01-01'));
        $this->abonar($adelantado, 800);

        $viejo = $this->credito($this->titulo('2010-01-01'));

        $json = $this->mora();

        $this->assertSame('0.00', $this->fila($json, $adelantado)['mora']);
        $this->assertSame('400.00', $this->fila($json, $adelantado)['saldo']);
        $this->assertSame('1200.00', $this->fila($json, $viejo)['mora']);
    }

    public function test_los_rangos_incluyen_el_limite_inferior_y_excluyen_el_superior(): void
    {
        $s = app(MoraService::class);

        $this->assertSame('menos_5', $s->rango(0.0));
        $this->assertSame('menos_5', $s->rango(4.9999));
        $this->assertSame('5_10', $s->rango(5.0));
        $this->assertSame('10_15', $s->rango(10.0));
        $this->assertSame('15_20', $s->rango(15.0));
        $this->assertSame('15_20', $s->rango(19.9999));
        $this->assertSame('vencidos', $s->rango(20.0));
        $this->assertSame('sin_fecha', $s->rango(null));
    }

    public function test_el_criterio_de_vencidos_se_puede_configurar(): void
    {
        config(['mora.vencido_anios' => 12]);
        $s = app(MoraService::class);

        $this->assertSame('10_12', $s->rango(11.0));
        $this->assertSame('vencidos', $s->rango(12.0));
        $this->assertSame(['menos_5', '5_10', '10_12', 'vencidos', 'sin_fecha'], array_keys($s->rangos()));
    }

    public function test_tabla_por_antiguedad_separa_individuales_y_empresas_y_cuadra_el_total(): void
    {
        $corte = Carbon::parse(self::CORTE);

        $this->orden($this->titulo($corte->copy()->subDays(100)->toDateString()));          // menos de 5
        $this->orden($this->titulo($corte->copy()->subDays(1800)->toDateString()));         // 5.0 exacto
        $this->orden($this->titulo($corte->copy()->subDays(7300)->toDateString()));         // vencido
        // Empresa campesina: cuenta desde la fecha del título (emisión), no desde el incoado.
        $this->orden($this->titulo('2000-01-01', ['fecha_emision' => '2025-06-01'], 'empresa_campesina'));

        $d = $this->getJson('/api/v1/mora/antiguedad?fecha_corte='.self::CORTE)->assertOk()->json('data');

        $ind = collect($d['individuales']['filas'])->keyBy('rango');
        $emp = collect($d['empresas_campesinas']['filas'])->keyBy('rango');

        $this->assertSame(1, $ind['menos_5']['cantidad']);
        $this->assertSame(1, $ind['5_10']['cantidad']);
        $this->assertSame(1, $ind['vencidos']['cantidad']);
        $this->assertSame(0, $ind['10_15']['cantidad']);
        $this->assertSame(1, $emp['menos_5']['cantidad']);
        $this->assertSame(3, $d['individuales']['total']['cantidad']);
        $this->assertSame('3600.00', $d['individuales']['total']['monto']);
        $this->assertSame(100.0, (float) $d['individuales']['total']['porcentaje']);
        $this->assertSame(4, $d['cartera']['cantidad']);
        $this->assertSame('4800.00', $d['cartera']['monto']);
        $this->assertArrayNotHasKey('sin_fecha', $ind->all());
    }

    public function test_no_cuentan_ordenes_pagadas_ni_anuladas_ni_abonos_anulados(): void
    {
        $pagada = $this->orden($this->titulo('2021-01-01'));
        $this->abonar($pagada, 1000);
        $this->postJson("/api/v1/ordenes-ingreso/{$pagada}/abonos", [
            'numero_recibo' => 'R-X', 'fecha' => '2025-06-02', 'gastos_admon' => 200,
        ])->assertCreated();

        $anulada = $this->orden($this->titulo('2021-01-01'));
        $this->patchJson("/api/v1/ordenes-ingreso/{$anulada}/anular", ['motivo' => 'Error de digitación'])->assertOk();

        $conAbonoNulo = $this->orden($this->titulo('2021-01-01'));
        $abono = $this->abonar($conAbonoNulo, 500);
        $this->patchJson("/api/v1/abonos/{$abono}/anular", ['motivo' => 'Recibo duplicado'])->assertOk();

        $json = $this->mora();

        $this->assertSame(1, $json['data']['meta']['total']);
        $this->assertSame('1200.00', $json['data']['filas'][0]['saldo']);
    }

    public function test_los_filtros_de_tipo_y_rango_funcionan(): void
    {
        $this->orden($this->titulo('2025-06-01'));
        $emp = $this->orden($this->titulo('2025-06-01', [], 'empresa_campesina'));

        $json = $this->mora(['tipo' => 'empresa_campesina']);

        $this->assertSame(1, $json['data']['meta']['total']);
        $this->assertSame($emp, $json['data']['filas'][0]['orden_id']);
        $this->assertSame(0, $this->mora(['rango' => 'vencidos'])['data']['meta']['total']);
    }

    public function test_saldos_a_fecha_de_corte_ignoran_ordenes_y_abonos_posteriores(): void
    {
        $orden = $this->orden($this->titulo('2021-01-01'), [], '2020-02-01');
        $this->abonar($orden, 300, '2025-06-01');
        $this->abonar($orden, 400, '2025-11-01');
        $this->orden($this->titulo('2021-01-01'), [], '2025-09-01');

        $antes = $this->getJson('/api/v1/saldos-corte?fecha_corte=2025-07-01')->assertOk()->json('data');
        $despues = $this->getJson('/api/v1/saldos-corte?fecha_corte=2025-12-01')->assertOk()->json('data');

        // 2025-07-01: solo la primera orden, con un abono de 300.
        $this->assertSame(1, $antes['deuda']['ordenes']);
        $this->assertSame('1200.00', $antes['deuda']['facturado']);
        $this->assertSame('300.00', $antes['deuda']['abonado']);
        $this->assertSame('900.00', $antes['deuda']['saldo']);
        $this->assertSame('900.00', $antes['mora']['mora']);

        // 2025-12-01: las dos ordenes y los dos abonos.
        $this->assertSame(2, $despues['deuda']['ordenes']);
        $this->assertSame('2400.00', $despues['deuda']['facturado']);
        $this->assertSame('700.00', $despues['deuda']['abonado']);
        $this->assertSame('1700.00', $despues['deuda']['saldo']);
    }

    public function test_saldos_corte_exige_fecha_y_valida_el_formato(): void
    {
        $this->getJson('/api/v1/saldos-corte')->assertStatus(422);
        $this->getJson('/api/v1/saldos-corte?fecha_corte=01/01/2026')->assertStatus(422);
        $this->getJson('/api/v1/mora?fecha_corte=hoy')->assertStatus(422);
    }
}
