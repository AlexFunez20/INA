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
use PhpOffice\PhpSpreadsheet\Shared\Date;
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
                'municipio_id' => $municipio->id, 'valor_tierra' => 200, 'gastos_admon' => $regional->is($otra) ? 35 : 0,
            ]);
            $titulo->regional_id = $regional->id;
            $titulo->fecha_incoado = '2025-01-01';
            $titulo->ina_fecha = $regional->is($sede) ? '2025-01-31' : null;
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
        $mora = $libro->getSheetByName('MORA');
        $this->assertSame('MORA POR ANTIGÜEDAD DE TÍTULOS DE PROPIEDAD', $mora->getCell('B4')->getValue());
        $this->assertSame('REGIONAL DE: ATLÁNTIDA', $mora->getCell('B5')->getValue());
        $this->assertContains('B6:G6', $mora->getMergeCells());

        $this->assertSame('000000', $mora->getStyle('B4')->getFont()->getColor()->getRGB());
        $this->assertSame('FCE9D9', $mora->getStyle('B9')->getFill()->getStartColor()->getRGB());
        $this->assertSame('D7EBEF', $mora->getStyle('B25')->getFill()->getStartColor()->getRGB());
        $this->assertSame('FF0000', $mora->getStyle('F25')->getFont()->getColor()->getRGB());

        $this->assertSame('De 1 a 5 años', $mora->getCell('B10')->getValue());
        $this->assertEquals([1, 200, 1, 200, 1], $mora->rangeToArray('C10:G10', null, false, false)[0]);
        $this->assertSame('100%', $mora->getCell('G10')->getFormattedValue());
        $this->assertEquals([0, 0, 0, 0, null], $mora->rangeToArray('C20:G20', null, false, false)[0]);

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
        $this->assertSame(now()->toDateString(), Date::excelToDateTimeObject($hoja->getCell('M10')->getValue())->format('Y-m-d'));
        $this->assertEquals(30, $hoja->getCell('N10')->getValue());
        $this->assertEqualsWithDelta(30 / 360, $hoja->getCell('O10')->getValue(), 0.0000001);
        $this->assertEquals(200, $hoja->getCell('Q10')->getValue());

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
        $this->assertSame($libro->getSheetNames(), $libroConsolidado->getSheetNames());
        $hoja = $libroConsolidado->getSheetByName('INVENTARIO');
        $inventario = array_column($hoja->toArray(), 2);
        $primera = array_search('REGIONAL DE: ATLÁNTIDA', $inventario, true);
        $segunda = array_search('REGIONAL DE: COLÓN', $inventario, true);
        $this->assertIsInt($primera);
        $this->assertIsInt($segunda);
        $this->assertGreaterThan($primera + 5, $segunda);
        $this->assertSame('EXP-'.$sede->id, $inventario[$primera + 5]);
        $this->assertSame('EXP-'.$otra->id, $inventario[$segunda + 5]);
        $this->assertSame('Fecha de alta', $hoja->getCell('AA'.($segunda + 5))->getValue());
        $this->assertSame('dd/mm/yyyy', $hoja->getStyle('AA'.($segunda + 6))->getNumberFormat()->getFormatCode());

        $this->assertNull($hoja->getCell('N'.($segunda + 6))->getValue());
        $this->assertNull($hoja->getCell('O'.($segunda + 6))->getValue());
        $this->assertEquals(235, $hoja->getCell('Q'.($segunda + 6))->getValue());

        foreach (['BALANCE', 'LIBRO DIARIO', 'TIT.RECIB Y ENTREG'] as $nombre) {
            $reporte = $libroConsolidado->getSheetByName($nombre);
            $titulos = array_column($reporte->toArray(), 0);
            $primera = array_search('REGIONAL DE: ATLÁNTIDA', $titulos, true);
            $segunda = array_search('REGIONAL DE: COLÓN', $titulos, true);
            $this->assertIsInt($primera);
            $this->assertIsInt($segunda);
            $this->assertGreaterThan($primera, $segunda);
        }
    }
}
