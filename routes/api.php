<?php

use App\Http\Controllers\Api\V1\BeneficiarioController;
use App\Http\Controllers\Api\V1\CatalogoController;
use App\Http\Controllers\Api\V1\MovimientoInventarioController;
use App\Http\Controllers\Api\V1\TituloController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/ping', fn () => response()->json(['ok' => true, 'message' => 'API INA funcionando']));
Route::get('/user', fn (Request $request) => $request->user())->middleware('auth:sanctum');

// TODO: Proteger las rutas del inventario con auth:sanctum cuando se integre el inicio de sesión.
Route::get('municipios', [CatalogoController::class, 'municipios']);
Route::get('tipos-titulo', [CatalogoController::class, 'tiposTitulo']);

Route::apiResource('beneficiarios', BeneficiarioController::class);
Route::get('titulos/existencias', [TituloController::class, 'existencias']);
Route::get('titulos/pagados-no-entregados', [TituloController::class, 'pagadosNoEntregados']);
Route::post('inventario/entradas', [MovimientoInventarioController::class, 'entrada']);
Route::post('inventario/entregas', [MovimientoInventarioController::class, 'entrega']);
Route::get('inventario/movimientos', [MovimientoInventarioController::class, 'index']);
Route::patch('titulos/{titulo}/anular', [TituloController::class, 'anular']);
Route::apiResource('titulos', TituloController::class)->except('destroy');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('balance', \App\Http\Controllers\Api\V1\BalanceController::class);
    Route::get('inventario/resumen-mensual', \App\Http\Controllers\Api\V1\ResumenMensualController::class);
});
