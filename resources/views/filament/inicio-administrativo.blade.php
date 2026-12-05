<x-filament-panels::page>
    <section class="ina-home" aria-labelledby="ina-home-title">
        <h2 id="ina-home-title">Administración de Gestión Agraria</h2>
        <p>Creá una regional, asignale personal y consultá su inventario.</p>
    </section>
    <div class="ina-home-grid">
        <x-filament::section heading="Regionales">
            <p>Registrá las oficinas que administran los expedientes.</p>
            <x-filament::button :href="\App\Filament\Pages\Regionales::getUrl(['crear' => 1])" tag="a">
                Nueva regional
            </x-filament::button>
        </x-filament::section>
        <x-filament::section heading="Usuarios">
            <p>Creá cuentas y asigná a cada persona su regional y su rol.</p>
            <x-filament::button :href="\App\Filament\Pages\Usuarios::getUrl(['crear' => 1])" tag="a">
                Nuevo usuario
            </x-filament::button>
        </x-filament::section>
        <x-filament::section heading="Inventario por regional">
            <p>Consultá los títulos, el estado de los expedientes y el saldo de cartera.</p>
            <x-filament::button :href="\App\Filament\Pages\InventarioRegional::getUrl()" tag="a">
                Consultar inventario
            </x-filament::button>
        </x-filament::section>
    </div>
</x-filament-panels::page>
