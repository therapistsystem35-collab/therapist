<?php

declare(strict_types=1);

namespace App\Filament\Patient\Pages;

use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Filament\Concerns\InteractsWithNotificationInbox;
use BackedEnum;
use Filament\Pages\Page;

class Notifications extends Page
{
    use InteractsWithNotificationInbox;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static ?string $navigationLabel = 'Notifications';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.patient.pages.notifications';

    public function boot(INotificationService $notificationService): void
    {
        $this->bootNotificationInbox($notificationService);
    }

    public function mount(): void
    {
        abort_unless(auth()->user()?->isPatient(), 403);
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
