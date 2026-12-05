<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CuentaBancariaRequest;
use App\Models\CuentaBancaria;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class CuentaBancariaController extends Controller
{
    use ApiResponse;

    public function index(): JsonResponse
    {
        return $this->success(CuentaBancaria::orderBy('id')->get(['id', 'concepto', 'nombre', 'numero_cuenta', 'banco']));
    }

    public function update(CuentaBancariaRequest $request, CuentaBancaria $cuenta): JsonResponse
    {
        $cuenta->update($request->validated());

        return $this->success($cuenta->only(['id', 'concepto', 'nombre', 'numero_cuenta', 'banco']), 'Cuenta actualizada.');
    }
}
