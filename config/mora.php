<?php

return [

    /*
    | Año comercial: el Excel del INA divide los días entre 360.
    */
    'dias_anio' => 360,

    /*
    | Límites (en años) de los rangos de antigüedad. Cada rango incluye el límite inferior y
    | excluye el superior: menos de 5, de 5 a 10, de 10 a 15 y de 15 hasta el límite de vencidos.
    */
    'limites' => [5, 10, 15],

    /*
    | A partir de cuántos años un título se considera "vencido totalmente".
    | El Excel no define este criterio: 20 años es un punto de partida pendiente de confirmar con el INA.
    */
    'vencido_anios' => (int) env('MORA_VENCIDO_ANIOS', 20),

    /*
    | Cuántas cuotas caen en un año según el tipo de cuota de la orden.
    | Si el tipo no está en la lista se toma como anual.
    */
    'cuotas_por_anio' => [
        'anual' => 1,
        'semestral' => 2,
        'trimestral' => 4,
        'mensual' => 12,
    ],
];
