<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\OrdenIngreso;
use App\Services\DocumentosService;
use App\Traits\ApiResponse;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DocumentoPdfController extends Controller
{
    use ApiResponse;

    //Media hoja carta en vertical: 5.5 x 8.5 pulgadas, en puntos. 
    private const MEDIA_HOJA = [0, 0, 396, 612];

    public function __construct(private readonly DocumentosService $documentos)
    {
    }

    // GET ordenes-ingreso/{orden}/tarjeta-pdf?formato=vertical|horizontal (por defecto vertical). 
    public function tarjeta(Request $request, OrdenIngreso $orden): Response
    {
        $v = $request->validate(['formato' => ['nullable', 'in:vertical,horizontal']]);
        $formato = $v['formato'] ?? 'vertical';

        if ($orden->estado === OrdenIngreso::ESTADO_ANULADA) {
            return $this->error('La orden está anulada y no genera tarjeta de control de pago.', 422);
        }

        $pdf = Pdf::loadView('pdf.tarjeta', $this->documentos->datosTarjeta($orden) + ['formato' => $formato])
            ->setPaper($formato === 'horizontal' ? 'letter' : self::MEDIA_HOJA, $formato === 'horizontal' ? 'landscape' : 'portrait');

        return $pdf->download("tarjeta-control-pago-{$orden->numero}-{$formato}.pdf");
    }

    public function boleta(Request $request, OrdenIngreso $orden, BoletaController $boleta): Response
    {
        $respuesta = $boleta->show($request, $orden);

        if ($respuesta->getStatusCode() !== 200) {
            return $respuesta;
        }

        $datos = $respuesta->getData(true)['data'];

        $pdf = Pdf::loadView('pdf.boleta', ['boleta' => $datos, 'encabezado' => DocumentosService::encabezado()])
            ->setPaper('letter', 'portrait');

        return $pdf->download("boleta-banadesa-{$orden->numero}.pdf");
    }
}