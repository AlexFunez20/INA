<x-filament-panels::page>
    @vite('resources/js/app.js')
    <div wire:ignore data-administracion="regionales" data-csrf="{{ csrf_token() }}"></div>
</x-filament-panels::page>
