<?php

use App\Http\Controllers\Api\V1\BeneficiarioController;
use App\Http\Controllers\Api\V1\CatalogoController;
use App\Http\Controllers\Api\V1\TituloController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\AbonoController;
use App\Http\Controllers\Api\V1\CuentaBancariaController;
use App\Http\Controllers\Api\V1\DeudaController;
use App\Http\Controllers\Api\V1\OrdenIngresoController;
use App\Http\Controllers\Api\V1\BoletaController;
use App\Http\Controllers\Api\V1\EstadoCuentaController;
use App\Http\Controllers\Api\V1\LibroDiarioController;
use App\Http\Controllers\Api\V1\MoraController;

Route::get('/ping', fn () => response()->json(['ok' => true, 'message' => 'API INA funcionando']));
Route::get('/user', fn (Request $request) => $request->user())->middleware('auth:sanctum');

// TODOS: Proteger las rutas del inventario con auth:sanctum cuando se integre el inicio de sesión.
Route::get('municipios', [CatalogoController::class, 'municipios']);
Route::get('tipos-titulo', [CatalogoController::class, 'tiposTitulo']);

Route::apiResource('beneficiarios', BeneficiarioController::class);
Route::get('titulos/existencias', [TituloController::class, 'existencias']);
Route::patch('titulos/{titulo}/anular', [TituloController::class, 'anular']);
Route::apiResource('titulos', TituloController::class)->except('destroy');

// Rutas Laura - órdenes de ingreso, abonos, cuentas de la boleta y deuda
Route::get('cuentas-bancarias', [CuentaBancariaController::class, 'index']);
Route::put('cuentas-bancarias/{cuenta}', [CuentaBancariaController::class, 'update']);

Route::get('ordenes-ingreso', [OrdenIngresoController::class, 'index']);
Route::post('ordenes-ingreso', [OrdenIngresoController::class, 'store']);
Route::get('ordenes-ingreso/{orden}', [OrdenIngresoController::class, 'show']);
Route::patch('ordenes-ingreso/{orden}/anular', [OrdenIngresoController::class, 'anular']);

Route::get('ordenes-ingreso/{orden}/abonos', [AbonoController::class, 'index']);
Route::post('ordenes-ingreso/{orden}/abonos', [AbonoController::class, 'store']);
Route::patch('abonos/{abono}/anular', [AbonoController::class, 'anular']);

Route::get('deuda/total', [DeudaController::class, 'total']);

Route::get('ordenes-ingreso/{orden}/boleta', [BoletaController::class, 'show']);
Route::get('ordenes-ingreso/{orden}/boleta-pdf', \App\Http\Controllers\Api\V1\BoletaPdfController::class)
    ->middleware('auth:sanctum');

Route::get('deuda/total', [DeudaController::class, 'total']);
Route::get('deuda/por-municipio', [DeudaController::class, 'porMunicipio']);
Route::get('deuda/por-tipo', [DeudaController::class, 'porTipo']);

Route::get('libro-diario', [LibroDiarioController::class, 'index']);
Route::get('beneficiarios/{beneficiario}/estado-cuenta', [EstadoCuentaController::class, 'show']);
Route::get('mora', [MoraController::class, 'index']);
Route::middleware('auth:sanctum')->group(function () {
    Route::get('cartera-empresas', \App\Http\Controllers\Api\V1\CarteraEmpresasController::class);
    Route::get('empresas-al-dia', [MoraController::class, 'empresasAlDia']);
});
Route::get('mora/antiguedad', [MoraController::class, 'antiguedad']);
Route::get('saldos-corte', [MoraController::class, 'saldosCorte']);
