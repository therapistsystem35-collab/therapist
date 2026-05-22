<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Templates extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static string|UnitEnum|null $navigationGroup = 'MANAGEMENT';

    protected static ?string $navigationLabel = 'Templates';

    protected static ?string $slug = 'templates';

    protected string $view = 'filament.admin.pages.templates';

    protected static ?string $title = 'Templates';

    protected static ?int $navigationSort = 12;

    public function getSubheading(): ?string
    {
        return 'Manage system-wide assessment and intake form templates.';
    }
}
