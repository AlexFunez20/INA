<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdministradoraSeeder extends Seeder
{
    public function run(): void
    {
        $produccion = app()->environment('production');
        $email = $produccion ? User::CORREO_ADMINISTRATIVO : env('ADMIN_EMAIL', User::CORREO_ADMINISTRATIVO);
        $password = env('ADMIN_PASSWORD');

        if (! $produccion && User::query()->exists()) {
            return;
        }

        if ($produccion && (! is_string($password) || mb_strlen(trim($password)) < 6)) {
            $this->command?->warn('Configurá ADMIN_PASSWORD con al menos 6 caracteres para crear la cuenta administrativa.');

            return;
        }

        User::withTrashed()->firstOrCreate(['email' => $email], [
            'name' => env('ADMIN_NOMBRE', 'Administración INA'),
            'password' => $password ?: 'Cambiar.2026',
            'rol' => 'administrador_general',
        ]);
    }
}
