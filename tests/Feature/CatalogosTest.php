<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\TipoTitulo;
use App\Models\Titulo;
use Database\Seeders\CatalogosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogosTest extends TestCase
{
    use RefreshDatabase;

    private function titulo(array $extra = []): Titulo
    {
        $ben = Beneficiario::create(['nombre' => 'Juan Pérez', 'identidad' => uniqid(), 'telefono' => '9999-0000']);

        return Titulo::create($extra + [
                'expediente' => 'EXP-'.uniqid(),
                'beneficiario_id' => $ben->id,
                'municipio_id' => Municipio::firstOrCreate(['nombre' => 'La Ceiba'])->id,
                'area_has' => 2,
                'valor_tierra' => 1000,
                'gastos_admon' => 200,
            ]);
    }

    private function crear(string $catalogo, array $datos, int $esperado = 201): array
    {
        return $this->postJson("/api/v1/catalogos/{$catalogo}", $datos)->assertStatus($esperado)->json();
    }

    public function test_los_8_municipios_vienen_cargados_y_se_listan_con_sus_titulos(): void
    {
        $this->seed(CatalogosSeeder::class);
        $this->titulo();

        $data = $this->getJson('/api/v1/catalogos/municipios')->assertOk()->json('data');

        $this->assertCount(8, $data);
        $this->assertSame(1, collect($data)->firstWhere('nombre', 'La Ceiba')['titulos']);
        $this->assertSame(0, collect($data)->firstWhere('nombre', 'Tela')['titulos']);
    }

    public function test_se_crea_edita_y_elimina_un_tipo_de_titulo(): void
    {
        $id = $this->crear('tipos-titulo', ['nombre' => '  Mayor   de 5 Has '])['data']['id'];

        $this->assertDatabaseHas('tipos_titulo', ['id' => $id, 'nombre' => 'Mayor de 5 Has']);

        $this->putJson("/api/v1/catalogos/tipos-titulo/{$id}", ['nombre' => 'Mayor de 5 hectáreas'])
            ->assertOk()->assertJsonPath('data.nombre', 'Mayor de 5 hectáreas');

        $this->deleteJson("/api/v1/catalogos/tipos-titulo/{$id}")->assertOk();
        $this->assertDatabaseMissing('tipos_titulo', ['id' => $id]);
    }

    public function test_no_se_repiten_nombres_pero_si_una_aldea_en_otro_municipio(): void
    {
        $ceiba = Municipio::create(['nombre' => 'La Ceiba']);
        $tela = Municipio::create(['nombre' => 'Tela']);

        $this->crear('aldeas', ['nombre' => 'El Pital', 'municipio_id' => $ceiba->id]);

        $this->crear('aldeas', ['nombre' => 'El Pital', 'municipio_id' => $ceiba->id], 422);
        $this->crear('aldeas', ['nombre' => 'El Pital', 'municipio_id' => $tela->id]);
        $this->crear('tipos-titulo', ['nombre' => 'Gratuito']);
        $this->crear('tipos-titulo', ['nombre' => 'Gratuito'], 422);
        $this->crear('aldeas', ['nombre' => 'Sin municipio'], 422);
        $this->crear('ubicaciones-fisicas', ['nombre' => ''], 422);
    }

    public function test_las_aldeas_se_listan_con_su_municipio_y_se_filtran(): void
    {
        $ceiba = Municipio::create(['nombre' => 'La Ceiba']);
        $tela = Municipio::create(['nombre' => 'Tela']);
        $this->crear('aldeas', ['nombre' => 'El Pital', 'municipio_id' => $ceiba->id]);
        $this->crear('aldeas', ['nombre' => 'Lancetilla', 'municipio_id' => $tela->id]);

        $todas = $this->getJson('/api/v1/catalogos/aldeas')->assertOk()->json('data');
        $this->assertCount(2, $todas);
        $this->assertSame('Tela', collect($todas)->firstWhere('nombre', 'Lancetilla')['municipio']);

        $this->getJson("/api/v1/catalogos/aldeas?municipio_id={$tela->id}")->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/catalogos/aldeas?buscar=pit')->assertJsonCount(1, 'data');
    }

    public function test_lo_que_usa_un_titulo_no_se_puede_eliminar(): void
    {
        $tipo = TipoTitulo::create(['nombre' => 'Gratuito']);
        $ubicacion = $this->crear('ubicaciones-fisicas', ['nombre' => 'Estante A'])['data']['id'];
        $titulo = $this->titulo(['tipo_titulo_id' => $tipo->id, 'ubicacion_fisica' => 'Estante A', 'aldea' => 'El Pital']);
        $aldea = $this->crear('aldeas', ['nombre' => 'El Pital', 'municipio_id' => $titulo->municipio_id])['data']['id'];

        $this->deleteJson("/api/v1/catalogos/municipios/{$titulo->municipio_id}")->assertStatus(409);
        $this->deleteJson("/api/v1/catalogos/tipos-titulo/{$tipo->id}")->assertStatus(409);
        $this->deleteJson("/api/v1/catalogos/ubicaciones-fisicas/{$ubicacion}")->assertStatus(409);
        $this->deleteJson("/api/v1/catalogos/aldeas/{$aldea}")->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar: lo usan 1 título(s).');

        // Si el título se anula y se elimina, sigue contando: la llave existe en la base de datos.
        $titulo->delete();
        $this->deleteJson("/api/v1/catalogos/tipos-titulo/{$tipo->id}")->assertStatus(409);
    }

    public function test_un_municipio_con_aldeas_no_se_elimina(): void
    {
        $vacio = Municipio::create(['nombre' => 'Arizona']);
        $conAldeas = Municipio::create(['nombre' => 'Esparta']);
        $this->crear('aldeas', ['nombre' => 'La Unión', 'municipio_id' => $conAldeas->id]);

        $this->deleteJson("/api/v1/catalogos/municipios/{$conAldeas->id}")->assertStatus(409)
            ->assertJsonPath('message', 'No se puede eliminar: el municipio tiene aldeas registradas.');
        $this->deleteJson("/api/v1/catalogos/municipios/{$vacio->id}")->assertOk();
    }

    public function test_renombrar_una_ubicacion_o_aldea_actualiza_el_texto_de_los_titulos(): void
    {
        $ubicacion = $this->crear('ubicaciones-fisicas', ['nombre' => 'Estante A'])['data']['id'];
        $titulo = $this->titulo(['ubicacion_fisica' => 'Estante A', 'aldea' => 'El Pital']);
        $otro = $this->titulo(['ubicacion_fisica' => 'Estante B']);
        $aldea = $this->crear('aldeas', ['nombre' => 'El Pital', 'municipio_id' => $titulo->municipio_id])['data']['id'];

        $this->putJson("/api/v1/catalogos/ubicaciones-fisicas/{$ubicacion}", ['nombre' => 'Archivo 1'])->assertOk();
        $this->putJson("/api/v1/catalogos/aldeas/{$aldea}", ['nombre' => 'El Pital Norte', 'municipio_id' => $titulo->municipio_id])->assertOk();

        $this->assertSame('Archivo 1', $titulo->fresh()->ubicacion_fisica);
        $this->assertSame('El Pital Norte', $titulo->fresh()->aldea);
        $this->assertSame('Estante B', $otro->fresh()->ubicacion_fisica);
    }

    public function test_no_se_cambia_el_municipio_de_una_aldea_que_usan_titulos(): void
    {
        $tela = Municipio::create(['nombre' => 'Tela']);
        $titulo = $this->titulo(['aldea' => 'El Pital']);
        $aldea = $this->crear('aldeas', ['nombre' => 'El Pital', 'municipio_id' => $titulo->municipio_id])['data']['id'];

        $this->putJson("/api/v1/catalogos/aldeas/{$aldea}", ['nombre' => 'El Pital', 'municipio_id' => $tela->id])
            ->assertStatus(409);

        $sinUso = $this->crear('aldeas', ['nombre' => 'Libre', 'municipio_id' => $titulo->municipio_id])['data']['id'];
        $this->putJson("/api/v1/catalogos/aldeas/{$sinUso}", ['nombre' => 'Libre', 'municipio_id' => $tela->id])->assertOk();
    }

    public function test_las_formas_de_pago_son_fijas(): void
    {
        $data = $this->getJson('/api/v1/catalogos/formas-pago')->assertOk()->json('data');

        $this->assertSame(['contado', 'credito'], array_column($data['formas_pago'], 'clave'));
        $this->assertContains('anual', array_column($data['tipos_cuota'], 'clave'));
    }

    public function test_un_catalogo_que_no_existe_da_404(): void
    {
        $this->getJson('/api/v1/catalogos/colores')->assertStatus(404);
        $this->postJson('/api/v1/catalogos/colores', ['nombre' => 'Rojo'])->assertStatus(404);
        $this->putJson('/api/v1/catalogos/municipios/999', ['nombre' => 'X'])->assertStatus(404);
    }
}