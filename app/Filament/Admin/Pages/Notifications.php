<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

class Notifications extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static string|UnitEnum|null $navigationGroup = 'SYSTEM';

    protected string $view = 'filament.admin.pages.notifications';

    protected static ?string $title = 'Notifications';

    protected static ?int $navigationSort = 32;

    /** @var array<string, string> */
    protected array $extraBodyAttributes = [
        'class' => 'notifications-admin-page',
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
