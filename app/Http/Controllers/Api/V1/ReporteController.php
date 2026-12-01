<?php

namespace App\Http\Controllers\Api\V1;

use App\Exports\ReporteExport;
use App\Http\Controllers\Controller;
use App\Services\DocumentosService;
use App\Services\ReporteService;
use App\Traits\ApiResponse;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reportes exportables (req. 38): existencias, órdenes, abonos, deuda por municipio, deuda por tipo
 * y mora por antigüedad. Cada uno se puede ver en JSON, descargar en PDF o descargar en Excel,
 * con los mismos filtros y las mismas cifras.
 */
class ReporteController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ReporteService $reportes)
    {
    }

    //GET reportes/{reporte}
    public function datos(Request $request, string $reporte): JsonResponse
    {
        return $this->success($this->reportes->generar($reporte, $request));
    }

    //GET reportes/{reporte}/pdf
    public function pdf(Request $request, string $reporte): Response
    {
        $datos = $this->reportes->generar($reporte, $request);

        $pdf = Pdf::loadView('pdf.reporte', [
            'reporte' => $datos,
            'encabezado' => DocumentosService::encabezado(),
            'generado' => now('America/Tegucigalpa')->format('d/m/Y H:i'),
        ])->setPaper('letter', 'landscape');

        return $pdf->download("reporte-{$reporte}.pdf");
    }

    //GET reportes/{reporte}/excel 
    public function excel(Request $request, string $reporte): Response
    {
        $datos = $this->reportes->generar($reporte, $request);

        return Excel::download(new ReporteExport($this->reportes->aFilas($datos), $datos['titulo']), "reporte-{$reporte}.xlsx");
    }
}