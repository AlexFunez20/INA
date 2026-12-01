<?php

/*
| Copias de seguridad de la base de datos (req. 48).
*/
return [

    // Disco de Laravel donde se guardan (por defecto storage/app/private/respaldos).
    'disco' => env('RESPALDO_DISCO', 'local'),
    'carpeta' => env('RESPALDO_CARPETA', 'respaldos'),

    // Días que se conservan las copias. Siempre se conserva la más reciente.
    'retencion_dias' => (int) env('RESPALDO_RETENCION_DIAS', 14),

    // Hora diaria (hora de Honduras) en la que corre el respaldo automático.
    'hora' => env('RESPALDO_HORA', '02:00'),
    'zona_horaria' => 'America/Tegucigalpa',

    // Tablas que no se copian: datos temporales que se regeneran solos.
    // Las sesiones de inicio de sesión (tokens) no se guardan en archivos de respaldo.
    'excluir_tablas' => [
        'cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs',
        'personal_access_tokens', 'password_reset_tokens',
    ],

    // Filas por cada INSERT del archivo.
    'filas_por_insert' => 200,
];