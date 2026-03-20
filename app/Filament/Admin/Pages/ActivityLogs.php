<?php

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class ActivityLogs extends Page
{
    protected static ?string $slug = 'logs';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'SYSTEM';

    protected string $view = 'filament.admin.pages.logs';

    protected static ?string $navigationLabel = 'Logs';

    protected static ?string $title = 'Logs';

    protected ?string $subheading = 'Audit trail of administrative and system events.';

    protected static ?int $navigationSort = 31;
}
