<x-filament-panels::page>
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/filament/shared/notifications.css') }}?v={{ @filemtime(public_path('css/filament/shared/notifications.css')) }}">
    @endpush

    @php
        $isPhysioPanel = filament()->getId() === 'physio';
        $isAdminPanel = filament()->getId() === 'admin';
        $usePcdActions = $isPhysioPanel || $isAdminPanel;
    @endphp

    @php
        $notifications = $this->notifications;
        $tabCounts = $this->tabCounts;
        $globalUnreadCount = $this->globalUnreadCount;
        $totalFilteredCount = $this->totalFilteredCount;
        $pinnedSecurityAlerts = $notifications
            ->filter(static fn ($notification): bool => $notification->type === 'security' && $notification->isUnread())
            ->values();
        $pinnedSecurityIds = $pinnedSecurityAlerts->pluck('id')->all();
        $grouped = $this->groupNotificationsByDate(
            $notifications->reject(static fn ($notification): bool => in_array($notification->id, $pinnedSecurityIds, true)),
        );

        $tabs = [
            'all'      => 'All',
            'unread'   => 'Unread',
            'system'   => 'System',
            'activity' => 'Activity',
        ];

        $dateRanges = [
            'today'      => 'Today',
            'this_week'  => 'This Week',
            'this_month' => 'This Month',
            'all_time'   => 'All Time',
            'custom'     => 'Custom',
        ];
    @endphp

    {{-- Modal Alpine flags live in Alpine.store so Livewire filter remorphs do not close open modals. --}}
    @script
    <script>
        (() => {
            const registerNotifModalsStore = () => {
                if (window.__theralinkNotifModalsStoreReady) {
                    return;
                }

                window.__theralinkNotifModalsStoreReady = true;
                Alpine.store('notifModals', {
                    deleteConfirmOpen: false,
                    deleteConfirming: false,
                    markAllConfirmOpen: false,
                    markAllConfirming: false,
                    detailModalOpen: false,
                });
            };

            if (window.Alpine) {
                registerNotifModalsStore();
            } else {
                document.addEventListener('alpine:init', registerNotifModalsStore);
            }
        })();
    </script>
    @endscript

    <div
        class="notif-page"
        x-data="{
            closeNotificationDetailModal() {
                $store.notifModals.detailModalOpen = false;
                $wire.closeNotificationDetail();
            },
        }"
        x-on:open-notification-detail.window="$store.notifModals.detailModalOpen = true"
        x-effect="document.body.style.overflow = ($store.notifModals.deleteConfirmOpen || $store.notifModals.markAllConfirmOpen || $store.notifModals.detailModalOpen) ? 'hidden' : ''"
    >
        <div class="notif-page__inner">
        @if (filament()->getId() === 'admin')
            <x-ui.admin-page-header
                :title="$this->panelTitle"
                :subtitle="$this->panelSubtitle"
            >
                @if ($globalUnreadCount > 0)
                    <x-slot:actions>
                        <button
                            type="button"
                            x-on:click="$store.notifModals.markAllConfirmOpen = true"
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit w-full! md:w-auto!"
                        >
                            <x-ui.icon name="check" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Mark all as read</span>
                        </button>
                    </x-slot:actions>
                @endif
            </x-ui.admin-page-header>
        @elseif (filament()->getId() === 'physio')
            <header class="notif-page__header">
                <div>
                    <h1 class="notif-page__title">{{ $this->panelTitle }}</h1>
                    <p class="notif-page__subtitle">{{ $this->panelSubtitle }}</p>
                </div>

                @if ($globalUnreadCount > 0)
                    <div class="notif-page__header-actions">
                        <button
                            type="button"
                            x-on:click="$store.notifModals.markAllConfirmOpen = true"
                            @class([
                                'pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit w-full! md:w-auto!' => $isPhysioPanel,
                                'notif-page__mark-all' => ! $isPhysioPanel,
                            ])
                        >
                            @if ($isPhysioPanel)
                                <x-ui.icon name="check" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Mark all as read</span>
                            @else
                                Mark all as read
                            @endif
                        </button>
                    </div>
                @endif
            </header>
        @else
            <header class="notif-page__header">
                <div class="notif-page__header-text">
                    <h1 class="notif-page__title">{{ $this->panelTitle }}</h1>
                    <p class="notif-page__subtitle">{{ $this->panelSubtitle }}</p>
                </div>

                @if ($globalUnreadCount > 0)
                    <div class="notif-page__header-actions">
                        <button
                            type="button"
                            x-on:click="$store.notifModals.markAllConfirmOpen = true"
                            @class([
                                'pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit w-full! md:w-auto!' => $isPhysioPanel,
                                'notif-page__mark-all' => ! $isPhysioPanel,
                            ])
                        >
                            @if ($isPhysioPanel)
                                <x-ui.icon name="check" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Mark all as read</span>
                            @else
                                Mark all as read
                            @endif
                        </button>
                    </div>
                @endif
            </header>
        @endif

            @if ($isPhysioPanel || $isAdminPanel)
                @php
                    $typeFilterOptions = [
                        'all' => 'All'.(($tabCounts['total'] ?? 0) > 0 ? ' ('.$tabCounts['total'].')' : ''),
                        'unread' => 'Unread'.(($tabCounts['unread'] ?? 0) > 0 ? ' ('.$tabCounts['unread'].')' : ''),
                        'system' => 'System'.(($tabCounts['system'] ?? 0) > 0 ? ' ('.$tabCounts['system'].')' : ''),
                        'activity' => 'Activity'.(($tabCounts['activity'] ?? 0) > 0 ? ' ('.$tabCounts['activity'].')' : ''),
                    ];
                @endphp
                <div class="notif-filters-dropdowns" aria-label="Notification filters">
                    <label class="notif-filters-dropdowns__field">
                        <span class="notif-filters-dropdowns__label">Type</span>
                        <select
                            class="notif-filter-select"
                            wire:change="setTab($event.target.value)"
                            wire:key="notif-type-filter-{{ $activeTab }}-{{ $tabCounts['total'] ?? 0 }}-{{ $tabCounts['unread'] ?? 0 }}"
                            aria-label="Filter by notification type"
                        >
                            @foreach ($typeFilterOptions as $tabKey => $tabLabel)
                                <option value="{{ $tabKey }}" @selected($activeTab === $tabKey)>
                                    {{ $tabLabel }}
                                </option>
                            @endforeach
                        </select>
                    </label>

                    <label class="notif-filters-dropdowns__field">
                        <span class="notif-filters-dropdowns__label">Period</span>
                        <select
                            class="notif-filter-select"
                            wire:change="setDateRange($event.target.value)"
                            aria-label="Filter by date period"
                        >
                            @foreach ($dateRanges as $rangeKey => $rangeLabel)
                                <option value="{{ $rangeKey }}" @selected($activeDateRange === $rangeKey)>
                                    {{ $rangeLabel }}
                                </option>
                            @endforeach
                        </select>
                    </label>

                    @if ($activeDateRange === 'custom')
                        <button
                            type="button"
                            wire:click="clearDateRange"
                            class="notif-date-clear"
                        >
                            <x-ui.icon name="x-mark" class="notif-date-clear__icon" />
                            Clear
                        </button>
                    @endif
                </div>
            @else
                <div class="notif-filter-tabs">
                    <button
                        type="button"
                        wire:click="setTab('all')"
                        wire:key="notif-tab-all"
                        class="notif-filter-tab {{ $activeTab === 'all' ? 'active' : '' }}"
                    >
                        All
                        @if (($tabCounts['total'] ?? 0) > 0)
                            <span class="notif-filter-tab__badge notif-filter-tab__badge--neutral">
                                {{ $tabCounts['total'] }}
                            </span>
                        @endif
                    </button>

                    <button
                        type="button"
                        wire:click="setTab('unread')"
                        wire:key="notif-tab-unread"
                        class="notif-filter-tab {{ $activeTab === 'unread' ? 'active' : '' }}"
                    >
                        Unread
                        @if (($tabCounts['unread'] ?? 0) > 0)
                            <span class="notif-filter-tab__badge notif-filter-tab__badge--unread">
                                {{ $tabCounts['unread'] }}
                            </span>
                        @endif
                    </button>

                    <button
                        type="button"
                        wire:click="setTab('system')"
                        wire:key="notif-tab-system"
                        class="notif-filter-tab {{ $activeTab === 'system' ? 'active' : '' }}"
                    >
                        System
                        @if (($tabCounts['system'] ?? 0) > 0)
                            <span class="notif-filter-tab__badge notif-filter-tab__badge--neutral">
                                {{ $tabCounts['system'] }}
                            </span>
                        @endif
                    </button>

                    <button
                        type="button"
                        wire:click="setTab('activity')"
                        wire:key="notif-tab-activity"
                        class="notif-filter-tab {{ $activeTab === 'activity' ? 'active' : '' }}"
                    >
                        Activity
                        @if (($tabCounts['activity'] ?? 0) > 0)
                            <span class="notif-filter-tab__badge notif-filter-tab__badge--neutral">
                                {{ $tabCounts['activity'] }}
                            </span>
                        @endif
                    </button>
                </div>

                <div class="notif-date-row">
                    @foreach ($dateRanges as $rangeKey => $rangeLabel)
                        <button
                            type="button"
                            class="notif-date-btn {{ $activeDateRange === $rangeKey ? 'active' : '' }}"
                            wire:click="setDateRange('{{ $rangeKey }}')"
                            wire:key="notif-date-{{ $rangeKey }}"
                        >
                            {{ $rangeLabel }}
                        </button>
                    @endforeach

                    @if ($activeDateRange === 'custom')
                        <button
                            type="button"
                            wire:click="clearDateRange"
                            class="notif-date-clear"
                        >
                            <x-ui.icon name="x-mark" class="notif-date-clear__icon" />
                            Clear
                        </button>
                    @endif
                </div>
            @endif

            @if ($activeDateRange !== 'all_time' && ($tabCounts['total'] ?? 0) === 0)
                <p class="notif-date-empty-hint">No notifications in this period.</p>
            @endif

            @if ($showCustomDateInputs)
                <div class="notif-custom-dates">
                    <div class="notif-custom-dates__field">
                        <label class="notif-custom-dates__label">From</label>
                        <input
                            type="date"
                            wire:model.live="customFrom"
                            aria-label="From date"
                        >
                    </div>
                    <div class="notif-custom-dates__field">
                        <label class="notif-custom-dates__label">To</label>
                        <input
                            type="date"
                            wire:model.live="customTo"
                            aria-label="To date"
                        >
                    </div>
                </div>
            @endif

            @if (count($selectedIds) > 0)
                <div class="notif-bulk-bar">
                    <span class="notif-bulk-bar__count">
                        @if ($selectAll)
                            All {{ $totalFilteredCount }} selected
                        @else
                            {{ count($selectedIds) }} selected
                        @endif
                    </span>
                    <button
                        type="button"
                        x-on:click="$store.notifModals.deleteConfirmOpen = true"
                        @class([
                            'pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit pcd-btn--compact' => $usePcdActions,
                            'notif-bulk-bar__btn notif-bulk-bar__btn--delete' => ! $usePcdActions,
                        ])
                    >
                        @if ($usePcdActions)
                            <x-ui.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Delete</span>
                        @else
                            <x-ui.icon name="trash" class="notif-bulk-bar__btn-icon" />
                            Delete
                        @endif
                    </button>
                    <button
                        type="button"
                        wire:click="cancelSelection"
                        @class([
                            'pcd-btn pcd-btn--ghost pcd-btn--section-edit pcd-btn--compact' => $usePcdActions,
                            'notif-bulk-bar__btn notif-bulk-bar__btn--deselect' => ! $usePcdActions,
                        ])
                    >
                        @if ($usePcdActions)
                            <span class="pcd-btn__label">Cancel</span>
                        @else
                            Cancel
                        @endif
                    </button>
                </div>
            @endif

            @if ($pinnedSecurityAlerts->isNotEmpty())
                <div wire:key="notif-pinned-security">
                    <div class="notif-section-label">Security alerts</div>
                    <div class="notif-list">
                        @foreach ($pinnedSecurityAlerts as $notification)
                            @include('filament.shared.pages.partials.notification-item', [
                                'notification' => $notification,
                                'isViewing' => (int) $this->viewingNotificationId === (int) $notification->id,
                            ])
                        @endforeach
                    </div>
                </div>
            @endif

            @forelse ($grouped as $dateLabel => $items)
                <div wire:key="notif-group-{{ $dateLabel }}">
                    <div class="notif-section-label">{{ $dateLabel }}</div>

                    <div class="notif-list">
                        @if ($loop->first && $notifications->isNotEmpty())
                            <div class="notif-select-all-row" wire:click="$toggle('selectAll')">
                                <input
                                    type="checkbox"
                                    wire:model.live="selectAll"
                                    wire:click.stop
                                    id="notif-select-all"
                                >
                                <label for="notif-select-all" style="cursor:pointer;margin:0;">
                                    @if ($selectAll)
                                        All {{ $totalFilteredCount }} selected
                                    @else
                                        Select all {{ $totalFilteredCount }} notifications
                                    @endif
                                </label>
                            </div>
                        @endif

                        @foreach ($items as $notification)
                            @include('filament.shared.pages.partials.notification-item', [
                                'notification' => $notification,
                                'isViewing' => (int) $this->viewingNotificationId === (int) $notification->id,
                            ])
                        @endforeach
                    </div>
                </div>
            @empty
                @if ($pinnedSecurityAlerts->isEmpty())
                <div class="notif-empty">
                    <x-ui.icon name="bell" class="notif-empty__icon" />
                    <p class="notif-empty__title">No notifications yet.</p>
                    <p class="notif-empty__subtitle">Notifications will appear here when there is activity.</p>
                </div>
                @endif
            @endforelse

            @if ($totalFilteredCount > 0)
                <div class="notif-pagination-wrap">
                    <x-ui.pagination-footer
                        wire:key="notif-pagination-{{ $activeTab }}-{{ $activeDateRange }}-{{ $this->currentPage }}"
                        :total="$totalFilteredCount"
                        :per-page="50"
                        :current-page="$this->currentPage"
                        :has-more="$this->currentPage < $this->lastPage"
                        :has-prev="$this->currentPage > 1"
                        :next-cursor="(string) ($this->currentPage + 1)"
                        :prev-cursor="(string) ($this->currentPage - 1)"
                        on-next="gotoPage"
                        on-prev="gotoPage"
                        label="notifications"
                    />
                </div>
            @endif
        </div>

        <x-confirm-modal
            title="Mark all as read?"
            subtitle="All {{ $globalUnreadCount }} unread notifications will be marked as read."
            alpine-show="$store.notifModals.markAllConfirmOpen"
            lock-when="$store.notifModals.markAllConfirming"
            dialog-id="notif-mark-all-read"
        >
            <p class="tm-confirm-text">
                This will mark all <strong class="tm-confirm-name">{{ $globalUnreadCount }}</strong>
                unread notification(s) as read. This cannot be undone.
            </p>

            <x-slot name="footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="$store.notifModals.markAllConfirming"
                    x-on:click="$store.notifModals.markAllConfirmOpen = false"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    x-bind:disabled="$store.notifModals.markAllConfirming"
                    x-on:click="
                        if ($store.notifModals.markAllConfirming) return;
                        $store.notifModals.markAllConfirming = true;
                        $wire.markAllAsRead().finally(() => {
                            $store.notifModals.markAllConfirming = false;
                            $store.notifModals.markAllConfirmOpen = false;
                        });
                    "
                >
                    <x-loading.busy-button
                        alpine-busy="$store.notifModals.markAllConfirming"
                        idle-label="Mark all as read"
                        busy-label="Marking…"
                    />
                </button>
            </x-slot>
        </x-confirm-modal>

        <x-confirm-modal
            title="Delete notifications?"
            subtitle="This action cannot be undone."
            alpine-show="$store.notifModals.deleteConfirmOpen"
            lock-when="$store.notifModals.deleteConfirming"
            dialog-id="notif-bulk-delete"
        >
            <p class="tm-confirm-text">
                @if ($selectAll)
                    Are you sure you want to permanently delete all
                    <strong class="tm-confirm-name">{{ $totalFilteredCount }}</strong>
                    notification(s)?
                @else
                    Are you sure you want to permanently delete
                    <strong class="tm-confirm-name">{{ count($selectedIds) }}</strong>
                    notification(s)?
                @endif
            </p>

            <x-slot name="footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="$store.notifModals.deleteConfirming"
                    x-on:click="$store.notifModals.deleteConfirmOpen = false"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--danger"
                    x-bind:disabled="$store.notifModals.deleteConfirming"
                    x-on:click="
                        if ($store.notifModals.deleteConfirming) return;
                        $store.notifModals.deleteConfirming = true;
                        $wire.bulkDelete().finally(() => {
                            $store.notifModals.deleteConfirming = false;
                            $store.notifModals.deleteConfirmOpen = false;
                        });
                    "
                >
                    <x-loading.busy-button
                        alpine-busy="$store.notifModals.deleteConfirming"
                        idle-label="Delete"
                        busy-label="Deleting…"
                    />
                </button>
            </x-slot>
        </x-confirm-modal>

        @include('filament.shared.pages.partials.notification-detail-modal')
    </div>
</x-filament-panels::page>
