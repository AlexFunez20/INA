<?php

use App\Http\Controllers\Api\V1\AbonoController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BeneficiarioController;
use App\Http\Controllers\Api\V1\BoletaController;
use App\Http\Controllers\Api\V1\CatalogoController;
use App\Http\Controllers\Api\V1\CuentaBancariaController;
use App\Http\Controllers\Api\V1\DeudaController;
use App\Http\Controllers\Api\V1\EstadoCuentaController;
use App\Http\Controllers\Api\V1\LibroDiarioController;
use App\Http\Controllers\Api\V1\MoraController;
use App\Http\Controllers\Api\V1\OrdenIngresoController;
use App\Http\Controllers\Api\V1\TituloController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas públicas: solo comprobar que la API responde e iniciar sesión.
|--------------------------------------------------------------------------
*/
Route::get('/ping', fn () => response()->json(['ok' => true, 'message' => 'API INA funcionando']));

// Máximo 5 intentos por minuto. No existe ruta de registro: la administradora la crea el seeder.
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

/*
|--------------------------------------------------------------------------
| Todo lo demás exige haber iniciado sesión (Authorization: Bearer <token>).
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function () {

    // Sesión de la administradora
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::put('auth/password', [AuthController::class, 'cambiarPassword']);

    // Catálogos y títulos (Alex)
    Route::get('municipios', [CatalogoController::class, 'municipios']);
    Route::get('tipos-titulo', [CatalogoController::class, 'tiposTitulo']);

    Route::apiResource('beneficiarios', BeneficiarioController::class);
    Route::get('titulos/existencias', [TituloController::class, 'existencias']);
    Route::patch('titulos/{titulo}/anular', [TituloController::class, 'anular']);
    Route::apiResource('titulos', TituloController::class)->except('destroy');

    // Órdenes de ingreso, abonos, cuentas de la boleta y deuda (Laura)
    Route::get('cuentas-bancarias', [CuentaBancariaController::class, 'index']);
    Route::put('cuentas-bancarias/{cuenta}', [CuentaBancariaController::class, 'update']);

    Route::get('ordenes-ingreso', [OrdenIngresoController::class, 'index']);
    Route::post('ordenes-ingreso', [OrdenIngresoController::class, 'store']);
    Route::get('ordenes-ingreso/{orden}', [OrdenIngresoController::class, 'show']);
    Route::patch('ordenes-ingreso/{orden}/anular', [OrdenIngresoController::class, 'anular']);
    Route::get('ordenes-ingreso/{orden}/boleta', [BoletaController::class, 'show']);

    Route::get('ordenes-ingreso/{orden}/abonos', [AbonoController::class, 'index']);
    Route::post('ordenes-ingreso/{orden}/abonos', [AbonoController::class, 'store']);
    Route::patch('abonos/{abono}/anular', [AbonoController::class, 'anular']);

    Route::get('deuda/total', [DeudaController::class, 'total']);
    Route::get('deuda/por-municipio', [DeudaController::class, 'porMunicipio']);
    Route::get('deuda/por-tipo', [DeudaController::class, 'porTipo']);

    Route::get('libro-diario', [LibroDiarioController::class, 'index']);
    Route::get('beneficiarios/{beneficiario}/estado-cuenta', [EstadoCuentaController::class, 'show']);

    Route::get('mora', [MoraController::class, 'index']);
    Route::get('mora/antiguedad', [MoraController::class, 'antiguedad']);
    Route::get('saldos-corte', [MoraController::class, 'saldosCorte']);
});