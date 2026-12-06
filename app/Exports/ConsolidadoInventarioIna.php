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
        $plantilla = json_decode(file_get_contents(resource_path('inventario-ina-estructura.json')), true, flags: JSON_THROW_ON_ERROR);
        $estilos = json_decode(file_get_contents(resource_path('inventario-ina-estilos.json')), true, flags: JSON_THROW_ON_ERROR);
        $estructura = $plantilla['INVENTARIO'];
        $estructura['anchos']['AA'] = 17;
        $estructura['cabeceras']['AA9'] = ['Fecha de alta'];
        $fecha = $this->corte->copy()->locale('es')->translatedFormat('j \d\e F \d\e Y');
        $filas = $this->inventario->query()->get()->groupBy('regional_id')->map(function ($titulos) use ($fecha) {
            return [
                'encabezados' => [
                    'C5' => 'REGIONAL DE: '.mb_strtoupper($titulos->first()->regional_nombre ?? 'Sin regional asignada'),
                    'B6' => mb_strtoupper('Saldos al '.$fecha),
                ],
                'filas' => $titulos->map(function ($titulo) {
                    $fila = $this->inventario->map($titulo);

                    return [...array_slice($fila, 2, 26), $fila[1]];
                }),
            ];
        });

        $hojas = [new HojaInventarioIna('INVENTARIO', $estructura, [], [], $estilos, $filas)];
        $sedes = Regional::query()->orderBy('nombre')->orderBy('id')->get();
        $indice = [
            'inicio' => 2,
            'anchos' => ['A' => 15, 'B' => 40],
            'cabeceras' => ['A1' => ['Pestañas'], 'B1' => ['Regional']],
            'alto' => [],
            'pestania' => null,
        ];
        $hojas[] = new HojaInventarioIna('REGIONALES', $indice, $sedes->map(
            fn (Regional $sede) => ['R'.$sede->id, $sede->nombre],
        ), [], []);

        foreach ($sedes as $sede) {
            $this->request->attributes->set('regional_id', $sede->id);
            try {
                $libro = new LibroInventarioIna($this->inventario->paraRegional($sede->nombre), $this->request,
                    $sede->nombre, $this->corte->toDateString(), $this->fechas, 'R'.$sede->id);
                array_push($hojas, ...$libro->sheets());
            } finally {
                $this->request->attributes->remove('regional_id');
            }
        }

        return $hojas;
    }
}
