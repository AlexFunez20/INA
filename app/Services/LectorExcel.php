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

    private function abrir(string $ruta)
    {
        if (! self::disponible()) {
            throw new RuntimeException('Falta instalar maatwebsite/excel en el servidor.');
        }

        try {
            $lector = IOFactory::createReaderForFile($ruta);
            $lector->setReadDataOnly(true);

            return $lector->load($ruta);
        } catch (\Throwable) {
            throw new RuntimeException('No se pudo leer el archivo. Verifica que sea un libro de Excel (.xlsx o .xls) sin contraseña.');
        }
    }
}