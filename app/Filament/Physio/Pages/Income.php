<?php

namespace App\Filament\Physio\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Income extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Income Statement';

    protected static string|UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'income-statement';

    protected string $view = 'filament.physio.pages.income';

    public function getTitle(): string
    {
        return 'Income Statement';
    }

    public function getSubheading(): ?string
    {
        return 'Track your earnings and expenses to understand your clinic performance.';
    }
}

