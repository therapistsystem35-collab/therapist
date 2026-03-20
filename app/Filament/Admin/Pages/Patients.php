<?php

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Patients extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'MANAGEMENT';

    protected string $view = 'filament.admin.pages.patients';

    protected static ?string $title = 'Patients';

    protected ?string $subheading = 'View and organize patient records linked to the platform.';

    protected static ?int $navigationSort = 11;
}
