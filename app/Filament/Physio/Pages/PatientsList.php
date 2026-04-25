<?php

namespace App\Filament\Physio\Pages;

use BackedEnum;
use Filament\Pages\Page;

class PatientsList extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Patients';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'patients';

    protected string $view = 'filament.physio.pages.patients';

    public function getTitle(): string
    {
        return 'Patients';
    }

    public function getSubheading(): ?string
    {
        return 'Manage and track all your patients.';
    }
}

