<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Copia de seguridad diaria de la base de datos (req. 48).
// Para que corra hay que dejar activo el planificador: `php artisan schedule:work` (o la tarea programada de Windows).
Schedule::command('respaldo:crear')
    ->dailyAt(config('respaldos.hora'))
    ->timezone(config('respaldos.zona_horaria'))
    ->withoutOverlapping();