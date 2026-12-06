<?php

namespace App\Exports;

use App\Models\Regional;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ConsolidadoInventarioIna implements WithMultipleSheets
{
    public function __construct(
        private readonly InventarioExport $inventario,
        private readonly Carbon $corte,
        private readonly Request $request,
        private readonly array $fechas,
    ) {}

    public function sheets(): array
    {
        $pestanas = [];
        foreach (Regional::query()->orderBy('nombre')->orderBy('id')->get() as $regional) {
            $this->request->attributes->set('regional_id', $regional->id);
            try {
                $libro = new LibroInventarioIna(
                    $this->inventario->paraRegional($regional->nombre), $this->request,
                    $regional->nombre, $this->corte->toDateString(), $this->fechas, consolidado: true,
                );
                foreach ($libro->sheets() as $hoja) {
                    $pestanas[$hoja->title()][] = [$regional->nombre, $hoja];
                }
            } finally {
                $this->request->attributes->remove('regional_id');
            }
        }

        $estructura = json_decode(file_get_contents(resource_path('inventario-ina-estructura.json')), true, flags: JSON_THROW_ON_ERROR);
        return collect(array_keys($estructura))->map(fn ($nombre) => new HojaConsolidadaIna(
            $nombre, $pestanas[$nombre] ?? [],
        ))->all();
    }
}
