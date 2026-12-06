<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\ConsolidadoInventarioIna;
use App\Exports\InventarioExport;
use App\Exports\LibroInventarioIna;
use App\Http\Controllers\Controller;
use App\Models\Regional;
use App\Services\MoraService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class InventarioExcelController extends Controller
{
    public function __invoke(Request $request, MoraService $mora): Response
    {
        $consolidado = $request->boolean('consolidado');
        $usuario = $request->user();

        if ($consolidado) {
            abort_unless($usuario->esAdministradorGeneral(), 403);
            abort_if($request->attributes->has('regional_id'), 422, 'Quitá el filtro regional para exportar el consolidado.');
        }

        $regional = $request->attributes->get('regional_id') ?? $usuario->regional_id;
        abort_if(! $consolidado && ! $regional, 422, 'Seleccioná una regional.');
        if (! $consolidado) {
            $request->attributes->set('regional_id', $regional);
        }

        $fechas = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('desde'), 'after_or_equal:desde')],
        ]);
        $corte = now('America/Tegucigalpa');
        $nombre = $consolidado ? null : Regional::findOrFail($regional)->nombre;

        $inventario = new InventarioExport($nombre, $corte->toDateString(), $mora->calcular($corte)->keyBy('orden_id'), $fechas);

        return Excel::download(
            $consolidado ? new ConsolidadoInventarioIna($inventario, $corte, $request, $fechas) : new LibroInventarioIna($inventario, $request, $nombre, $corte->toDateString(), $fechas),
            $consolidado ? 'INA-inventario-consolidado.xlsx' : 'INA-inventario-regional.xlsx',
        );
    }
}
