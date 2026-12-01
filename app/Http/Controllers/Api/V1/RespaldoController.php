<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\RespaldoService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Copias de seguridad de la base de datos (req. 48).
 */
class RespaldoController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly RespaldoService $respaldos)
    {
    }

    //GET respaldos
    public function index(): JsonResponse
    {
        return $this->success([
            'retencion_dias' => (int) config('respaldos.retencion_dias'),
            'hora_automatica' => config('respaldos.hora'),
            'copias' => $this->respaldos->listar(),
        ]);
    }

    //POST respaldos
    public function store(): JsonResponse
    {
        try {
            $r = $this->respaldos->crear();
        } catch (\Throwable $e) {
            report($e);

            return $this->error('No se pudo crear la copia de seguridad.', 500);
        }

        $this->respaldos->limpiar();

        return $this->success($r, 'Copia de seguridad creada.', 201);
    }

    //GET respaldos/{archivo}
    public function descargar(string $archivo): BinaryFileResponse|JsonResponse
    {
        if (! $this->respaldos->existe($archivo)) {
            return $this->error('La copia de seguridad no existe.', 404);
        }

        return response()->download($this->respaldos->rutaCompleta($archivo), $archivo, [
            'Content-Type' => 'application/gzip',
        ]);
    }
}