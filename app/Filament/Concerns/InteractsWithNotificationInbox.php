<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;
use App\Domains\Notifications\Enums\Discipline\PhysioNotificationType;
use App\Domains\Notifications\Enums\NotificationType;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

trait InteractsWithNotificationInbox
{
    public string $filter = 'all';

    protected INotificationService $notificationService;

    public function bootNotificationInbox(INotificationService $notificationService): void
    {
        $this->notificationService = $notificationService;
    }

    public function mount(): void
    {
        abort_unless(auth()->user() !== null, 403);
    }

    #[Computed]
    public function getNotifications(): Collection
    {
        $notifications = $this->notificationService->getForUser((int) auth()->id(), 50);

        return match ($this->filter) {
            'unread' => $notifications
                ->filter(fn (Notification $notification): bool => $notification->status === 'unread')
                ->values(),
            'system' => $notifications
                ->filter(function (Notification $notification): bool {
                    $type = $this->resolveNotificationType($notification->type);

                    return $type !== null && $type->isSystemAlert();
                })
                ->values(),
            'activity' => $notifications
                ->filter(function (Notification $notification): bool {
                    $type = $this->resolveNotificationType($notification->type);

                    return $type !== null && ! $type->isSystemAlert();
                })
                ->values(),
            default => $notifications,
        };
    }

    #[Computed]
    public function getUnreadCount(): int
    {
        return $this->notificationService->countUnread((int) auth()->id());
    }

    public function markRead(int $id): void
    {
        $this->notificationService->markAsRead($id, (int) auth()->id());

        unset($this->getNotifications, $this->getUnreadCount);
    }

    public function markAllRead(): void
    {
        $this->notificationService->markAllAsRead((int) auth()->id());

        unset($this->getNotifications, $this->getUnreadCount);
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();

        if ($user === null) {
            return null;
        }

        $count = app(INotificationService::class)->countUnread((int) $user->id);

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'primary';
    }

    public function isSystemNotificationType(string $type): bool
    {
        $resolved = $this->resolveNotificationType($type);

        return $resolved !== null && $resolved->isSystemAlert();
    }

    private function resolveNotificationType(string $value): ?NotificationType
    {
        return SystemNotificationType::tryFrom($value)
            ?? ClinicalNotificationType::tryFrom($value)
            ?? PhysioNotificationType::tryFrom($value);
    }
}
