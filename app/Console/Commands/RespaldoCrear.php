<?php

namespace App\Console\Commands;

use App\Services\RespaldoService;
use Illuminate\Console\Command;

class RespaldoCrear extends Command
{
    protected $signature = 'respaldo:crear {--sin-limpiar : No borrar las copias viejas}';

    protected $description = 'Crea una copia de seguridad de la base de datos y borra las copias que pasaron la retención';

    public function handle(RespaldoService $respaldos): int
    {
        try {
            $r = $respaldos->crear();
        } catch (\Throwable $e) {
            $this->error('No se pudo crear el respaldo: '.$e->getMessage());
            report($e);

            return self::FAILURE;
        }

        $this->info("Respaldo creado: {$r['archivo']} ({$r['tamano']}, {$r['tablas']} tablas, {$r['filas']} filas).");

        if (! $this->option('sin-limpiar')) {
            $borrados = $respaldos->limpiar();
            $this->line(count($borrados).' copia(s) antigua(s) eliminada(s).');
        }

        return self::SUCCESS;
    }
}