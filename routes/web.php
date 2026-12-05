<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

if (app()->environment('local')) {
    $pantallasInventario = 'panel|titulos-nuevos|movimientos|titulos-en-tegus|empresas|empresas-al-dia|libro-diario|resumen-mensual|balance|municipios|titulos/registrar|inventario/importar|expedientes/[1-9][0-9]*';
    Route::get('/vista-previa/{pantalla?}', fn () => view('inventario', ['preview' => true]))
        ->where('pantalla', $pantallasInventario);
}
