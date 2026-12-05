<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Filament\Support\Enums\Width;

class InventarioRegional extends Page
{
    protected static ?string $title = 'Inventario por regional';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.inventario-regional';

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }
}
