<?php

namespace App\Providers\Filament;

use App\Filament\Pages\AccesoAdministracion;
use App\Filament\Pages\HistorialCambios;
use App\Filament\Pages\InventarioRegional;
use App\Filament\Pages\InicioAdministrativo;
use App\Filament\Pages\OperacionesRegionales;
use App\Filament\Pages\Regionales;
use App\Filament\Pages\Usuarios;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdministracionPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('administracion')
            ->path('admin')
            ->login(AccesoAdministracion::class)
            ->profile(\App\Filament\Pages\PerfilAdministracion::class)
            ->brandName('INA-Gestión Agraria Admin')
            ->favicon(fn () => asset('favicon.ico').'?v=ina-emblema')
            ->colors(['primary' => Color::hex('#28634f')])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.estilo-ina'))
            ->pages([InicioAdministrativo::class, Regionales::class, Usuarios::class, InventarioRegional::class, HistorialCambios::class, OperacionesRegionales::class])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }
}
