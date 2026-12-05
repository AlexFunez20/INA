<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;

class Regionales extends Page
{
    protected static ?string $title = 'Regionales';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.regionales';
}
