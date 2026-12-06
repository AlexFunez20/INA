<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class HojaInventarioIna implements WithEvents, WithTitle
{
    public function __construct(
        private readonly string $nombre,
        private readonly array $estructura,
        private readonly iterable $filas,
        private readonly array $encabezados,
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

            foreach ($this->estructura['cabeceras'] as $celda => [$valor, $fondo, $negrita]) {
                $this->escribir($hoja, $celda, $valor);
                $estilo = $hoja->getStyle($celda);
                $estilo->getFont()->setBold($negrita);
                if ($fondo) {
                    $estilo->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(substr($fondo, -6));
                }
            }

            foreach ($this->encabezados as $celda => $valor) {
                $this->escribir($hoja, $celda, $valor);
            }

            $colores = [
                'Invent EACP' => 'A84242', 'BALANCE' => '31869B', 'Titulos Nuevos' => 'E46C0A',
                'TIT.RECIB Y ENTREG' => 'FFFF00', 'MORA' => 'A84242', 'RESUMEN' => '60497A',
            ];
            if (isset($colores[$this->nombre])) {
                $hoja->getTabColor()->setRGB($colores[$this->nombre]);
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
                foreach ($this->estructura['formatos'] as $columna => $formato) {
                    $hoja->getStyle("{$columna}{$inicio}:{$columna}{$ultima}")->getNumberFormat()->setFormatCode($formato);
                }
            }

            if ($this->nombre === 'Hoja1') {
                $hoja->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
            }
        }];
    }

    private function formatearInventario(Worksheet $hoja): void
    {
        $hoja->getStyle('C4')->getFont()->setBold(true)->getColor()->setRGB('FF0000');
        $hoja->getStyle('C5')->getFont()->setBold(true)->getColor()->setRGB('0000FF');
        $hoja->getStyle('B6')->getFont()->setName('Courier New');
        $inicio = $this->estructura['inicio'];
        $fila = $inicio - 2;

        foreach (collect($this->filas)->groupBy(fn (array $datos) => $datos[4])->sortKeys() as $municipio) {
            foreach ($this->estructura['cabeceras'] as $celda => [$valor]) {
                if (preg_match('/^([A-Z]+)(8|9)$/', $celda, $partes)) {
                    $this->escribir($hoja, $partes[1].($fila + (int) $partes[2] - 8), $valor);
                }
            }

            $segunda = $fila + 1;
            $hoja->getStyle("A{$fila}:Z{$segunda}")->getFont()->setBold(true);
            $hoja->getStyle("A{$fila}:Z{$segunda}")->getAlignment()->setWrapText(true);
            $hoja->getRowDimension($fila)->setRowHeight(30);
            $hoja->getRowDimension($segunda)->setRowHeight(30);
            $this->fondo($hoja, "C{$fila}:C{$segunda}", 'A6A6A6');
            $this->fondo($hoja, "M{$fila}:Q{$fila}", 'FFFF00');
            $this->fondo($hoja, "Q{$segunda}", 'FCE9D9');
            $hoja->getStyle("M{$fila}:Q{$segunda}")->getFont()->getColor()->setRGB('0000FF');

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
            foreach ($this->estructura['formatos'] as $columna => $formato) {
                $hoja->getStyle("{$columna}{$primera}:{$columna}{$total}")->getNumberFormat()->setFormatCode($formato);
            }
            $ultima = $total - 1;
            $this->fondo($hoja, "C{$primera}:C{$ultima}", 'FFFF00');
            $this->fondo($hoja, "Q{$primera}:Q{$ultima}", 'FFFF00');
            $hoja->getStyle("Q{$primera}:Q{$ultima}")->getFont()->getColor()->setRGB('FF0000');
            $this->fondo($hoja, "A{$total}:Z{$total}", 'FFFF00');
            $hoja->getStyle("A{$total}:Z{$total}")->getFont()->setBold(true);
            $hoja->getStyle("A{$fila}:Z{$total}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            $fila = $total + 5;
        }
    }

    private function fondo(Worksheet $hoja, string $rango, string $color): void
    {
        $hoja->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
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
