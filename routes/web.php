<?php

use Illuminate\Support\Facades\Route;

$pantallasInventario = 'panel|titulos-nuevos|movimientos|titulos-en-tegus|empresas|empresas-al-dia|libro-diario|resumen-mensual|balance|municipios|titulos/registrar|inventario/importar|expedientes/[1-9][0-9]*';

Route::get('/{pantalla?}', function () {
    return view('inventario', ['preview' => false]);
})->where('pantalla', 'login|'.$pantallasInventario);

if (app()->environment('local')) {
    Route::get('/vista-previa/{pantalla?}', fn () => view('inventario', ['preview' => true]))
        ->where('pantalla', $pantallasInventario);
}
