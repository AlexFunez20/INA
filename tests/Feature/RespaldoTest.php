<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Services\RespaldoService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Req. 48: copias de seguridad periódicas de la base de datos. */
class RespaldoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function contenido(string $archivo): string
    {
        return gzdecode(file_get_contents(app(RespaldoService::class)->rutaCompleta($archivo)));
    }

    public function test_el_comando_crea_la_copia_con_estructura_y_datos(): void
    {
        Beneficiario::create(['nombre' => "María O'Brien", 'identidad' => '0101-1990-00001']);
        Municipio::firstOrCreate(['nombre' => 'La Ceiba']);

        $this->artisan('respaldo:crear')->assertExitCode(0);

        $copias = app(RespaldoService::class)->listar();
        $this->assertCount(1, $copias);
        $this->assertMatchesRegularExpression(RespaldoService::PATRON_ARCHIVO, $copias[0]['archivo']);

        $sql = $this->contenido($copias[0]['archivo']);

        $this->assertStringContainsString('CREATE TABLE', $sql);
        $this->assertStringContainsString('INSERT INTO `beneficiarios`', $sql);
        $this->assertStringContainsString("O''Brien", $sql);
        $this->assertStringContainsString('La Ceiba', $sql);
        $this->assertStringContainsString('-- Fin del respaldo', $sql);
    }

    public function test_no_copia_tablas_temporales_ni_tokens(): void
    {
        $this->artisan('respaldo:crear')->assertExitCode(0);

        $sql = $this->contenido(app(RespaldoService::class)->listar()[0]['archivo']);

        $this->assertStringNotContainsString('`personal_access_tokens`', $sql);
        $this->assertStringNotContainsString('`sessions`', $sql);
        $this->assertStringNotContainsString('`jobs`', $sql);
        $this->assertStringContainsString('`titulos`', $sql);
    }

    public function test_la_copia_se_puede_restaurar_en_una_base_vacia(): void
    {
        Beneficiario::create(['nombre' => 'Ana López', 'identidad' => '0101-1990-00002']);
        Beneficiario::create(['nombre' => 'Luis Pérez', 'identidad' => null]);

        $r = app(RespaldoService::class)->crear();
        $sql = $this->contenido($r['archivo']);

        $otra = new \PDO('sqlite::memory:');
        $otra->exec($sql);

        $filas = $otra->query('SELECT nombre, identidad FROM beneficiarios ORDER BY nombre')->fetchAll(\PDO::FETCH_ASSOC);

        $this->assertSame([
            ['nombre' => 'Ana López', 'identidad' => '0101-1990-00002'],
            ['nombre' => 'Luis Pérez', 'identidad' => null],
        ], $filas);
    }

    public function test_limpiar_borra_las_copias_viejas_y_conserva_la_mas_reciente(): void
    {
        config(['respaldos.retencion_dias' => 14]);

        $hoy = Carbon::now(config('respaldos.zona_horaria'));
        $disco = Storage::disk('local');

        foreach ([40, 30, 20, 5, 1] as $dias) {
            $disco->put('respaldos/respaldo_'.$hoy->copy()->subDays($dias)->format('Ymd_His').'.sql.gz', 'x');
        }
        $disco->put('respaldos/otro_archivo.txt', 'no es una copia');

        $borrados = app(RespaldoService::class)->limpiar();

        $this->assertCount(3, $borrados);
        $this->assertCount(2, app(RespaldoService::class)->listar());
        $this->assertTrue($disco->exists('respaldos/otro_archivo.txt'));
    }

    public function test_limpiar_no_borra_la_unica_copia_aunque_sea_vieja(): void
    {
        $vieja = Carbon::now(config('respaldos.zona_horaria'))->subDays(90)->format('Ymd_His');
        Storage::disk('local')->put("respaldos/respaldo_{$vieja}.sql.gz", 'x');

        $this->assertSame([], app(RespaldoService::class)->limpiar());
        $this->assertCount(1, app(RespaldoService::class)->listar());
    }

    public function test_el_comando_esta_programado_cada_dia(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('respaldo:crear')
            ->assertExitCode(0);
    }

    public function test_la_api_crea_y_lista_las_copias(): void
    {
        $this->postJson('/api/v1/respaldos')
            ->assertCreated()
            ->assertJsonPath('message', 'Copia de seguridad creada.')
            ->assertJsonStructure(['data' => ['archivo', 'fecha', 'tamano', 'tamano_bytes', 'tablas', 'filas']]);

        $r = $this->getJson('/api/v1/respaldos')->assertOk();

        $this->assertCount(1, $r->json('data.copias'));
        $this->assertSame(14, $r->json('data.retencion_dias'));
        $this->assertSame('02:00', $r->json('data.hora_automatica'));
    }

    public function test_la_api_descarga_una_copia(): void
    {
        $archivo = $this->postJson('/api/v1/respaldos')->json('data.archivo');

        $r = $this->get("/api/v1/respaldos/{$archivo}")->assertOk();

        $this->assertStringContainsString('attachment', $r->headers->get('content-disposition'));
        $this->assertStringContainsString('gzip', $r->headers->get('content-type'));
    }

    public function test_descargar_una_copia_inexistente_o_un_nombre_raro_da_404(): void
    {
        $this->getJson('/api/v1/respaldos/respaldo_20200101_000000.sql.gz')
            ->assertNotFound()
            ->assertJsonPath('ok', false);

        $this->getJson('/api/v1/respaldos/..%2F.env')->assertNotFound();
        $this->getJson('/api/v1/respaldos/passwd')->assertNotFound();
    }

    public function test_las_rutas_de_respaldo_exigen_sesion(): void
    {
        app('auth')->forgetGuards();

        $this->getJson('/api/v1/respaldos')->assertUnauthorized();
        $this->postJson('/api/v1/respaldos')->assertUnauthorized();
    }
}