<?php

return [

    /*
    | Datos que salen en el encabezado de todos los PDF (req. 27).
    | Las imágenes se buscan dentro de la carpeta public/. Si un archivo no existe,
    | el encabezado sale solo con texto, sin romper el PDF.
    */
    'gobierno' => 'Gobierno de la República de Honduras',
    'nombre' => 'Instituto Nacional Agrario - INA',
    'lema' => 'Tierra y Trabajo por la Soberanía Alimentaria',
    'oficina_regional' => env('INA_OFICINA_REGIONAL', 'Litoral Atlántico'),
    'escudo' => 'img/escudo-honduras.png',
    'logo' => 'img/logo-ina.png',
];