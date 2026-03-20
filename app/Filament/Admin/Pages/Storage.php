<?php

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Storage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-server';

    protected static string|UnitEnum|null $navigationGroup = 'SYSTEM';

    protected string $view = 'filament.admin.pages.storage';

    protected static ?string $title = 'Storage';

    protected ?string $subheading = 'Monitor file storage usage and capacity across the system.';

    protected static ?int $navigationSort = 30;
}
