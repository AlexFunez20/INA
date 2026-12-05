<?php

namespace Database\Seeders;

use App\Models\Municipio;
use App\Models\TipoTitulo;
use Illuminate\Database\Seeder;

class CatalogosSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Arizona', 'El Porvenir', 'Esparta', 'Jutiapa', 'La Ceiba', 'La Masica', 'San Francisco', 'Tela'] as $nombre) {
            Municipio::firstOrCreate(['nombre' => $nombre]);
        }

        foreach (['Gratuito', 'Menor de 5 Has', 'Mayor de 5 Has'] as $nombre) {
            TipoTitulo::firstOrCreate(['nombre' => $nombre]);
        }
    }
}
