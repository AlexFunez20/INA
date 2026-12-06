<?php

namespace App\Exports;

use App\Models\Abono;
use App\Models\Titulo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class InventarioExport extends DefaultValueBinder implements FromQuery, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithStrictNullComparison, WithTitle, ShouldAutoSize
{
    public function __construct(
        private readonly ?string $regional,
        private readonly string $corte,
        private readonly Collection $mora,
        private readonly array $fechas = [],
    ) {}

    public function paraRegional(string $nombre): self
    {
        return new self($nombre, $this->corte, $this->mora, $this->fechas);
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function title(): string
    {
        return 'INVENTARIO';
    }

    public function query(): Builder
    {
        return Titulo::query()
            ->select('titulos.*', 'regionales.nombre as regional_nombre')
            ->leftJoin('regionales', 'regionales.id', '=', 'titulos.regional_id')
            ->with(['beneficiario', 'municipio', 'tipoTitulo', 'ordenIngresoVigente' => fn ($query) => $query
                ->withSum(['abonos as total_abonado' => fn ($abonos) => $abonos->where('estado', Abono::ESTADO_ACTIVO)], 'monto')])
            ->when($this->fechas['desde'] ?? null, fn ($query, $fecha) => $query->whereDate('titulos.created_at', '>=', $fecha))
            ->when($this->fechas['hasta'] ?? null, fn ($query, $fecha) => $query->whereDate('titulos.created_at', '<=', $fecha))
            ->orderBy('regionales.nombre')->orderBy('titulos.created_at')->orderBy('titulos.id');
    }

    public function headings(): array
    {
        $columnas = ['No.', 'Beneficiario', 'Expediente', 'Identidad', 'Municipio', 'Aldea',
            'Has.', 'Incoado', 'Emitido', 'Valor tierra', 'Gastos adm.', 'Total',
            'Al', 'Días', 'Años', 'Vl. cuota', 'Mora', 'No.', 'Tomo', 'Fecha', 'No.', 'Lista', 'Rollo', 'Fecha',
            'Tipo', 'Observaciones', 'RTN', 'Teléfono', 'Tipo de título', 'Estado', 'Ubicación física',
            'Orden de ingreso', 'Cuotas', 'Valor pagado', 'Saldo pendiente'];

        return [
            ['INSTITUTO NACIONAL AGRARIO, I.N.A.'],
            ['INVENTARIO DE TÍTULOS DE PROPIEDAD · '.($this->regional ?? 'CONSOLIDADO').' · '.$this->corte],
            [], [], [], [], [], [],
            $this->regional === null ? ['Regional', 'Fecha de alta', ...$columnas] : $columnas,
        ];
    }

    public function map($titulo): array
    {
        $beneficiario = $titulo->beneficiario;
        $orden = $titulo->ordenIngresoVigente;
        $mora = $this->mora->get($orden?->id, []);
        $fecha = fn ($valor) => $valor === null ? null : Date::dateTimeToExcel($valor);
        $monto = fn ($valor) => $valor === null ? null : (float) $valor;

        $alta = $fecha($titulo->created_at?->copy()->startOfDay());
        $incoacion = $fecha($titulo->fecha_incoado);
        $registroIna = $fecha($titulo->ina_fecha);
        $dias = $registroIna !== null && $incoacion !== null ? (int) ($registroIna - $incoacion) : null;
        $moraInventario = round((float) $titulo->valor_tierra + (float) $titulo->gastos_admon, 2);

        $fila = [
            $titulo->numero, $beneficiario?->nombre, $titulo->expediente, $beneficiario?->identidad,
            $titulo->municipio?->nombre, $titulo->aldea, $monto($titulo->area_has),
            $incoacion, $fecha($titulo->fecha_emision),
            $monto($titulo->valor_tierra), $monto($titulo->gastos_admon), $monto($titulo->total),
            $alta, $dias, $dias === null ? null : $dias / 360,
            isset($mora['cuota_c']) ? $mora['cuota_c'] / 100 : null,
            $moraInventario,
            $titulo->reg_prop_numero, $titulo->reg_prop_tomo, $fecha($titulo->reg_prop_fecha),
            $titulo->ina_numero, $titulo->ina_lista, $titulo->ina_rollo, $registroIna,
            $beneficiario?->tipo === 'empresa_campesina' ? 'EMPRESA CAMPESINA' : 'PERSONA', $titulo->observaciones,
            $beneficiario?->rtn, $beneficiario?->telefono, $titulo->tipoTitulo?->nombre,
            $titulo->estado, $titulo->ubicacion_fisica, $orden?->numero, $orden?->num_cuotas,
            $monto($orden?->totalAbonado()), $monto($orden?->saldo()),
        ];

        return $this->regional === null
            ? [$titulo->regional_nombre, $alta, ...$fila]
            : $fila;
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $last = $sheet->getHighestColumn();
            $sheet->mergeCells("A1:{$last}1")->mergeCells("A2:{$last}2");
            $offset = $this->regional === null ? 2 : 0;
            $column = fn (int $index) => Coordinate::stringFromColumnIndex($index + $offset);
            foreach ([[13, 17, 'CÁLCULO DE LA MORA', 'FFF37A'], [18, 20, 'REG. DE LA PROPIEDAD', 'DCEBE2'],
                [21, 24, 'REGISTRO I.N.A.', 'DCEBE2']] as [$inicio, $fin, $label, $color]) {
                $left = $column($inicio).'8';
                $range = $left.':'.$column($fin).'8';
                $sheet->mergeCells($range)->setCellValue($left, $label);
                $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
            }
            $sheet->getStyle("A1:{$last}9")->getFont()->setBold(true);
            $sheet->getStyle("A9:{$last}9")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCEBE2');
            $end = $sheet->getHighestRow();
            if ($end >= 10) {
                foreach ([8, 9, 13, 20, 24] as $index) {
                    $key = $column($index);
                    $sheet->getStyle("{$key}10:{$key}{$end}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                }
                if ($offset) {
                    $sheet->getStyle("B10:B{$end}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                }
                foreach ([10, 11, 12, 16, 17, 34, 35] as $index) {
                    $key = $column($index);
                    $sheet->getStyle("{$key}10:{$key}{$end}")->getNumberFormat()->setFormatCode('#,##0.00');
                }
            }
            $sheet->freezePane('C10');
            $sheet->setAutoFilter("A9:{$last}{$end}");
        }];
    }
}
