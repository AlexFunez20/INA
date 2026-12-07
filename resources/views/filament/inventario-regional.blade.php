<x-filament-panels::page>
    @vite('resources/js/app.js')
    <div wire:ignore data-inventario-regional data-csrf="{{ csrf_token() }}"></div>
</x-filament-panels::page>
