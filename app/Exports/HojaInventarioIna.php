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
        private readonly bool $consolidado = false,
    ) {}

    public function title(): string
    {
        return $this->nombre;
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $this->renderizar($event->sheet->getDelegate());
        }];
    }

    public function renderizar(Worksheet $hoja): void
    {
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
            $this->formatearInventario($hoja, $this->filas, $this->estructura['inicio'] - 2);

            return;
        }

        $inicio = $this->estructura['inicio'];
        $ultima = $inicio - 1;
        $filasBalance = [];
        foreach ($this->filas as $indice => $fila) {
            $numero = $inicio + $indice;
            foreach ($fila as $columna => $valor) {
                if ($valor !== null) {
                    $this->escribir($hoja, [$columna + 1, $numero], $valor);
                }
            }
            $ultima = max($ultima, $numero);
            if ($this->nombre === 'BALANCE') {
                $filasBalance[$numero] = $fila[1] ?? null;
            }
        }

        if ($ultima >= $inicio) {
            $this->estilo($hoja, 'datos', $inicio, $ultima);
            foreach ($this->estructura['alto'] as $fila => $alto) {
                if ($fila >= $inicio && $fila <= $ultima) {
                    $this->estilo($hoja, $fila, $fila, $fila);
                }
            }
        }

        $this->pulirTabla($hoja, $inicio, $ultima, $filasBalance);
        $this->formatoCalculoMora($hoja, $inicio, $ultima);

        if ($this->nombre === 'Hoja1') {
            $hoja->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        }
    }

    private function pulirTabla(Worksheet $hoja, int $inicio, int $ultima, array $filasBalance): void
    {
        if ($this->nombre === 'MORA') {
            foreach ([3 => 22, 4 => 36, 5 => 24, 6 => 21] as $fila => $altura) {
                $hoja->mergeCells("B{$fila}:G{$fila}");
                $hoja->getRowDimension($fila)->setRowHeight($altura);
            }
            $hoja->getStyle('B3:G6')->getAlignment()->setHorizontal('center')->setVertical('center')->setWrapText(true);
            $hoja->getStyle('B3:G6')->getFont()->setName('Arial')->setBold(true)->setSize(12);
            $hoja->getStyle('B3:G6')->getFont()->getColor()->setRGB('000000');
            $hoja->getStyle('B4')->getFont()->setSize(18);
            foreach ([9, 19] as $fila) {
                $this->relleno($hoja, "B{$fila}:G{$fila}", 'FCE9D9');
                $hoja->getStyle("B{$fila}:G{$fila}")->getFont()->getColor()->setRGB('000000');
            }
            foreach ([15, 25] as $fila) {
                $this->relleno($hoja, "B{$fila}:G{$fila}", 'D7EBEF');
                $hoja->getStyle("B{$fila}:G{$fila}")->getFont()->setBold(true)->getColor()->setRGB('000000');
            }
            $hoja->getStyle('F20:F24')->getFont()->getColor()->setRGB('000000');
            foreach (['F9:F15', 'F19', 'F25'] as $rango) {
                $hoja->getStyle($rango)->getFont()->getColor()->setRGB('FF0000');
            }
            $hoja->getStyle('G10:G15')->getNumberFormat()->setFormatCode('0%');
            $hoja->getStyle('G20:G25')->getNumberFormat()->setFormatCode('0%');

            return;
        }

        if ($this->nombre === 'TIT.RECIB Y ENTREG') {
            foreach (['B1:T1', 'B3:T3', 'B4:T4', 'B5:T5', 'B23:T23'] as $rango) {
                $hoja->mergeCells($rango);
                $hoja->getStyle($rango)->getAlignment()->setHorizontal('left')->setWrapText(true);
            }
            foreach ([6, 24] as $fila) {
                foreach (["C{$fila}:I{$fila}", "K{$fila}:Q{$fila}", "S{$fila}:T{$fila}"] as $rango) {
                    $hoja->mergeCells($rango);
                    $hoja->getStyle($rango)->getAlignment()->setHorizontal('center')->setVertical('center');
                }
            }

            return;
        }

        $rango = match ($this->nombre) {
            'BALANCE' => 'B4:K',
            'Tit Entregados' => 'B5:P',
            'TIT PAGADOS NO ENTREG' => 'A1:Z',
            default => null,
        };
        if ($rango === null) {
            return;
        }

        $hoja->setShowGridlines(false);
        $hoja->getStyle($rango.max($inicio - 1, $ultima))->getFont()->setSize(11);
        if ($this->nombre === 'BALANCE') {
            $hoja->mergeCells('B4:K4')->mergeCells('B5:K5')->mergeCells('B6:K6');
            $hoja->mergeCells('D8:F8')->mergeCells('G8:J8');
            $hoja->getStyle('B4:K9')->getAlignment()->setWrapText(true)->setHorizontal('center');
            $hoja->getRowDimension(5)->setRowHeight(30);
            $hoja->getRowDimension(9)->setRowHeight(30);
            $hoja->getColumnDimension('B')->setWidth(29);
            $hoja->getColumnDimension('I')->setWidth(19);
            foreach ($filasBalance as $fila => $etiqueta) {
                if ($etiqueta === 'MAYORES DE 5 HAS. POR MUNICIPIO') {
                    $hoja->mergeCells("B{$fila}:G{$fila}");
                    $hoja->getStyle("B{$fila}:G".($fila + 1))->getFont()->setBold(true);
                    $this->relleno($hoja, "B{$fila}:G".($fila + 1), 'FFCC99');
                    $hoja->getRowDimension($fila)->setRowHeight(24);
                    $hoja->getStyle('H'.$fila.':K'.$ultima)->getBorders()->getAllBorders()->setBorderStyle('none');
                    $hoja->getStyle('E'.($fila + 2).':G'.$ultima)->getNumberFormat()->setFormatCode('#,##0.00');
                }
                if ($etiqueta === 'TOTAL') {
                    $fin = $hoja->getCell('K'.$fila)->getValue() !== null ? 'K' : 'G';
                    $this->relleno($hoja, "B{$fila}:{$fin}{$fila}", 'CCCCFF');
                    $hoja->getStyle("B{$fila}:{$fin}{$fila}")->getFont()->setBold(true);
                }
            }

            return;
        }

        if ($this->nombre === 'Tit Entregados') {
            $hoja->mergeCells('B3:P3')->setCellValue('B3', 'TÍTULOS ENTREGADOS');
            $hoja->getStyle('B3')->getFont()->setBold(true)->setSize(14);
            $hoja->getStyle('B5:P6')->getAlignment()->setWrapText(true);
            $hoja->getColumnDimension('J')->setWidth(14);
            $hoja->getColumnDimension('M')->setWidth(15);
            $hoja->freezePane('B7');
        } else {
            $hoja->mergeCells('A1:Z1')->setCellValue('A1', 'TÍTULOS PAGADOS NO ENTREGADOS');
            $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $hoja->getStyle('A3:Z3')->getAlignment()->setWrapText(true);
            $hoja->getRowDimension(3)->setRowHeight(33);
            $this->relleno($hoja, 'A3:Z3', 'DCEBE2');
            $hoja->getStyle('A3:Z3')->getFont()->setBold(true);
            $hoja->freezePane('A4');
            if ($ultima >= $inicio) {
                $this->relleno($hoja, "C{$inicio}:C{$ultima}", 'FFF2CC');
            }
        }

        if ($ultima >= $inicio) {
            $area = $this->nombre === 'Tit Entregados' ? 'J' : 'G';
            $fechas = $this->nombre === 'Tit Entregados' ? ['K', 'M'] : ['H', 'I', 'M', 'T', 'X'];
            $hoja->getStyle("{$area}{$inicio}:{$area}{$ultima}")->getNumberFormat()->setFormatCode('0.######');
            foreach ($fechas as $columna) {
                $hoja->getStyle("{$columna}{$inicio}:{$columna}{$ultima}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            }
        }
    }

    private function relleno(Worksheet $hoja, string $rango, string $color): void
    {
        $hoja->getStyle($rango)->getFill()->setFillType('solid')->getStartColor()->setRGB($color);
    }


    private function formatearInventario(Worksheet $hoja, iterable $filas, int $fila): int
    {
        foreach (collect($filas)->groupBy(fn (array $datos) => $datos[4])->sortKeys() as $municipio) {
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
            $this->formatoCalculoMora($hoja, $primera, $total);
            if ($this->consolidado) {
                $hoja->getStyle("AA{$primera}:AA".($total - 1))->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                $hoja->getStyle('AA'.$segunda)->getFont()->setBold(true);
            }
            $fila = $total + 5;
        }

        return $fila;
    }

    private function formatoCalculoMora(Worksheet $hoja, int $inicio, int $fin): void
    {
        if ($fin < $inicio) {
            return;
        }

        $columnas = match ($this->nombre) {
            'INVENTARIO', 'RESUMEN', 'TITULOS EN TEGUS', 'TIT PAGADOS NO ENTREG' => ['M', 'N', 'O', 'Q'],
            'Invent EACP' => ['U', 'V', 'W', 'Y'],
            default => [],
        };
        foreach ($columnas as $indice => $columna) {
            $hoja->getStyle("{$columna}{$inicio}:{$columna}{$fin}")->getNumberFormat()
                ->setFormatCode(['dd/mm/yyyy', '0', '0.########', '#,##0.00'][$indice]);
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
