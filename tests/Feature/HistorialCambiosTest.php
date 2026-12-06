<?php

namespace Tests\Feature;

use App\Filament\Pages\HistorialCambios;
use App\Models\Beneficiario;
use App\Models\HistorialCambio;
use App\Models\Municipio;
use App\Models\Regional;
use App\Models\Titulo;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\CuentasBancariasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HistorialCambiosTest extends TestCase
{
    use RefreshDatabase;

    public function test_panel_administrativo_muestra_y_filtra_el_historial_de_las_regionales(): void
    {
        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $ceiba = Regional::firstOrFail();
        $otraRegional = Regional::create(['nombre' => 'Otra regional']);
        $operador = User::factory()->create([
            'name' => 'Operador anterior', 'rol' => 'operador_regional', 'regional_id' => $ceiba->id, 'activo' => false,
        ]);
        $entrega = HistorialCambio::create([
            'modelo' => 'titulo', 'registro_id' => 501, 'accion' => HistorialCambio::ACCION_MODIFICADO,
            'usuario_id' => $operador->id,
            'cambios' => ['estado' => ['antes' => 'pagado_no_entregado', 'despues' => 'entregado']],
        ]);
        $otra = HistorialCambio::create([
            'modelo' => 'abono', 'registro_id' => 502, 'accion' => HistorialCambio::ACCION_ANULADO,
        ]);
        $otra->regional()->associate($otraRegional)->save();

        $this->actingAs(User::factory()->create(['rol' => 'operador_regional', 'regional_id' => $ceiba->id]), 'web')
            ->get('/admin/historial-cambios')->assertForbidden();
        $this->actingAs(User::factory()->create(), 'web')
            ->get('/admin/historial-cambios')->assertOk()->assertSee('Operador anterior')->assertSee('Entregado');

        Livewire::test(HistorialCambios::class)
            ->assertCanSeeTableRecords([$entrega, $otra])
            ->filterTable('regional_id', $ceiba->id)
            ->assertCanSeeTableRecords([$entrega])
            ->assertCanNotSeeTableRecords([$otra]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function titulo(array $extra = []): Titulo
    {
        $ben = Beneficiario::create(['nombre' => 'Juan Pérez', 'identidad' => uniqid()]);

        return Titulo::create($extra + [
                'expediente' => 'EXP-'.uniqid(),
                'beneficiario_id' => $ben->id,
                'municipio_id' => Municipio::firstOrCreate(['nombre' => 'La Ceiba'])->id,
                'area_has' => 2,
                'valor_tierra' => 1000,
                'gastos_admon' => 200,
            ]);
    }

    private function filas(string $modelo, int $id)
    {
        return HistorialCambio::where('modelo', $modelo)->where('registro_id', $id)->orderBy('id')->get();
    }

    private function cambio(HistorialCambio $fila, string $campo): array
    {
        return $fila->cambios[$campo];
    }

    /* ---------- Registro automático ---------- */

    public function test_crear_un_titulo_queda_en_el_historial_con_el_usuario(): void
    {
        $ben = Beneficiario::create(['nombre' => 'Ana López', 'identidad' => '0101-1990-00001']);
        $muni = Municipio::create(['nombre' => 'Tela']);

        $id = $this->postJson('/api/v1/titulos', [
            'expediente' => 'H-100', 'beneficiario_id' => $ben->id, 'municipio_id' => $muni->id,
            'area_has' => 3, 'valor_tierra' => 500, 'gastos_admon' => 50,
        ])->assertCreated()->json('data.id');

        $filas = $this->filas('titulo', $id);

        $this->assertCount(1, $filas);
        $this->assertSame('creado', $filas[0]->accion);
        $this->assertSame(User::first()->id, $filas[0]->usuario_id);
        $this->assertNull($this->cambio($filas[0], 'expediente')['antes']);
        $this->assertSame('H-100', $this->cambio($filas[0], 'expediente')['despues']);
        $this->assertArrayNotHasKey('created_at', $filas[0]->cambios);
        $this->assertArrayNotHasKey('updated_at', $filas[0]->cambios);
        $this->assertArrayNotHasKey('id', $filas[0]->cambios);
    }

    public function test_modificar_un_titulo_guarda_el_valor_anterior_y_el_nuevo(): void
    {
        $t = $this->titulo(['expediente' => 'H-1']);

        $this->putJson("/api/v1/titulos/{$t->id}", ['valor_tierra' => 1500, 'aldea' => 'El Pital'])->assertOk();

        $mod = $this->filas('titulo', $t->id)->last();

        $this->assertSame('modificado', $mod->accion);
        $this->assertEquals(1000, (float) $this->cambio($mod, 'valor_tierra')['antes']);
        $this->assertEquals(1500, (float) $this->cambio($mod, 'valor_tierra')['despues']);
        $this->assertNull($this->cambio($mod, 'aldea')['antes']);
        $this->assertSame('El Pital', $this->cambio($mod, 'aldea')['despues']);
        $this->assertArrayNotHasKey('expediente', $mod->cambios, 'Solo se guardan los campos que cambiaron.');
    }

    public function test_guardar_sin_cambiar_nada_no_deja_registro(): void
    {
        $t = $this->titulo();
        $antes = HistorialCambio::count();

        $this->putJson("/api/v1/titulos/{$t->id}", ['expediente' => $t->expediente, 'valor_tierra' => 1000])->assertOk();
        $t->fresh()->touch();

        $this->assertSame($antes, HistorialCambio::count());
    }

    public function test_anular_un_titulo_guarda_el_motivo_y_el_cambio_de_estado(): void
    {
        $t = $this->titulo();

        $this->patchJson("/api/v1/titulos/{$t->id}/anular", ['motivo' => 'Título duplicado'])->assertOk();

        $fila = $this->filas('titulo', $t->id)->last();

        $this->assertSame('anulado', $fila->accion);
        $this->assertSame('Título duplicado', $fila->motivo);
        $this->assertSame('en_existencia', $this->cambio($fila, 'estado')['antes']);
        $this->assertSame('anulado', $this->cambio($fila, 'estado')['despues']);

        // Anular dos veces no repite el registro.
        $this->patchJson("/api/v1/titulos/{$t->id}/anular", ['motivo' => 'Otra vez'])->assertStatus(422);
        $this->assertCount(1, $this->filas('titulo', $t->id)->where('accion', 'anulado'));
    }

    public function test_el_envio_y_el_retorno_del_ip_quedan_en_el_historial_del_titulo(): void
    {
        $t = $this->titulo();

        $this->postJson('/api/v1/ip/envios', [
            'fecha' => '2026-06-20', 'referencia' => 'IP-1', 'responsable' => 'Laura', 'titulos' => [$t->id],
        ])->assertCreated();

        $this->postJson('/api/v1/ip/retornos', ['fecha' => '2026-06-25', 'titulos' => [$t->id]])->assertOk();

        $estados = $this->filas('titulo', $t->id)->where('accion', 'modificado')
            ->map(fn ($f) => $this->cambio($f, 'estado')['antes'].' > '.$this->cambio($f, 'estado')['despues'])->values()->all();

        $this->assertSame(['en_existencia > en_ip', 'en_ip > en_existencia'], $estados);
        $this->assertSame(1, HistorialCambio::where('modelo', 'envio_ip')->where('accion', 'creado')->count());
        $this->assertSame(1, HistorialCambio::where('modelo', 'envio_ip_titulo')->where('accion', 'modificado')->count());
    }

    public function test_ordenes_y_abonos_quedan_en_el_historial_incluida_la_anulacion(): void
    {
        $this->seed(CuentasBancariasSeeder::class);
        $t = $this->titulo();

        $orden = $this->postJson('/api/v1/ordenes-ingreso', [
            'numero' => 'OI-1', 'fecha' => '2026-01-05', 'titulo_id' => $t->id, 'forma_pago' => 'contado',
        ])->assertCreated()->json('data.id');

        $abono = $this->postJson("/api/v1/ordenes-ingreso/{$orden}/abonos", [
            'numero_recibo' => 'R-1', 'fecha' => '2026-02-10', 'valor_tierra' => 400,
        ])->assertCreated()->json('data.abono.id');

        $this->patchJson("/api/v1/abonos/{$abono}/anular", ['motivo' => 'Recibo mal emitido'])->assertOk();
        $this->patchJson("/api/v1/ordenes-ingreso/{$orden}/anular", ['motivo' => 'Orden de prueba'])->assertOk();

        $this->assertSame(['creado', 'anulado'], $this->filas('abono', $abono)->pluck('accion')->all());
        $this->assertSame('Recibo mal emitido', $this->filas('abono', $abono)->last()->motivo);

        $filasOrden = $this->filas('orden_ingreso', $orden);
        $this->assertSame('creado', $filasOrden->first()->accion);
        $this->assertSame('anulado', $filasOrden->last()->accion);
        $this->assertSame('Orden de prueba', $filasOrden->last()->motivo);

        // El estado de la orden cambió solo al abonar y al anular el abono: también queda registrado.
        $cambiosDeEstado = $filasOrden->where('accion', 'modificado')->map(fn ($f) => $this->cambio($f, 'estado')['despues'])->values()->all();
        $this->assertContains('con_abonos', $cambiosDeEstado);
        $this->assertContains('pendiente', $cambiosDeEstado);
    }

    public function test_eliminar_un_beneficiario_queda_registrado(): void
    {
        $ben = Beneficiario::create(['nombre' => 'Sin Títulos', 'identidad' => '0101-1990-00002']);

        $this->deleteJson("/api/v1/beneficiarios/{$ben->id}")->assertSuccessful();

        $this->assertSame(['creado', 'eliminado'], $this->filas('beneficiario', $ben->id)->pluck('accion')->all());
    }

    public function test_restaurar_un_registro_eliminado_queda_registrado(): void
    {
        $ben = Beneficiario::create(['nombre' => 'Vuelve', 'identidad' => '0101-1990-00003']);
        $ben->delete();
        $ben->restore();

        $this->assertSame(['creado', 'eliminado', 'restaurado'], $this->filas('beneficiario', $ben->id)->pluck('accion')->all());
    }

    /* ---------- Consulta ---------- */

    public function test_el_historial_de_un_registro_sale_del_mas_nuevo_al_mas_viejo_con_etiquetas_en_espanol(): void
    {
        $t = $this->titulo();
        $this->putJson("/api/v1/titulos/{$t->id}", ['valor_tierra' => 2000])->assertOk();
        $this->patchJson("/api/v1/titulos/{$t->id}/anular", ['motivo' => 'Error'])->assertOk();

        $r = $this->getJson("/api/v1/historial/titulo/{$t->id}")->assertOk();

        $this->assertSame(['anulado', 'modificado', 'creado'], array_column($r->json('data'), 'accion'));
        $this->assertSame(['Anulado', 'Modificado', 'Creado'], array_column($r->json('data'), 'accion_nombre'));
        $this->assertSame('Título', $r->json('data.0.modelo_nombre'));
        $this->assertSame('Error', $r->json('data.0.motivo'));
        $this->assertSame(User::first()->id, $r->json('data.0.usuario.id'));

        $mod = collect($r->json('data.1.cambios'))->firstWhere('campo', 'valor_tierra');
        $this->assertSame('Valor de la tierra', $mod['etiqueta']);
        $this->assertEquals(1000, (float) $mod['antes']);
        $this->assertEquals(2000, (float) $mod['despues']);
        $this->assertSame(3, $r->json('meta.total'));
    }

    public function test_filtra_por_modelo_accion_usuario_y_fechas(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-01 12:00:00', 'UTC'));
        $a = $this->titulo(['expediente' => 'A']);

        Carbon::setTestNow(Carbon::parse('2026-06-10 12:00:00', 'UTC'));
        $this->putJson("/api/v1/titulos/{$a->id}", ['aldea' => 'Nueva'])->assertOk();

        $this->assertSame(1, $this->getJson('/api/v1/historial?accion=modificado')->json('meta.total'));
        $this->assertSame(0, $this->getJson('/api/v1/historial?modelo=abono')->json('meta.total'));
        $this->assertSame(1, $this->getJson("/api/v1/historial?modelo=titulo&registro_id={$a->id}&accion=modificado")->json('meta.total'));
        $this->assertSame(0, $this->getJson('/api/v1/historial?usuario_id=999999')->json('meta.total'));

        $desde = $this->getJson('/api/v1/historial?modelo=titulo&desde=2026-06-05');
        $this->assertSame(1, $desde->json('meta.total'));
        $this->assertSame('modificado', $desde->json('data.0.accion'));

        $hasta = $this->getJson('/api/v1/historial?modelo=titulo&hasta=2026-06-05');
        $this->assertSame('creado', $hasta->json('data.0.accion'));
        $this->assertSame(1, $hasta->json('meta.total'));
    }

    public function test_la_fecha_del_historial_sale_en_hora_de_honduras(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-06-30 03:00:00', 'UTC'));
        $t = $this->titulo();

        $this->assertSame('2026-06-29 21:00:00', $this->getJson("/api/v1/historial/titulo/{$t->id}")->json('data.0.fecha'));
    }

    public function test_filtros_invalidos_dan_error_de_validacion_en_espanol(): void
    {
        $this->getJson('/api/v1/historial?modelo=inventado')->assertStatus(422)->assertJsonValidationErrors(['modelo']);
        $this->getJson('/api/v1/historial?accion=borrar')->assertStatus(422)->assertJsonPath('errors.accion.0', 'La acción no es válida.');
        $this->getJson('/api/v1/historial?desde=ayer')->assertStatus(422)->assertJsonValidationErrors(['desde']);
        $this->getJson('/api/v1/historial/inventado/1')->assertStatus(404);
    }

    public function test_el_historial_es_solo_lectura(): void
    {
        $t = $this->titulo();
        $fila = HistorialCambio::first();

        $this->postJson('/api/v1/historial', [])->assertStatus(405);
        $this->putJson("/api/v1/historial/{$fila->id}", [])->assertStatus(404);
        $this->deleteJson("/api/v1/historial/{$fila->id}")->assertStatus(404);
        $this->deleteJson("/api/v1/historial/titulo/{$t->id}")->assertStatus(405);
        $this->assertNotNull(HistorialCambio::find($fila->id));
    }

    public function test_el_historial_exige_sesion(): void
    {
        $this->autenticado = false;
        app('auth')->forgetGuards();

        $this->getJson('/api/v1/historial')->assertStatus(401);
        $this->getJson('/api/v1/historial/titulo/1')->assertStatus(401);
    }
}