<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\OrdenIngreso;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BoletaPdfController extends Controller
{
    public function __invoke(Request $request, OrdenIngreso $orden, BoletaController $boleta): Response
    {
        $respuesta = $boleta->show($request, $orden);

        if ($respuesta->getStatusCode() !== 200) {
            return $respuesta;
        }

        return Pdf::loadView('pdf.boleta', ['boleta' => $respuesta->getData(true)['data']])
            ->setPaper('letter', 'landscape')
            ->download("boleta-banadesa-{$orden->numero}.pdf");
    }
}
