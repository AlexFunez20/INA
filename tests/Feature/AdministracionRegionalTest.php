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

    public function test_longitud_minima_de_password_depende_del_rol(): void
    {
        $admin = User::factory()->create();
        $regional = Regional::create(['nombre' => 'Regional de prueba']);
        $this->actingAs($admin, 'web');
        $ruta = '/api/v1/administracion/usuarios';

        foreach (['operador_regional' => 4, 'administrador_regional' => 4, 'administrador_general' => 6] as $rol => $minimo) {
            $datos = ['name' => 'Cuenta de prueba', 'email' => $rol.'@example.org', 'rol' => $rol,
                'regional_id' => $regional->id, 'activo' => true];
            $corta = str_repeat('x', $minimo - 1);
            $valida = str_repeat('x', $minimo);
            $this->postJson($ruta, $datos + ['password' => $corta, 'password_confirmation' => $corta])
                ->assertUnprocessable()->assertJsonValidationErrors('password');
            $this->postJson($ruta, $datos + ['password' => $valida, 'password_confirmation' => $valida])
                ->assertCreated();
        }
    }

    public function test_solo_puede_dar_de_baja_al_administrador_si_hay_reemplazo_activo(): void
    {
        $admin = User::factory()->create(['password' => 'ClaveDePrueba123']);
        $this->actingAs($admin, 'web');
        $ruta = '/api/v1/administracion/usuarios';
        $this->postJson($ruta.'/'.$admin->id.'/baja', ['password' => 'ClaveDePrueba123'])
            ->assertUnprocessable()->assertJsonValidationErrors('usuario');
        $this->assertNotSoftDeleted($admin);
        $id = $this->postJson($ruta, [
            'name' => 'Administración de reemplazo', 'email' => 'reemplazo@example.org',
            'rol' => 'administrador_general', 'activo' => true,
            'password' => 'ClaveNuevaDePrueba', 'password_confirmation' => 'ClaveNuevaDePrueba',
        ])->assertCreated()->json('data.id');
        $reemplazo = User::findOrFail($id);
        $this->assertTrue($reemplazo->esAdministradorGeneral());
        $this->postJson($ruta.'/'.$admin->id.'/baja', ['password' => 'ClaveDePrueba123'])
            ->assertOk()->assertJsonPath('data.sesion_finalizada', true);
        $this->assertSoftDeleted($admin);
        $this->assertNotSoftDeleted($reemplazo);
    }


    public function test_baja_individual_solo_afecta_la_cuenta_elegida(): void
    {
        $admin = User::factory()->create(['password' => 'ClaveDePrueba123']);
        $elegido = User::factory()->create(['rol' => 'operador_regional']);
        $otro = User::factory()->create(['rol' => 'administrador_regional']);
        $elegido->createToken('prueba');
        $otro->createToken('prueba');

        $this->actingAs($admin, 'web');
        $ruta = '/api/v1/administracion/usuarios/';
        $this->postJson($ruta.$elegido->id.'/baja', ['password' => 'incorrecta'])->assertUnprocessable();
        $this->assertNotSoftDeleted($elegido);
        $this->postJson($ruta.$admin->id.'/baja', ['password' => 'ClaveDePrueba123'])->assertUnprocessable();
        $this->postJson($ruta.$elegido->id.'/baja', ['password' => 'ClaveDePrueba123'])
            ->assertOk()->assertJsonPath('data.cantidad', 1);
        $this->assertSoftDeleted($elegido);
        $this->assertNotSoftDeleted($otro);
        $this->assertSame(0, $elegido->tokens()->count());
        $this->assertSame(1, $otro->tokens()->count());
    }


    public function test_baja_masiva_exige_password_y_conserva_el_historial(): void
    {
        $admin = User::factory()->create(['password' => 'ClaveDePrueba123']);
        $operador = User::factory()->create(['rol' => 'operador_regional']);
        $operador->createToken('prueba');
        $historial = \App\Models\HistorialCambio::create([
            'modelo' => 'titulo', 'registro_id' => 1, 'accion' => 'creado', 'usuario_id' => $operador->id,
        ]);
        $ruta = '/api/v1/administracion/usuarios/baja-masiva';
        $this->actingAs($operador, 'web')->postJson($ruta, ['password' => 'ClaveDePrueba123'])->assertForbidden();
        auth()->forgetGuards();
        $this->actingAs($admin, 'web')->postJson($ruta, ['password' => 'incorrecta'])->assertUnprocessable();
        $this->assertNotSoftDeleted($operador);
        $this->postJson($ruta, ['password' => 'ClaveDePrueba123'])->assertOk()->assertJsonPath('data.cantidad', 1);
        $this->assertSoftDeleted($operador);
        $this->assertNotSoftDeleted($admin);
        $this->assertSame(0, $operador->tokens()->count());
        $this->assertTrue($historial->usuario->is($operador));
    }


    public function test_operaciones_administrativas(): void
    {
        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $regional = Regional::firstOrFail();
        $saliente = User::factory()->create(['rol' => 'operador_regional', 'regional_id' => $regional->id]);
        $entrante = User::factory()->create(['rol' => 'operador_regional', 'regional_id' => Regional::create(['nombre' => 'Otra'])->id]);
        $saliente->createToken('prueba');
        $titulo = Titulo::create([
            'expediente' => 'EXP-PENDIENTE', 'beneficiario_id' => Beneficiario::create(['nombre' => 'Prueba regional'])->id,
            'municipio_id' => Municipio::create(['nombre' => 'Municipio de prueba'])->id,
        ]);
        $this->actingAs($saliente, 'web')->get('/admin/operaciones-regionales')->assertForbidden();
        $this->actingAs(User::factory()->create(), 'web')->get('/admin/operaciones-regionales')->assertOk();

        $pagina = \Livewire\Livewire::test(\App\Filament\Pages\OperacionesRegionales::class)
            ->call('verIndicador', $regional->id, 'recibidos')->assertSee($titulo->expediente)
            ->call('seleccionar', 'revision')->assertSee('Fecha de registro INA')
            ->call('verExpediente', $titulo->id)->assertSee('Prueba regional')
            ->call('seleccionar', 'relevo')
            ->set('saliente', $saliente->id)->set('entrante', $entrante->id)->call('relevar')->assertHasNoErrors();
        $this->assertFalse($saliente->fresh()->activo);
        $this->assertSame(0, $saliente->tokens()->count());
        $this->assertEquals($regional->id, $entrante->fresh()->regional_id);

        $pagina->call('seleccionar', 'cierres')->call('cerrarMes')->assertHasNoErrors();
        $cierre = \Illuminate\Support\Facades\DB::table('cierres_regionales')->first();
        $this->assertNotNull($cierre);
        $pagina->call('cerrarMes')->assertSee('Ya existe un cierre');
        $this->assertDatabaseCount('cierres_regionales', 1);
        $pagina->call('descargarCierre', $cierre->id)->assertFileDownloaded();
    }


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
