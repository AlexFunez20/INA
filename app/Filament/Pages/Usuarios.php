<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class Usuarios extends Page
{
    protected static ?string $title = 'Usuarios';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.usuarios';
}
