<?php

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Therapists extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = 'MANAGEMENT';

    protected string $view = 'filament.admin.pages.therapists';

    protected static ?string $title = 'Therapists';

    protected ?string $subheading = 'Manage therapist accounts, profiles, and access across the organization.';

    protected static ?int $navigationSort = 10;
}
