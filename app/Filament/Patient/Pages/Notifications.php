<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Filament\Shared\Pages\BaseNotificationsPage;
use BackedEnum;
use UnitEnum;

class Notifications extends BaseNotificationsPage
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static ?int $navigationSort = 5;

    protected static string|UnitEnum|null $navigationGroup = null;

    public static function getSlug(?\Filament\Panel $panel = null): string
    {
        return 'notifications';
    }

    public function mount(): void
    {
        parent::mount();

        abort_unless(auth()->user()?->isPatient(), 403);
    }
}
