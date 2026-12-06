<?php

namespace Tests\Feature;

use App\Models\Beneficiario;
use App\Models\Municipio;
use App\Models\Regional;
use App\Models\Titulo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class InventarioExcelTest extends TestCase
{
    use RefreshDatabase;

    public function test_regional_y_consolidado_exportan_solo_los_titulos_autorizados(): void
    {
        $sede = Regional::create(['nombre' => 'Atlántida']);
        $otra = Regional::create(['nombre' => 'Colón']);
        $municipio = Municipio::create(['nombre' => 'Municipio de prueba']);
        foreach ([$sede, $otra] as $regional) {
            $persona = new Beneficiario(['nombre' => '=1+1', 'identidad' => '001002003']);
            $persona->regional_id = $regional->id;
            $persona->save();

            $titulo = new Titulo([
                'expediente' => 'EXP-'.$regional->id, 'beneficiario_id' => $persona->id,
                'municipio_id' => $municipio->id, 'valor_tierra' => 200, 'gastos_admon' => 0,
            ]);
            $titulo->regional_id = $regional->id;
            $titulo->save();
        }

        $admin = User::factory()->create();
        $operador = User::factory()->create(['rol' => 'operador_regional', 'regional_id' => $sede->id]);
        Sanctum::actingAs($operador);
        $this->getJson('/api/v1/administracion/consulta/consolidado')->assertForbidden();
        $this->getJson('/api/v1/inventario/excel?consolidado=1')->assertForbidden();
        $regional = $this->get('/api/v1/inventario/excel')->assertOk()->assertDownload('INA-inventario-regional.xlsx');
        $libro = IOFactory::load($regional->baseResponse->getFile()->getPathname());
        $this->assertSame([
            'INVENTARIO', 'Invent EACP', 'Hoja1', 'BALANCE', 'Titulos Nuevos', 'TIT.RECIB Y ENTREG', 'MORA',
            'RESUMEN', 'Tit Entregados', 'TIT PAGADOS NO ENTREG', 'LIBRO DIARIO',
            'EMPRESAS AL DIA CON LOS PAGOS', 'TITULOS EN TEGUS', 'Hoja4',
        ], $libro->getSheetNames());
        $this->assertSame('hidden', $libro->getSheetByName('Hoja1')->getSheetState());
        $this->assertSame('NUMERO', $libro->getSheetByName('LIBRO DIARIO')->getCell('C4')->getValue());
        $this->assertSame('EXP-'.$sede->id, $libro->getSheetByName('Titulos Nuevos')->getCell('C10')->getValue());
        $this->assertSame(1, $libro->getSheetByName('BALANCE')->getCell('C11')->getValue());
        $this->assertSame(1, $libro->getSheetByName('TIT.RECIB Y ENTREG')->getCell('S21')->getValue());
        $resumen = $libro->getSheetByName('TIT.RECIB Y ENTREG');
        foreach (['C6:I6', 'K6:Q6', 'S6:T6', 'C24:I24', 'K24:Q24', 'S24:T24'] as $rango) {
            $this->assertContains($rango, $resumen->getMergeCells());
        }
        $this->assertSame('center', $resumen->getStyle('K24')->getAlignment()->getHorizontal());

        $this->assertContains('B5:K5', $libro->getSheetByName('BALANCE')->getMergeCells());
        $this->assertSame('B7', $libro->getSheetByName('Tit Entregados')->getFreezePane());
        $pagados = $libro->getSheetByName('TIT PAGADOS NO ENTREG');
        $this->assertSame('Expediente', $pagados->getCell('C3')->getValue());
        $this->assertSame('A4', $pagados->getFreezePane());

        $hoja = $libro->getSheetByName('INVENTARIO');
        $this->assertSame('EXP-'.$sede->id, $hoja->getCell('C10')->getValue());
        $this->assertSame('001002003', $hoja->getCell('D10')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $hoja->getCell('B10')->getDataType());
        $zip = new \ZipArchive();
        $zip->open($regional->baseResponse->getFile()->getPathname());
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertMatchesRegularExpression('/<c r="K10"(?: s="\d+")?(?: t="n")?><v>0(?:\.0+)?<\/v><\/c>/', $xml);
        $this->assertSame(0.0, (float) $hoja->getCell('K10')->getValue());
        $this->assertSame(11, $hoja->getHighestDataRow());
        $this->assertSame('TOTAL', $hoja->getCell('B11')->getValue());
        $this->assertSame(200.0, $hoja->getCell('L11')->getValue());
        $this->assertSame('FFFF00', $hoja->getStyle('B11')->getFill()->getStartColor()->getRGB());

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/administracion/consulta/consolidado')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.regional_nombre', $sede->nombre);
        $consolidado = $this->get('/api/v1/administracion/consulta/inventario/excel?consolidado=1')
            ->assertOk()->assertDownload('INA-inventario-consolidado.xlsx');
        $libroConsolidado = IOFactory::load($consolidado->baseResponse->getFile()->getPathname());
        $this->assertCount(2 + 14 * Regional::count(), $libroConsolidado->getSheetNames());
        $this->assertContains(['R'.$sede->id, 'Atlántida'], $libroConsolidado->getSheetByName('REGIONALES')->toArray());
        foreach ([$sede, $otra] as $regional) {
            $prefijo = 'R'.$regional->id.' ';
            $this->assertSame('EXP-'.$regional->id, $libroConsolidado->getSheetByName($prefijo.'INVENTARIO')->getCell('C10')->getValue());
            $this->assertSame(1, $libroConsolidado->getSheetByName($prefijo.'BALANCE')->getCell('C11')->getValue());
            $this->assertContains('K24:Q24', $libroConsolidado->getSheetByName($prefijo.'TIT.RECIB Y ENTREG')->getMergeCells());
            $this->assertSame('NUMERO', $libroConsolidado->getSheetByName($prefijo.'LIBRO DIARIO')->getCell('C4')->getValue());
        }
        $hoja = $libroConsolidado->getSheetByName('INVENTARIO');
        $this->assertSame('REGIONAL DE: ATLÁNTIDA', $hoja->getCell('C5')->getValue());
        $this->assertSame('EXP-'.$sede->id, $hoja->getCell('C10')->getValue());
        $this->assertSame('REGIONAL DE: COLÓN', $hoja->getCell('C20')->getValue());
        $this->assertSame('EXP-'.$otra->id, $hoja->getCell('C25')->getValue());
        $this->assertSame('Fecha de alta', $hoja->getCell('AA24')->getValue());
        $this->assertSame('dd/mm/yyyy', $hoja->getStyle('AA25')->getNumberFormat()->getFormatCode());
    }
}
