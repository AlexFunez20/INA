<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class HojaConsolidadaIna implements WithEvents, WithTitle
{
    public function __construct(
        private readonly string $nombre,
        private readonly array $secciones,
    ) {}

    public function title(): string
    {
        return $this->nombre;
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $evento): void {
            $destino = $evento->sheet->getDelegate();
            $libro = $destino->getParent();
            if ($this->nombre === 'Hoja1') {
                $destino->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

                return;
            }

            $inicio = 1;
            foreach ($this->secciones as [$regional, $seccion]) {
                $temporal = new Worksheet($libro);
                $libro->addSheet($temporal);
                try {
                    $seccion->renderizar($temporal);
                    $fin = $temporal->getHighestRow();
                    if ($inicio === 1) {
                        foreach ($temporal->getColumnDimensions() as $columna => $dimension) {
                            $destino->getColumnDimension($columna)->setWidth($dimension->getWidth());
                        }
                        if ($temporal->isTabColorSet()) {
                            $destino->getTabColor()->setRGB($temporal->getTabColor()->getRGB());
                        }
                        $destino->setShowGridlines($temporal->getShowGridlines());
                    }

                    $inicioDatos = $inicio;
                    $esInventario = in_array($this->nombre, ['INVENTARIO', 'RESUMEN'], true);
                    if (! $esInventario && $this->nombre !== 'MORA') {
                        $destino->mergeCells("A{$inicio}:".$temporal->getHighestColumn().$inicio);
                        $destino->setCellValue("A{$inicio}", 'REGIONAL DE: '.mb_strtoupper($regional));
                        $destino->getStyle("A{$inicio}")->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('0000CC');
                        $destino->getRowDimension($inicio)->setRowHeight(23);
                        $inicioDatos++;
                    } elseif ($esInventario) {
                        foreach ([1, 3, 4, 5, 6] as $fila) {
                            $columna = $fila === 6 ? 'B' : 'C';
                            $temporal->mergeCells("{$columna}{$fila}:L{$fila}");
                            $temporal->getStyle($columna.$fila)->getAlignment()
                                ->setHorizontal($fila === 6 ? 'left' : 'center')->setVertical('center');
                        }
                    }

                    $this->copiarBloque($temporal, $destino, $inicioDatos - 1);
                    $inicio = $inicioDatos + $fin + 2;
                } finally {
                    $libro->removeSheetByIndex($libro->getIndex($temporal));
                }
            }
            $libro->setActiveSheetIndex(0);
        }];
    }

    private function copiarBloque(Worksheet $origen, Worksheet $destino, int $desplazamiento): void
    {
        $trasladar = static function (string $celda) use ($desplazamiento): string {
            [$columna, $fila] = Coordinate::coordinateFromString($celda);

            return $columna.((int) $fila + $desplazamiento);
        };

        foreach ($origen->getCellCollection()->getCoordinates() as $coordenada) {
            $celda = $origen->getCell($coordenada);
            $destino->getCell($trasladar($coordenada))
                ->setValueExplicit($celda->getValue(), $celda->getDataType())
                ->setXfIndex($celda->getXfIndex());
        }
        foreach ($origen->getRowDimensions() as $fila => $dimension) {
            $destino->getRowDimension($fila + $desplazamiento)->setRowHeight($dimension->getRowHeight());
        }
        foreach ($origen->getMergeCells() as $rango) {
            $destino->mergeCells(implode(':', array_map($trasladar, explode(':', $rango))));
        }
    }
}
