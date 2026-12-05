<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * El sistema lo usa una sola persona, la administradora. No hay registro de usuarios:
 * esta es la única forma de crearla. Se crea solo si todavía no hay ningún usuario.
 * Los datos salen del .env (ADMIN_NOMBRE, ADMIN_EMAIL y ADMIN_PASSWORD).
 */
class AdministradoraSeeder extends Seeder
{
    public function run(): void
    {
        if (User::query()->exists()) {
            return;
        }

        $password = env('ADMIN_PASSWORD', 'Cambiar.2026');

        User::create([
            'name' => env('ADMIN_NOMBRE', 'Administradora INA'),
            'email' => env('ADMIN_EMAIL', 'admin@ina.hn'),
            'password' => $password,
            'rol' => 'administrador_general',
        ]);

        if (! env('ADMIN_PASSWORD')) {
            $this->command?->warn('Se usó la contraseña por defecto de la administradora. Cámbiela al entrar.');
        }
    }
}