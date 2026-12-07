<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;

/**
 * Lee una hoja de un libro de Excel y la devuelve como arreglo de filas (la fila 1 del Excel es el índice 0).
 * Usa PhpSpreadsheet, que viene con maatwebsite/excel. Las fórmulas se devuelven ya calculadas
 * y las fechas como número de serie de Excel (el servicio de importación sabe convertirlas).
 */
class LectorExcel
{
    public static function disponible(): bool
    {
        return class_exists(IOFactory::class);
    }

    /** @return array<int, string> nombres de las hojas del libro */
    public function hojas(string $ruta): array
    {
        return $this->abrir($ruta)->getSheetNames();
    }

    /**
     * @return array{0: array<int, array<int, mixed>>, 1: string} filas y nombre real de la hoja
     *
     * @throws RuntimeException si el archivo no se puede abrir o la hoja no existe
     */
    public function leerHoja(string $ruta, string $hoja): array
    {
        $libro = $this->abrir($ruta);

        $nombre = collect($libro->getSheetNames())
            ->first(fn ($n) => mb_strtoupper(trim($n)) === mb_strtoupper(trim($hoja)));

        if ($nombre === null) {
            throw new RuntimeException("El libro no tiene una hoja llamada «{$hoja}». Hojas encontradas: ".implode(', ', $libro->getSheetNames()).'.');
        }

        $filas = $libro->getSheetByName($nombre)->toArray(null, true, false, false);

        $libro->disconnectWorksheets();

        return [$filas, $nombre];
    }

    public function complementosInventario(string $ruta): array
    {
        try {
            $libro = $this->abrir($ruta);
        } catch (RuntimeException $error) {
            if ($error->getCode() === 422) {
                throw $error;
            }

            return [];
        }

        try {
            $hojas = collect($libro->getAllSheets())->keyBy(fn ($hoja) => $this->nombreNormalizado($hoja->getTitle()));
            $leer = function (string $nombre) use ($hojas): array {
                $hoja = $hojas->get($nombre);
                if ($hoja === null) {
                    return [];
                }

                $filas = $hoja->toArray(null, false, false, false);
                foreach ($hoja->getCellCollection()->getCoordinates() as $coordenada) {
                    $celda = $hoja->getCell($coordenada);
                    if ($celda->isFormula()) {
                        $columna = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($celda->getColumn());
                        $filas[$celda->getRow() - 1][$columna - 1] = $celda->getOldCalculatedValue();
                    }
                }

                return $filas;
            };
            $gratuitos = [];
            $inventario = $hojas->get('INVENTARIO');
            $balance = $hojas->get('BALANCE');
            if ($inventario && $balance) {
                for ($fila = 10; $fila <= $balance->getHighestDataRow('D'); $fila++) {
                    $formula = (string) $balance->getCell('D'.$fila)->getValue();
                    if (! preg_match('/^=\s*\+?\s*\x27?INVENTARIO\x27?!\$?A\$?(\d+)$/i', $formula, $referencia)) {
                        continue;
                    }
                    $fin = (int) $referencia[1];
                    $cantidad = (int) $inventario->getCell('A'.$fin)->getCalculatedValue();
                    $inicio = $fin - $cantidad + 1;
                    if ($cantidad < 1 || $inicio < 10 || (int) $inventario->getCell('A'.$inicio)->getValue() !== 1) {
                        continue;
                    }
                    for ($i = $inicio; $i <= $fin; $i++) {
                        $gratuitos[] = $inventario->getCell('C'.$i)->getValue();
                    }
                }
            }

            return [
                'tegus' => $leer('TITULOS EN TEGUS'),
                'empresas' => $leer('INVENT EACP'),
                'empresas_al_dia' => $leer('EMPRESAS AL DIA CON LOS PAGOS'),
                'nuevos' => $leer('TITULOS NUEVOS'),
                'entregados' => $leer('TIT ENTREGADOS'),
                'pagados' => $leer('TIT PAGADOS NO ENTREG'),
                'resumen' => $leer('RESUMEN'),
                'hoja4' => $leer('HOJA4'),
                'libro_diario' => $leer('LIBRO DIARIO'),
                'resumen_mensual' => $leer('TIT.RECIB Y ENTREG'),
                'gratuitos' => $gratuitos,
            ];
        } finally {
            $libro->disconnectWorksheets();
        }
    }

    private function nombreNormalizado(string $nombre): string
    {
        return strtoupper(trim(\Illuminate\Support\Str::ascii($nombre)));
    }


    private function abrir(string $ruta)
    {
        if (! self::disponible()) {
            throw new RuntimeException('Falta instalar maatwebsite/excel en el servidor.');
        }

        try {
            $this->validarTamanoDescomprimido($ruta);
            $lector = IOFactory::createReaderForFile($ruta, ['Xls', 'Xlsx']);
            $hojas = $lector->listWorksheetInfo($ruta);
            $celdas = array_sum(array_map(fn (array $hoja) => $hoja['totalRows'] * $hoja['totalColumns'], $hojas));
            if (count($hojas) > 30 || $celdas > 2500000
                || array_filter($hojas, fn (array $hoja) => $hoja['totalRows'] > 15000 || $hoja['totalColumns'] > 512)) {
                throw new RuntimeException('El libro excede el límite de hojas, filas o celdas permitido.', 422);
            }
            $lector->setReadDataOnly(true);

            return $lector->load($ruta);
        } catch (\Throwable $error) {
            if ($error instanceof RuntimeException && $error->getCode() === 422) {
                throw $error;
            }
            throw new RuntimeException('No se pudo leer el archivo. Verifica que sea un libro de Excel (.xlsx o .xls) sin contraseña.');
        }
    }
    private function validarTamanoDescomprimido(string $ruta): void
    {
        $zip = new \ZipArchive;
        if ($zip->open($ruta, \ZipArchive::RDONLY) !== true) {
            return;
        }

        try {
            $bytes = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $bytes += $zip->statIndex($i)['size'];
            }
            if ($zip->numFiles > 1000 || $bytes > 32 * 1024 * 1024) {
                throw new RuntimeException('El tamaño descomprimido del Excel excede el límite permitido.', 422);
            }
        } finally {
            $zip->close();
        }
    }

}