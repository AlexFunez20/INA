<?php

use App\Http\Controllers\Api\V1\AbonoController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BeneficiarioController;
use App\Http\Controllers\Api\V1\BoletaController;
use App\Http\Controllers\Api\V1\CatalogoController;
use App\Http\Controllers\Api\V1\CatalogoMantenimientoController;
use App\Http\Controllers\Api\V1\CuentaBancariaController;
use App\Http\Controllers\Api\V1\DeudaController;
use App\Http\Controllers\Api\V1\DocumentoPdfController;
use App\Http\Controllers\Api\V1\EstadoCuentaController;
use App\Http\Controllers\Api\V1\HistorialController;
use App\Http\Controllers\Api\V1\ImportacionController;
use App\Http\Controllers\Api\V1\InstitutoPropiedadController;
use App\Http\Controllers\Api\V1\LibroDiarioController;
use App\Http\Controllers\Api\V1\MoraController;
use App\Http\Controllers\Api\V1\OrdenIngresoController;
use App\Http\Controllers\Api\V1\PanelController;
use App\Http\Controllers\Api\V1\ReporteController;
use App\Http\Controllers\Api\V1\RespaldoController;
use App\Http\Controllers\Api\V1\TituloController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas públicas
|--------------------------------------------------------------------------
*/
Route::get('/ping', fn () => response()->json(['ok' => true, 'message' => 'API INA funcionando']));

// Máximo 5 intentos por minuto. No existe ruta de registro: la administradora la crea el seeder.
Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

/*
|--------------------------------------------------------------------------
| Autorizacion necesaria
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', \App\Http\Middleware\RegionalAutorizada::class])->group(function () {
    Route::middleware([
        \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        \App\Http\Middleware\AdministradorGeneral::class,
    ])
        ->controller(\App\Http\Controllers\Api\V1\AdministracionRegionalController::class)
        ->prefix('administracion')->group(function () {
            Route::get('regionales', 'regionales');
            Route::get('inventario', 'inventario');
            Route::get('inventario/resumen', 'resumenInventario');
            Route::post('regionales', 'crearRegional');
            Route::put('regionales/{regional}', 'editarRegional');
            Route::get('usuarios', 'usuarios');
            Route::post('usuarios', 'crearUsuario');
            Route::post('usuarios/baja-masiva', 'darDeBajaUsuarios')->middleware('throttle:5,1');
            Route::post('usuarios/{usuarioId}/baja', 'darDeBajaUsuarios')->whereNumber('usuarioId')->middleware('throttle:5,1');
            Route::put('usuarios/{usuario}', 'editarUsuario');
            Route::put('usuarios/{usuario}/password', 'restablecerPassword');
        });

    Route::middleware([
        \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        \App\Http\Middleware\AdministradorGeneral::class,
    ])->prefix('administracion/consulta')->group(function () {
        Route::post('importaciones/inventario/previsualizar', [ImportacionController::class, 'previsualizar'])->name('admin.importacion.previsualizar');
        Route::post('importaciones/inventario/confirmar', [ImportacionController::class, 'confirmar'])->name('admin.importacion.confirmar');
        Route::get('consolidado', [\App\Http\Controllers\Api\V1\AdministracionRegionalController::class, 'consolidado']);
        Route::get('inventario/excel', \App\Http\Controllers\Api\V1\InventarioExcelController::class);
        Route::get('panel', [\App\Http\Controllers\Api\V1\AdministracionRegionalController::class, 'resumenInventario']);
        Route::get('municipios', [CatalogoController::class, 'municipios']);
        Route::get('titulos', [\App\Http\Controllers\Api\V1\AdministracionRegionalController::class, 'inventario']);
        Route::get('titulos/{titulo}', [TituloController::class, 'show'])->whereNumber('titulo');
        Route::get('titulos/{titulo}/historial-ip', [InstitutoPropiedadController::class, 'historial']);
        Route::get('inventario/movimientos', [\App\Http\Controllers\Api\V1\MovimientoInventarioController::class, 'index']);
        Route::get('ip/titulos', [InstitutoPropiedadController::class, 'titulosEnIp']);
        Route::get('cartera-empresas', \App\Http\Controllers\Api\V1\CarteraEmpresasController::class);
        Route::get('empresas-al-dia', [MoraController::class, 'empresasAlDia']);
        Route::get('libro-diario', [LibroDiarioController::class, 'index']);
        Route::get('inventario/resumen-mensual', \App\Http\Controllers\Api\V1\ResumenMensualController::class);
        Route::get('balance', \App\Http\Controllers\Api\V1\BalanceController::class);
        Route::get('reportes/{reporte}/excel', [\App\Http\Controllers\Api\V1\AdministracionRegionalController::class, 'reporteExcel'])
            ->where('reporte', 'existencias|ordenes|abonos|deuda-municipio|deuda-tipo|mora-antiguedad');
        Route::get('ordenes-ingreso', [OrdenIngresoController::class, 'index']);
        Route::get('ordenes-ingreso/{orden}/abonos', [AbonoController::class, 'index']);
        Route::get('mora', [MoraController::class, 'index']);
    });

    Route::get('inventario/excel', \App\Http\Controllers\Api\V1\InventarioExcelController::class);

    // Sesión de la administradora
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/renovar', [AuthController::class, 'renovar']);
    Route::put('auth/password', [AuthController::class, 'cambiarPassword']);

    // Panel de resumen
    Route::get('panel', [PanelController::class, 'index']);

    // Catálogos y títulos (Alex)
    Route::get('municipios', [CatalogoController::class, 'municipios']);
    Route::get('tipos-titulo', [CatalogoController::class, 'tiposTitulo']);

    // Mantenimiento de catálogos: municipios, tipos de título, aldeas y ubicaciones físicas
    Route::get('catalogos/formas-pago', [CatalogoMantenimientoController::class, 'formasPago']);
    Route::prefix('catalogos')
        ->where(['catalogo' => 'municipios|tipos-titulo|aldeas|ubicaciones-fisicas'])
        ->group(function () {
            Route::get('{catalogo}', [CatalogoMantenimientoController::class, 'index']);
            Route::post('{catalogo}', [CatalogoMantenimientoController::class, 'store'])->middleware(\App\Http\Middleware\AdministradorGeneral::class);
            Route::put('{catalogo}/{id}', [CatalogoMantenimientoController::class, 'update'])->whereNumber('id')->middleware(\App\Http\Middleware\AdministradorGeneral::class);
            Route::delete('{catalogo}/{id}', [CatalogoMantenimientoController::class, 'destroy'])->whereNumber('id')->middleware(\App\Http\Middleware\AdministradorGeneral::class);
        });

    Route::apiResource('beneficiarios', BeneficiarioController::class);
    Route::get('titulos/existencias', [TituloController::class, 'existencias']);
    Route::patch('titulos/{titulo}/anular', [TituloController::class, 'anular']);
    Route::get('titulos/pagados-no-entregados', [TituloController::class, 'pagadosNoEntregados']);
    Route::apiResource('titulos', TituloController::class)->except('destroy');

    Route::post('inventario/entradas', [\App\Http\Controllers\Api\V1\MovimientoInventarioController::class, 'entrada']);
    Route::post('inventario/entregas', [\App\Http\Controllers\Api\V1\MovimientoInventarioController::class, 'entrega']);
    Route::post('inventario/entregas-pagadas', [\App\Http\Controllers\Api\V1\MovimientoInventarioController::class, 'entregaPagada']);
    Route::get('inventario/movimientos', [\App\Http\Controllers\Api\V1\MovimientoInventarioController::class, 'index']);
    Route::get('balance', \App\Http\Controllers\Api\V1\BalanceController::class);
    Route::get('inventario/resumen-mensual', \App\Http\Controllers\Api\V1\ResumenMensualController::class);

    // Instituto de la Propiedad: envío, títulos que están allá y retorno
    Route::get('ip/envios', [InstitutoPropiedadController::class, 'envios']);
    Route::post('ip/envios', [InstitutoPropiedadController::class, 'enviar']);
    Route::get('ip/envios/{envio}', [InstitutoPropiedadController::class, 'envio']);
    Route::get('ip/titulos', [InstitutoPropiedadController::class, 'titulosEnIp']);
    Route::post('ip/retornos', [InstitutoPropiedadController::class, 'retornar']);
    Route::get('titulos/{titulo}/historial-ip', [InstitutoPropiedadController::class, 'historial']);

    // Órdenes de ingreso, abonos, cuentas de la boleta y deuda (Laura)
    Route::get('cuentas-bancarias', [CuentaBancariaController::class, 'index']);
    Route::put('cuentas-bancarias/{cuenta}', [CuentaBancariaController::class, 'update'])->middleware(\App\Http\Middleware\AdministradorGeneral::class);

    Route::get('ordenes-ingreso', [OrdenIngresoController::class, 'index']);
    Route::post('ordenes-ingreso', [OrdenIngresoController::class, 'store']);
    Route::get('ordenes-ingreso/{orden}', [OrdenIngresoController::class, 'show']);
    Route::patch('ordenes-ingreso/{orden}/anular', [OrdenIngresoController::class, 'anular']);
    Route::get('ordenes-ingreso/{orden}/boleta', [BoletaController::class, 'show']);

    // PDF de la boleta y de la tarjeta de control de pago (con encabezado institucional)
    Route::get('ordenes-ingreso/{orden}/boleta-pdf', [DocumentoPdfController::class, 'boleta']);
    Route::get('ordenes-ingreso/{orden}/tarjeta-pdf', [DocumentoPdfController::class, 'tarjeta']);

    Route::get('ordenes-ingreso/{orden}/abonos', [AbonoController::class, 'index']);
    Route::post('ordenes-ingreso/{orden}/abonos', [AbonoController::class, 'store']);
    Route::patch('abonos/{abono}/anular', [AbonoController::class, 'anular']);

    Route::get('deuda/total', [DeudaController::class, 'total']);
    Route::get('deuda/por-municipio', [DeudaController::class, 'porMunicipio']);
    Route::get('deuda/por-tipo', [DeudaController::class, 'porTipo']);

    Route::get('libro-diario', [LibroDiarioController::class, 'index']);
    Route::get('beneficiarios/{beneficiario}/estado-cuenta', [EstadoCuentaController::class, 'show']);

    Route::get('cartera-empresas', \App\Http\Controllers\Api\V1\CarteraEmpresasController::class);
    Route::get('empresas-al-dia', [MoraController::class, 'empresasAlDia']);
    Route::get('mora', [MoraController::class, 'index']);
    Route::get('mora/antiguedad', [MoraController::class, 'antiguedad']);
    Route::get('saldos-corte', [MoraController::class, 'saldosCorte']);

    // Reportes exportables: ver en JSON, descargar en PDF o en Excel
    Route::prefix('reportes')
        ->where(['reporte' => 'existencias|ordenes|abonos|deuda-municipio|deuda-tipo|mora-antiguedad'])
        ->group(function () {
            Route::get('{reporte}', [ReporteController::class, 'datos']);
            Route::get('{reporte}/pdf', [ReporteController::class, 'pdf']);
            Route::get('{reporte}/excel', [ReporteController::class, 'excel']);
        });

    // Importación del Excel del INA (req. 39)
    Route::post('importaciones/inventario/previsualizar', [ImportacionController::class, 'previsualizar']);
    Route::post('importaciones/inventario/confirmar', [ImportacionController::class, 'confirmar']);

    // Historial de cambios (req. 40): solo lectura
    Route::get('historial', [HistorialController::class, 'index']);
    Route::get('historial/{modelo}/{id}', [HistorialController::class, 'registro'])
        ->where(['modelo' => 'titulo|beneficiario|orden_ingreso|abono|envio_ip|envio_ip_titulo', 'id' => '[0-9]+']);

    // Copias de seguridad de la base de datos (req. 48)
    Route::get('respaldos', [RespaldoController::class, 'index'])->middleware(\App\Http\Middleware\AdministradorGeneral::class);
    Route::post('respaldos', [RespaldoController::class, 'store'])->middleware(\App\Http\Middleware\AdministradorGeneral::class);
    Route::get('respaldos/{archivo}', [RespaldoController::class, 'descargar'])
        ->middleware(\App\Http\Middleware\AdministradorGeneral::class)
        ->where('archivo', 'respaldo_[0-9]{8}_[0-9]{6}\.sql\.gz');
});
