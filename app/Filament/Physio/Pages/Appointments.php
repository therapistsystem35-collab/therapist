<?php

namespace App\Filament\Physio\Pages;

use BackedEnum;
use Filament\Pages\Page;

class Appointments extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationLabel = 'Appointments';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.physio.pages.appointments';

    public function getTitle(): string
    {
        return 'Appointments';
    }

    public function getSubheading(): ?string
    {
        return 'View and manage your schedule in one place.';
    }
}
