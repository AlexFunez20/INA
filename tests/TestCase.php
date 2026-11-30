<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    /**
     * Las rutas de la API exigen sesión. Las pruebas que usan base de datos entran como la
     * administradora; las que prueban el inicio de sesión ponen esto en false.
     */
    protected bool $autenticado = true;

    protected function setUp(): void
    {
        parent::setUp();

        if ($this->autenticado && in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            Sanctum::actingAs(User::factory()->create());
        }
    }
}