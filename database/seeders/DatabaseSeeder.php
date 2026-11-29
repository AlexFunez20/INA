<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CatalogosSeeder::class,
            // Jose Daniel agrega aquí el seeder de la administradora.
            CuentasBancariasSeeder::class,
        ]);
    }
}
