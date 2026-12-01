<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\CuentasBancariasSeeder;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Req. 47: todos los mensajes que ve la usuaria están en español y con el mismo formato. */
class MensajesEspanolTest extends TestCase
{
    use RefreshDatabase;

    /** Frases en inglés que no deben aparecer en ninguna respuesta. */
    private const INGLES = '/\b(The|field|is required|must be|may not|has already|selected|Server Error|Unauthenticated|Not Found|Too Many|Method Not Allowed)\b/';

    private function sinIngles(string $texto): void
    {
        $this->assertDoesNotMatchRegularExpression(self::INGLES, $texto, "Hay texto en inglés: {$texto}");
    }

    /** Los mensajes de error no pueden mostrar nombres de campo técnicos como numero_recibo. */
    private function sinNombresTecnicos(string $texto): void
    {
        $this->assertDoesNotMatchRegularExpression('/\b[a-z]+_[a-z_]+\b/', $texto, "Hay un nombre de campo sin traducir: {$texto}");
    }

    private function mensajes(array $errores): array
    {
        return collect($errores)->flatten()->all();
    }

    public function test_ruta_inexistente_da_404_en_espanol(): void
    {
        $this->getJson('/api/v1/no-existe')
            ->assertNotFound()
            ->assertJson(['ok' => false, 'message' => 'Registro o ruta no encontrada.']);
    }

    public function test_registro_inexistente_da_404_en_espanol(): void
    {
        $this->getJson('/api/v1/titulos/99999')
            ->assertNotFound()
            ->assertJson(['ok' => false, 'message' => 'Registro o ruta no encontrada.']);
    }

    public function test_metodo_no_permitido_da_405_en_espanol(): void
    {
        $this->postJson('/api/v1/panel')
            ->assertStatus(405)
            ->assertJson(['ok' => false, 'message' => 'Método no permitido para esta ruta.']);
    }

    public function test_demasiados_intentos_de_login_da_429_en_espanol(): void
    {
        $this->autenticado = false;
        User::factory()->create(['email' => 'admin@ina.hn', 'password' => 'Clave.1234']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'admin@ina.hn', 'password' => 'mala'])->assertUnauthorized();
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'admin@ina.hn', 'password' => 'mala'])
            ->assertStatus(429)
            ->assertJson(['ok' => false, 'message' => 'Demasiados intentos. Espera un momento e inténtalo de nuevo.']);
    }

    public function test_un_error_inesperado_no_muestra_detalles_tecnicos(): void
    {
        config(['app.debug' => false]);

        Route::get('/api/v1/_prueba-error', fn () => throw new \RuntimeException('clave secreta de la base de datos'));

        $r = $this->getJson('/api/v1/_prueba-error')->assertStatus(500);

        $r->assertJson(['ok' => false, 'message' => 'Ocurrió un error en el servidor. Inténtalo de nuevo.']);
        $this->assertStringNotContainsString('secreta', $r->getContent());
    }

    public function test_login_incorrecto_y_sin_sesion_estan_en_espanol(): void
    {
        $this->autenticado = false;
        User::factory()->create(['email' => 'admin@ina.hn', 'password' => 'Clave.1234']);

        $this->postJson('/api/v1/auth/login', ['email' => 'admin@ina.hn', 'password' => 'mala'])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Usuario o contraseña incorrectos.');

        app('auth')->forgetGuards();

        $this->getJson('/api/v1/panel')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'No autenticado.');
    }

    public function test_errores_de_validacion_usan_el_mismo_formato_y_estan_en_espanol(): void
    {
        $r = $this->postJson('/api/v1/titulos', [])->assertStatus(422);

        $r->assertJsonPath('ok', false)->assertJsonPath('message', 'Los datos enviados no son válidos.');
        $r->assertJsonValidationErrors(['expediente', 'beneficiario_id', 'municipio_id']);
        $this->assertSame('El campo expediente es obligatorio.', $r->json('errors.expediente.0'));
        $this->assertSame('El campo beneficiario es obligatorio.', $r->json('errors.beneficiario_id.0'));
    }

    #[DataProvider('peticionesInvalidas')]
    public function test_ningun_mensaje_de_validacion_queda_en_ingles_ni_con_nombres_tecnicos(string $metodo, string $ruta, array $cuerpo): void
    {
        $this->seed(CuentasBancariasSeeder::class);

        $r = $this->json($metodo, $ruta, $cuerpo)->assertStatus(422);

        $mensajes = $this->mensajes($r->json('errors') ?? []);
        $this->assertNotEmpty($mensajes);

        foreach ($mensajes as $m) {
            $this->sinIngles($m);
            $this->sinNombresTecnicos($m);
        }
    }

    public static function peticionesInvalidas(): array
    {
        return [
            'beneficiario' => ['POST', '/api/v1/beneficiarios', ['rtn' => 'abc', 'sexo' => 'x', 'tipo' => 'y']],
            'titulo' => ['POST', '/api/v1/titulos', ['expediente' => '', 'area_has' => -1, 'fecha_emision' => 'ayer', 'ina_fecha' => 'x']],
            'envio ip' => ['POST', '/api/v1/ip/envios', ['fecha' => 'mañana', 'titulos' => [1, 1]]],
            'retorno ip' => ['POST', '/api/v1/ip/retornos', ['fecha' => '', 'titulos' => []]],
            'orden' => ['POST', '/api/v1/ordenes-ingreso', ['forma_pago' => 'credito', 'valor_tierra' => 'mucho']],
            'cuenta bancaria' => ['PUT', '/api/v1/cuentas-bancarias/1', ['numero_cuenta' => 'abc', 'banco' => str_repeat('a', 80)]],
            'aldea' => ['POST', '/api/v1/catalogos/aldeas', []],
            'importacion' => ['POST', '/api/v1/importaciones/inventario/confirmar', ['token' => 'no-es-uuid']],
            'importacion sin archivo' => ['POST', '/api/v1/importaciones/inventario/previsualizar', []],
            'contraseña' => ['PUT', '/api/v1/auth/password', ['password' => '123', 'password_confirmation' => '456']],
            'filtros de fecha' => ['GET', '/api/v1/libro-diario', ['desde' => 'hoy', 'estado' => 'otro', 'anio' => 0]],
            'mora' => ['GET', '/api/v1/saldos-corte', []],
            'historial' => ['GET', '/api/v1/historial', ['modelo' => 'x', 'accion' => 'y', 'per_page' => 'z']],
        ];
    }
}