<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class HojaInventarioIna implements WithEvents, WithTitle
{
    public function __construct(
        private readonly string $nombre,
        private readonly array $estructura,
        private readonly iterable $filas,
        private readonly array $encabezados,
        private readonly array $estilos,
    ) {}

    public function title(): string
    {
        return $this->nombre;
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $hoja = $event->sheet->getDelegate();
            foreach ($this->estructura['anchos'] as $columna => $ancho) {
                $hoja->getColumnDimension($columna)->setWidth($ancho);
            }

            foreach ($this->estructura['cabeceras'] as $celda => [$valor]) {
                $this->escribir($hoja, $celda, $valor);
            }
            foreach ($this->encabezados as $celda => $valor) {
                $this->escribir($hoja, $celda, $valor);
            }
            foreach ($this->estructura['alto'] as $fila => $alto) {
                $hoja->getRowDimension($fila)->setRowHeight($alto);
                $this->estilo($hoja, $fila, $fila, $fila);
            }
            if ($this->estructura['pestania']) {
                $hoja->getTabColor()->setRGB($this->estructura['pestania']);
            }

            if (in_array($this->nombre, ['INVENTARIO', 'RESUMEN'], true)) {
                $this->formatearInventario($hoja);

                return;
            }

            $inicio = $this->estructura['inicio'];
            $ultima = $inicio - 1;
            foreach ($this->filas as $indice => $fila) {
                $numero = $inicio + $indice;
                foreach ($fila as $columna => $valor) {
                    if ($valor !== null) {
                        $this->escribir($hoja, [$columna + 1, $numero], $valor);
                    }
                }
                $ultima = max($ultima, $numero);
            }

            if ($ultima >= $inicio) {
                $this->estilo($hoja, 'datos', $inicio, $ultima);
                foreach ($this->estructura['alto'] as $fila => $alto) {
                    if ($fila >= $inicio && $fila <= $ultima) {
                        $this->estilo($hoja, $fila, $fila, $fila);
                    }
                }
            }

            if ($this->nombre === 'Hoja1') {
                $hoja->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
            }
        }];
    }

    private function formatearInventario(Worksheet $hoja): void
    {
        $inicio = $this->estructura['inicio'];
        $fila = $inicio - 2;

        foreach (collect($this->filas)->groupBy(fn (array $datos) => $datos[4])->sortKeys() as $municipio) {
            foreach ($this->estructura['cabeceras'] as $celda => [$valor]) {
                if (preg_match('/^([A-Z]+)(8|9)$/', $celda, $partes)) {
                    $this->escribir($hoja, $partes[1].($fila + (int) $partes[2] - 8), $valor);
                }
            }

            $segunda = $fila + 1;
            $this->estilo($hoja, 8, $fila, $fila);
            $this->estilo($hoja, 9, $segunda, $segunda);
            $hoja->getRowDimension($fila)->setRowHeight($this->estructura['alto'][8]);
            $hoja->getRowDimension($segunda)->setRowHeight($this->estructura['alto'][9]);

            $primera = $fila + 2;
            $total = $primera + $municipio->count();
            foreach ($municipio->values() as $indice => $datos) {
                foreach ($datos as $columna => $valor) {
                    if ($valor !== null) {
                        $this->escribir($hoja, [$columna + 1, $primera + $indice], $valor);
                    }
                }
            }
            $hoja->setCellValue('B'.$total, 'TOTAL');
            foreach (['G' => 6, 'J' => 9, 'K' => 10, 'L' => 11, 'Q' => 16] as $columna => $indice) {
                $hoja->setCellValue($columna.$total, $municipio->sum(fn ($datos) => $datos[$indice]));
            }
            $this->estilo($hoja, 'datos', $primera, $total - 1);
            $this->estilo($hoja, 'subtotal', $total, $total);
            $fila = $total + 5;
        }
    }

    private function estilo(Worksheet $hoja, string|int $modelo, int $inicio, int $fin): void
    {
        foreach ($this->estructura['estilos'][$modelo] ?? [] as $indice => $estilo) {
            $columna = Coordinate::stringFromColumnIndex($indice + 1);
            $hoja->getStyle("{$columna}{$inicio}:{$columna}{$fin}")->applyFromArray($this->estilos[$estilo], false);
        }
    }

    private function escribir(Worksheet $hoja, string|array $celda, mixed $valor): void
    {
        if (is_string($valor)) {
            $hoja->setCellValueExplicit($celda, $valor, DataType::TYPE_STRING);
        } else {
            $hoja->setCellValue($celda, $valor);
        }
    }
}
