<?php

declare(strict_types=1);

namespace App\Filament\Physio\Pages;

use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Filament\Concerns\InteractsWithNotificationInbox;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

class Notifications extends Page
{
    use InteractsWithNotificationInbox;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static ?string $navigationLabel = 'Notifications';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.physio.pages.notifications';

    public function boot(INotificationService $notificationService): void
    {
        $this->bootNotificationInbox($notificationService);
    }

    public function getTitle(): string
    {
        return 'Notifications';
    }

    public function getHeading(): ?string
    {
        return null;
    }

    public function getSubheading(): ?string
    {
        return null;
    }
}
