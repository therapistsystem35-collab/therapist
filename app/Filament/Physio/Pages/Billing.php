<?php

namespace App\Filament\Physio\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Billing extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $navigationLabel = 'Billing';

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'billing';

    protected string $view = 'filament.physio.pages.billing';

    public function getTitle(): string
    {
        return 'Billing';
    }

    public function getSubheading(): ?string
    {
        return null;
    }
}
