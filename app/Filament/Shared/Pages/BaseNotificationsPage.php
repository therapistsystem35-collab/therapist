<?php

declare(strict_types=1);

namespace App\Filament\Shared\Pages;

use App\Domains\Notifications\DTO\NotificationFilterData;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Presenters\NotificationPresenter;
use App\Domains\Notifications\Services\NotificationService;
use Illuminate\Support\Carbon;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

abstract class BaseNotificationsPage extends Page
{
    public string $activeTab = 'all';

    public string $activeDateRange = 'all_time';

    public string $search = '';

    public ?string $customFrom = null;

    public ?string $customTo = null;

    public array $selectedIds = [];

    public bool $selectAll = false;

    public bool $showCustomDateInputs = false;

    public int $currentPage = 1;

    #[Locked]
    public ?int $viewingNotificationId = null;

    public const PER_PAGE = 50;

    protected string $view = 'filament.shared.pages.notifications';

    public function mount(): void
    {
        abort_unless(auth()->user() !== null, 403);
    }

    public function getNotificationsProperty(): Collection
    {
        $page = max(1, $this->currentPage);

        return app(NotificationService::class)->listForUser(
            (int) auth()->id(),
            new NotificationFilterData(
                tab: $this->activeTab,
                dateRange: $this->activeDateRange,
                customFrom: $this->customFrom,
                customTo: $this->customTo,
                search: $this->normalizedSearch(),
                limit: self::PER_PAGE,
                offset: ($page - 1) * self::PER_PAGE,
            ),
        );
    }

    public function getTotalFilteredCountProperty(): int
    {
        return app(NotificationService::class)->countFiltered(
            (int) auth()->id(),
            new NotificationFilterData(
                tab: $this->activeTab,
                dateRange: $this->activeDateRange,
                customFrom: $this->customFrom,
                customTo: $this->customTo,
                search: $this->normalizedSearch(),
            ),
        );
    }

    public function getLastPageProperty(): int
    {
        $total = $this->totalFilteredCount;

        return max(1, (int) ceil($total / self::PER_PAGE));
    }

    public function gotoPage(string|int $page): void
    {
        $page = max(1, (int) $page);
        $this->currentPage = min($page, $this->lastPage);
        $this->selectedIds = [];
        $this->selectAll = false;
    }

    public function nextPage(): void
    {
        $this->gotoPage($this->currentPage + 1);
    }

    public function prevPage(): void
    {
        $this->gotoPage($this->currentPage - 1);
    }

    /**
     * Counts for all four tabs scoped to the active date range.
     * Recomputed on every Livewire render (fresh when tab or date changes).
     *
     * @return array{total: int, unread: int, system: int, activity: int}
     */
    public function getTabCountsProperty(): array
    {
        return app(NotificationService::class)->countsByTab(
            (int) auth()->id(),
            new NotificationFilterData(
                tab: 'all',
                dateRange: $this->activeDateRange,
                customFrom: $this->customFrom,
                customTo: $this->customTo,
                search: $this->normalizedSearch(),
            ),
        );
    }

    /**
     * Unread count scoped to the active date range (matches the visible inbox).
     */
    public function getUnreadCountProperty(): int
    {
        return $this->tabCounts['unread'] ?? 0;
    }

    /**
     * Global unread count — used for "Mark all as read" regardless of filters.
     */
    public function getGlobalUnreadCountProperty(): int
    {
        return app(NotificationService::class)->unreadCount((int) auth()->id());
    }

    public function getPanelTitleProperty(): string
    {
        return 'Notifications';
    }

    public function getPanelSubtitleProperty(): string
    {
        return match (filament()->getId()) {
            'physio' => 'Alerts, updates, and activity for your practice.',
            'admin' => 'Platform alerts and system activity across TheraLink.',
            default => 'Your notifications and activity updates.',
        };
    }

    public function getActivityStatMetaProperty(): string
    {
        return match (filament()->getId()) {
            'patient' => 'Account updates',
            default => 'Practice updates',
        };
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
        $this->resetNotificationListWindow();
    }

    public function updatedSearch(): void
    {
        $this->resetNotificationListWindow();
    }

    private function normalizedSearch(): ?string
    {
        $term = trim($this->search);

        return strlen($term) >= 2 ? $term : null;
    }

    public function setDateRange(string $range): void
    {
        $this->activeDateRange = $range;
        $this->showCustomDateInputs = ($range === 'custom');
        $this->resetNotificationListWindow();

        if ($range !== 'custom') {
            $this->customFrom = null;
            $this->customTo = null;
        }
    }

    public function updatedCustomFrom(): void
    {
        $this->resetNotificationListWindowOnCustomDateChange();
    }

    public function updatedCustomTo(): void
    {
        $this->resetNotificationListWindowOnCustomDateChange();
    }

    public function clearDateRange(): void
    {
        $this->activeDateRange = 'all_time';
        $this->showCustomDateInputs = false;
        $this->customFrom = null;
        $this->customTo = null;
        $this->resetNotificationListWindow();
    }

    private function resetNotificationListWindow(): void
    {
        $this->currentPage = 1;
        $this->selectedIds = [];
        $this->selectAll = false;
    }

    private function resetNotificationListWindowOnCustomDateChange(): void
    {
        if ($this->activeDateRange !== 'custom') {
            return;
        }

        $this->resetNotificationListWindow();
    }

    public function markAsRead(int $id): void
    {
        app(NotificationService::class)->markAsRead($id, (int) auth()->id());
        $this->refreshNotificationState();
        $this->refreshSidebarBadge();
    }

    public function openNotificationDetail(int $id): void
    {
        $notification = app(NotificationService::class)->findForUser($id, (int) auth()->id());

        if ($notification === null) {
            throw new AuthorizationException('You are not allowed to view this notification.');
        }

        $shouldDownloadReadyExport = $this->shouldDownloadReadyExport($notification);

        if (NotificationPresenter::isUnread($notification)) {
            app(NotificationService::class)->markAsRead($id, (int) auth()->id());
            $this->refreshNotificationState();
            $this->refreshSidebarBadge();
        }

        if ($shouldDownloadReadyExport) {
            $this->viewingNotificationId = null;
            $this->dispatch('download-notification-export', url: (string) $notification->metadata['action_url']);

            return;
        }

        $this->viewingNotificationId = $id;
        $this->dispatch('open-notification-detail');
    }

    private function shouldDownloadReadyExport(Notification $notification): bool
    {
        if ((string) $notification->type !== SystemNotificationType::EXPORT_READY->value) {
            return false;
        }

        $actionUrl = $notification->metadata['action_url'] ?? null;

        if (! is_string($actionUrl) || trim($actionUrl) === '') {
            return false;
        }

        $expiresAt = $notification->metadata['action_expires_at'] ?? null;

        return $expiresAt === null
            || (is_string($expiresAt) && Carbon::parse($expiresAt)->isFuture());
    }

    /**
     * Sidebar nav badge is a separate Livewire component; ask it to re-render
     * so the unread count updates immediately after read/delete actions.
     */
    private function refreshSidebarBadge(): void
    {
        $this->dispatch('refresh-sidebar');
    }

    /**
     * Realtime inbox push (Echo → Livewire) — refetch list/counts without full reload.
     */
    #[On('notification-inbox-updated')]
    public function onNotificationInboxUpdated(): void
    {
        $this->refreshNotificationState();
        $this->refreshSidebarBadge();
    }

    /**
     * Bust computed-property caches so inbox rows and counts refresh without a full reload.
     */
    private function refreshNotificationState(): void
    {
        unset(
            $this->notifications,
            $this->tabCounts,
            $this->unreadCount,
            $this->globalUnreadCount,
            $this->totalFilteredCount,
            $this->lastPage,
            $this->viewingNotification,
        );
    }

    public function cancelSelection(): void
    {
        $this->selectedIds = [];
        $this->selectAll = false;
    }

    public function closeNotificationDetail(): void
    {
        $this->viewingNotificationId = null;
    }

    public function getViewingNotificationProperty(): ?Notification
    {
        if ($this->viewingNotificationId === null) {
            return null;
        }

        return app(NotificationService::class)->findForUser(
            $this->viewingNotificationId,
            (int) auth()->id(),
        );
    }

    public function markAllAsRead(): void
    {
        app(NotificationService::class)->markAllAsRead((int) auth()->id());
        $this->selectedIds = [];
        $this->selectAll = false;
        $this->refreshNotificationState();
        $this->refreshSidebarBadge();
    }

    public function bulkDelete(): void
    {
        if ($this->selectAll) {
            app(NotificationService::class)->deleteAllFiltered(
                (int) auth()->id(),
                new NotificationFilterData(
                    tab: $this->activeTab,
                    dateRange: $this->activeDateRange,
                    customFrom: $this->customFrom,
                    customTo: $this->customTo,
                    search: $this->normalizedSearch(),
                ),
            );
        } elseif (! empty($this->selectedIds)) {
            app(NotificationService::class)->bulkDelete(
                array_map('intval', $this->selectedIds),
                (int) auth()->id(),
            );
        }

        $this->selectedIds = [];
        $this->selectAll = false;
        $this->currentPage = 1;
        $this->refreshNotificationState();
        $this->refreshSidebarBadge();
    }

    public function bulkMarkAsRead(): void
    {
        if ($this->selectAll) {
            app(NotificationService::class)->markAllAsReadFiltered(
                (int) auth()->id(),
                new NotificationFilterData(
                    tab: $this->activeTab,
                    dateRange: $this->activeDateRange,
                    customFrom: $this->customFrom,
                    customTo: $this->customTo,
                    search: $this->normalizedSearch(),
                ),
            );
        } elseif (! empty($this->selectedIds)) {
            foreach ($this->selectedIds as $id) {
                app(NotificationService::class)->markAsRead((int) $id, (int) auth()->id());
            }
        }

        $this->selectedIds = [];
        $this->selectAll = false;
        $this->refreshNotificationState();
        $this->refreshSidebarBadge();
    }

    public function updatedSelectAll(bool $value): void
    {
        if ($value) {
            $this->selectedIds = $this->notifications
                ->pluck('id')
                ->map(fn ($id): string => (string) $id)
                ->toArray();
        } else {
            $this->selectedIds = [];
        }
    }

    public function updatedSelectedIds(): void
    {
        $total = $this->notifications->count();
        $this->selectAll = count($this->selectedIds) === $total && $total > 0;
    }

    /**
     * @return array<string, Collection<int, Notification>>
     */
    public function groupNotificationsByDate(Collection $notifications): array
    {
        $groups = [];

        foreach ($notifications as $notification) {
            /** @var Notification $notification */
            $createdAt = $notification->created_at;

            if ($createdAt->isToday()) {
                $groups['TODAY'][] = $notification;
            } elseif ($createdAt->isCurrentWeek()) {
                $groups['THIS WEEK'][] = $notification;
            } else {
                $groups['EARLIER'][] = $notification;
            }
        }

        $result = [];

        foreach (['TODAY', 'THIS WEEK', 'EARLIER'] as $label) {
            if (isset($groups[$label])) {
                $result[$label] = collect($groups[$label]);
            }
        }

        return $result;
    }

    public static function getNavigationBadge(): ?string
    {
        return null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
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

    public static function getNavigationLabel(): string
    {
        return 'Notifications';
    }
}
