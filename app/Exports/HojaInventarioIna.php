<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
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

    private function escribir(Worksheet $hoja, string|array $celda, mixed $valor): void
    {
        if (is_string($valor)) {
            $hoja->setCellValueExplicit($celda, $valor, DataType::TYPE_STRING);
        } else {
            $hoja->setCellValue($celda, $valor);
        }
    }
}
