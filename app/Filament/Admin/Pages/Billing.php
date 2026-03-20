<?php

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Billing extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static string|UnitEnum|null $navigationGroup = 'BUSINESS';

    protected string $view = 'filament.admin.pages.billing';

    protected static ?string $title = 'Billing';

    protected ?string $subheading = 'Review invoices, payments, and revenue reporting.';

    protected static ?int $navigationSort = 21;
}
