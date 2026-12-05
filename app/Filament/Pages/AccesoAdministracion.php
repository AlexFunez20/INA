<?php

namespace App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Auth\Pages\Login;
use Filament\Schemas\Components\Component;

class AccesoAdministracion extends Login
{
    public function getHeading(): string
    {
        return 'Acceso administrativo';
    }

    public function getSubheading(): string
    {
        return 'Gestión de oficinas regionales y cuentas del Instituto Nacional Agrario.';
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->label('Correo electrónico');
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->label('Contraseña');
    }

    protected function getRememberFormComponent(): Component
    {
        return parent::getRememberFormComponent()->label('Recordar sesión');
    }

    protected function getAuthenticateFormAction(): Action
    {
        return parent::getAuthenticateFormAction()->label('Iniciar sesión');
    }
}
