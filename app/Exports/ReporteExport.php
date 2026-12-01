<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Hoja de Excel de un reporte. Las filas ya vienen armadas por ReporteService::aFilas(). */
class ReporteExport implements FromArray, ShouldAutoSize, WithTitle
{
    public function __construct(private readonly array $filas, private readonly string $titulo)
    {
    }

    public function array(): array
    {
        return $this->filas;
    }

    public function title(): string
    {
        // Excel limita el nombre de la hoja a 31 caracteres.
        return mb_substr($this->titulo, 0, 31);
    }
}