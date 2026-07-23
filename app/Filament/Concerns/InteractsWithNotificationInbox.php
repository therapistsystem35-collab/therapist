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

    public int $limit = 20;
    public string $datePreset = 'all';
    public ?string $fromDate = null;
    public ?string $toDate = null;
    public array $selectedIds = [];
    public ?int $expandedId = null;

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
        [$from, $to] = match ($this->datePreset) {
            'today'  => [today()->format('Y-m-d'), today()->format('Y-m-d')],
            'week'   => [now()->startOfWeek()->format('Y-m-d'), now()->format('Y-m-d')],
            'month'  => [now()->startOfMonth()->format('Y-m-d'), now()->format('Y-m-d')],
            'custom' => [$this->fromDate, $this->toDate],
            default  => [null, null],
        };

        $notifications = $this->notificationService->getFiltered(
            (int) auth()->id(),
            $this->limit,
            $from,
            $to,
        );

        return match ($this->filter) {
            'unread' => $notifications
                ->filter(fn (Notification $notification): bool => $notification->status === 'unread')
                ->values(),
            'system' => $notifications
                ->filter(fn (Notification $notification): bool => $this->isSystemNotificationType($notification->type))
                ->values(),
            'activity' => $notifications
                ->filter(fn (Notification $notification): bool => $notification->type === null || ! $this->isSystemNotificationType($notification->type))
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
        $this->dispatch('refresh-sidebar');
    }

    public function markAllRead(): void
    {
        $this->notificationService->markAllAsRead((int) auth()->id());

        unset($this->getNotifications, $this->getUnreadCount);
        $this->dispatch('refresh-sidebar');
    }

    public function setFilter(string $filter): void
    {
        $this->filter = $filter;

        unset($this->getNotifications);
    }

    public function loadMore(): void
    {
        $this->limit += 20;

        unset($this->getNotifications);
    }

    public function setDatePreset(string $preset): void
    {
        if (! in_array($preset, ['today', 'week', 'month', 'all', 'custom'], true)) {
            return;
        }

        $this->datePreset = $preset;

        if ($preset !== 'custom') {
            $this->fromDate = null;
            $this->toDate = null;
        }

        unset($this->getNotifications);
    }

    public function setCustomDateRange(string $from, string $to): void
    {
        $this->fromDate = $from;
        $this->toDate = $to;
        $this->datePreset = 'custom';

        unset($this->getNotifications);
    }

    public function toggleSelect(int $id): void
    {
        $key = array_search($id, $this->selectedIds, true);

        if ($key !== false) {
            unset($this->selectedIds[$key]);
            $this->selectedIds = array_values($this->selectedIds);
        } else {
            $this->selectedIds[] = $id;
        }
    }

    public function selectAllVisible(): void
    {
        $this->selectedIds = $this->getNotifications->pluck('id')->all();
    }

    public function clearSelection(): void
    {
        $this->selectedIds = [];
    }

    public function deleteSelected(): void
    {
        if ($this->selectedIds === []) {
            return;
        }

        $this->notificationService->deleteSelected($this->selectedIds, (int) auth()->id());

        $this->selectedIds = [];

        unset($this->getNotifications, $this->getUnreadCount);
        $this->dispatch('refresh-sidebar');
    }

    public function toggleExpand(int $id): void
    {
        if ($this->expandedId === $id) {
            $this->expandedId = null;
        } else {
            $this->expandedId = $id;
            $this->markRead($id);
        }
    }

    public function groupNotificationsByDate(Collection $notifications): array
    {
        $groups = [];

        foreach ($notifications as $notification) {
            $createdAt = $notification->created_at;

            if ($createdAt->isToday()) {
                $groups['Today'][] = $notification;
            } elseif ($createdAt->isYesterday()) {
                $groups['Yesterday'][] = $notification;
            } elseif ($createdAt->isCurrentWeek()) {
                $groups['This Week'][] = $notification;
            } else {
                $groups['Older'][] = $notification;
            }
        }

        $result = [];
        foreach (['Today', 'Yesterday', 'This Week', 'Older'] as $label) {
            if (isset($groups[$label])) {
                $result[$label] = collect($groups[$label]);
            }
        }

        return $result;
    }

    public function getSeverity(string $type): string
    {
        return match ($type) {
            'storage_full', 'subscription_expired', 'account_suspended' => 'critical',
            'storage_95', 'patient_limit_reached', 'subscription_expiry_1d', 'subscription_expiry_7d' => 'warning',
            'storage_80', 'account_reactivated', 'referral_gift_granted' => 'info',
            default => 'activity',
        };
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
        return 'danger';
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
