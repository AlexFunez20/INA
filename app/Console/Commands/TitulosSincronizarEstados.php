<?php

namespace App\Console\Commands;

use App\Models\Titulo;
use Illuminate\Console\Command;

class TitulosSincronizarEstados extends Command
{
    protected $signature = 'titulos:sincronizar-estados';

    protected $description = 'Corrige el estado guardado de los títulos que están en las oficinas según el pago de su orden de ingreso';

    public function handle(): int
    {
        $cambiados = 0;

        Titulo::whereIn('estado', [Titulo::ESTADO_EN_EXISTENCIA, Titulo::ESTADO_PAGADO_NO_ENTREGADO])
            ->orderBy('id')
            ->each(function (Titulo $titulo) use (&$cambiados) {
                $antes = $titulo->estado;
                $titulo->sincronizarEstadoPago();

                if ($titulo->estado !== $antes) {
                    $cambiados++;
                }
            });

        $this->info("Títulos actualizados: {$cambiados}.");

        return self::SUCCESS;
    }
}
