<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

class SystemErrors extends Page
{
    protected static ?string $slug = 'errors';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    protected static string|UnitEnum|null $navigationGroup = 'SYSTEM';

    protected string $view = 'filament.admin.pages.errors';

    protected static ?string $navigationLabel = 'Errors';

    protected static ?string $title = 'Errors';

    protected static ?int $navigationSort = 30;

    /** @var array<string, string> */
    protected array $extraBodyAttributes = [
        'class' => 'system-errors-page',
    ];

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }
}
