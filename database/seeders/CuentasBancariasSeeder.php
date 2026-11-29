<?php

namespace Database\Seeders;

use App\Models\CuentaBancaria;
use Illuminate\Database\Seeder;

class CuentasBancariasSeeder extends Seeder
{
    public function run(): void
    {
        $cuentas = [
            'valor_tierra' => ['nombre' => 'Fondo de Tierras', 'numero_cuenta' => '02-001-000031-4'],
            'gastos_admon' => ['nombre' => 'Gastos Administrativos', 'numero_cuenta' => '02-001-000085-4'],
            'otros_ingresos' => ['nombre' => 'Otros Ingresos', 'numero_cuenta' => '02-001-000013-4'],
        ];

        foreach ($cuentas as $concepto => $datos) {
            CuentaBancaria::firstOrCreate(['concepto' => $concepto], $datos + ['banco' => 'BANADESA']);
        }
    }
}
