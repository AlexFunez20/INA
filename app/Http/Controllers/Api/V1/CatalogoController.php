<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Municipio;
use App\Models\TipoTitulo;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class CatalogoController extends Controller
{
    use ApiResponse;

    public function municipios(): JsonResponse
    {
        return $this->success(Municipio::orderBy('nombre')->get(['id', 'nombre']));
    }

    public function tiposTitulo(): JsonResponse
    {
        return $this->success(TipoTitulo::orderBy('nombre')->get(['id', 'nombre']));
    }
}
