<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdministradoraSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected bool $autenticado = false;

    private function administradora(): User
    {
        return User::factory()->create(['email' => 'admin@ina.hn', 'password' => 'Clave.1234']);
    }

    private function entrar(string $password = 'Clave.1234'): string
    {
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'admin@ina.hn', 'password' => $password])
            ->assertOk()->json('data.token');

        // Cada petición debe resolver el usuario desde cero con su propio token.
        app('auth')->forgetGuards();

        return $token;
    }

    public function test_login_correcto_devuelve_token_y_el_token_abre_las_rutas(): void
    {
        $this->administradora();

        $r = $this->postJson('/api/v1/auth/login', ['email' => 'admin@ina.hn', 'password' => 'Clave.1234'])
            ->assertOk()
            ->assertJsonPath('data.tipo', 'Bearer')
            ->assertJsonPath('data.usuario.email', 'admin@ina.hn');

        app('auth')->forgetGuards();

        $this->withToken($r->json('data.token'))->getJson('/api/v1/municipios')->assertOk();
        $this->withToken($r->json('data.token'))->getJson('/api/v1/auth/me')
            ->assertOk()->assertJsonPath('data.email', 'admin@ina.hn');
    }

    public function test_login_con_datos_incorrectos_no_entra(): void
    {
        $this->administradora();

        $this->postJson('/api/v1/auth/login', ['email' => 'admin@ina.hn', 'password' => 'mala'])
            ->assertStatus(401)->assertJsonPath('message', 'Usuario o contraseña incorrectos.');
        $this->postJson('/api/v1/auth/login', ['email' => 'otro@ina.hn', 'password' => 'Clave.1234'])
            ->assertStatus(401);
        $this->postJson('/api/v1/auth/login', [])->assertStatus(422);
    }

    public function test_token_caduca_despues_de_una_hora(): void
    {
        $this->administradora();
        $token = $this->entrar();

        $this->travel(61)->minutes();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_actividad_renueva_el_token_vigente(): void
    {
        $this->administradora();
        $token = $this->entrar();

        $this->travel(55)->minutes();
        $this->withToken($token)->postJson('/api/v1/auth/renovar')->assertOk();

        $this->travel(10)->minutes();
        app('auth')->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $this->travel(51)->minutes();
        app('auth')->forgetGuards();
        $this->withToken($token)->postJson('/api/v1/auth/renovar')->assertUnauthorized();
    }

    public function test_sin_token_las_rutas_de_la_api_responden_401(): void
    {
        foreach (['municipios', 'titulos', 'beneficiarios', 'ordenes-ingreso', 'mora', 'deuda/total', 'auth/me'] as $ruta) {
            $this->getJson("/api/v1/{$ruta}")->assertStatus(401);
        }

        $this->getJson('/api/v1/ping')->assertOk();
    }

    public function test_todas_las_rutas_de_la_api_estan_protegidas_menos_ping_y_login(): void
    {
        $publicas = ['api/v1/ping', 'api/v1/auth/login'];

        foreach (Route::getRoutes() as $ruta) {
            if (! str_starts_with($ruta->uri(), 'api/v1/') || in_array($ruta->uri(), $publicas, true)) {
                continue;
            }

            $this->assertContains('auth:sanctum', $ruta->gatherMiddleware(), "Falta proteger: {$ruta->uri()}");
        }
    }

    public function test_no_existe_registro_de_usuarios(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'Otra', 'email' => 'otra@ina.hn', 'password' => 'Clave.1234',
        ])->assertStatus(404);

        $this->assertSame(0, User::count());
    }

    public function test_logout_borra_el_token_y_ya_no_sirve(): void
    {
        $this->administradora();
        $token = $this->entrar();

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseCount('personal_access_tokens', 0);

        app('auth')->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_cambiar_password_exige_la_actual_y_cierra_las_otras_sesiones(): void
    {
        $this->administradora();
        $otra = $this->entrar();
        $actual = $this->entrar();

        $this->withToken($actual)->putJson('/api/v1/auth/password', [
            'password_actual' => 'equivocada', 'password' => 'Nueva.12345', 'password_confirmation' => 'Nueva.12345',
        ])->assertStatus(422)->assertJsonPath('message', 'La contraseña actual no es correcta.');

        app('auth')->forgetGuards();
        $this->withToken($actual)->putJson('/api/v1/auth/password', [
            'password_actual' => 'Clave.1234', 'password' => 'Nueva.12345', 'password_confirmation' => 'otra-cosa',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        app('auth')->forgetGuards();
        $this->withToken($actual)->putJson('/api/v1/auth/password', [
            'password_actual' => 'Clave.1234', 'password' => 'Clave.1234', 'password_confirmation' => 'Clave.1234',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        app('auth')->forgetGuards();
        $this->withToken($actual)->putJson('/api/v1/auth/password', [
            'password_actual' => 'Clave.1234', 'password' => 'Nueva.12345', 'password_confirmation' => 'Nueva.12345',
        ])->assertOk();

        // Se queda solo la sesión desde la que se cambió.
        $this->assertDatabaseCount('personal_access_tokens', 1);

        app('auth')->forgetGuards();
        $this->withToken($otra)->getJson('/api/v1/auth/me')->assertStatus(401);

        app('auth')->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => 'admin@ina.hn', 'password' => 'Clave.1234'])->assertStatus(401);
        $this->postJson('/api/v1/auth/login', ['email' => 'admin@ina.hn', 'password' => 'Nueva.12345'])->assertOk();
    }

    public function test_el_seeder_crea_una_sola_administradora(): void
    {
        $this->seed(AdministradoraSeeder::class);
        $this->seed(AdministradoraSeeder::class);

        $this->assertSame(1, User::count());
        $this->postJson('/api/v1/auth/login', ['email' => 'admin@ina.hn', 'password' => 'Cambiar.2026'])->assertOk();
    }

    public function test_los_mensajes_de_validacion_salen_en_espanol(): void
    {
        $r = $this->postJson('/api/v1/auth/login', ['email' => 'no-es-correo', 'password' => 'x'])->assertStatus(422);

        $this->assertStringContainsString('correo', mb_strtolower($r->json('errors.email.0')));
        $this->assertStringNotContainsString('must be', $r->json('errors.email.0'));
    }
}
