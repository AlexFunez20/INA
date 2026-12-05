<?php

/*
|--------------------------------------------------------------------------
| Importación del Excel del INA (req. 39)
|--------------------------------------------------------------------------
| Letras de columna de la hoja INVENTARIO del libro del INA. Si la administradora
| cambia el orden de las columnas, solo se ajusta aquí, sin tocar el código.
*/
return [
    // Nombre de la hoja que trae el inventario de títulos.
    'hoja_inventario' => env('IMPORTACION_HOJA_INVENTARIO', 'INVENTARIO'),

    // Si no se encuentra la fila de encabezados (la que dice "Expediente"), los datos empiezan en esta fila.
    'fila_inicio' => 10,

    // Minutos que se guarda la vista previa antes de confirmar.
    'minutos_vigencia' => 30,

    'columnas_inventario' => [
        'nombre' => 'B',
        'expediente' => 'C',
        'identidad' => 'D',
        'municipio' => 'E',
        'aldea' => 'F',
        'area_has' => 'G',
        'fecha_incoado' => 'H',
        'fecha_emision' => 'I',
        'valor_tierra' => 'J',
        'gastos_admon' => 'K',
        'reg_prop_numero' => 'R',
        'reg_prop_tomo' => 'S',
        'reg_prop_fecha' => 'T',
        'ina_numero' => 'U',
        'ina_lista' => 'V',
        'ina_rollo' => 'W',
        'ina_fecha' => 'X',
        'tipo' => 'Y',
        'observaciones' => 'Z',
    ],
];