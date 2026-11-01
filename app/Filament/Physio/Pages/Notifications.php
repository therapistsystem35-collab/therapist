<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Filament\Physio\Concerns\RequiresActiveTherapistSubscription;
use App\Filament\Shared\Pages\BaseNotificationsPage;
use BackedEnum;

class Notifications extends BaseNotificationsPage
{
    use RequiresActiveTherapistSubscription;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static ?int $navigationSort = 910;

    protected static string|\UnitEnum|null $navigationGroup = 'Account';

    public static function getSlug(?\Filament\Panel $panel = null): string
    {
        return 'notifications';
    }

    public function mount(): void
    {
        parent::mount();

    }
}
