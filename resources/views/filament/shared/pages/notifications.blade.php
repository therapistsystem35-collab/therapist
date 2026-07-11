<x-filament-panels::page>
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/filament/shared/notifications.css') }}?v={{ @filemtime(public_path('css/filament/shared/notifications.css')) }}">
        @if (filament()->getId() === 'physio')
            <link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}">
        @endif
        <link rel="stylesheet" href="{{ asset('css/filament/form-modal.css') }}?v={{ @filemtime(public_path('css/filament/form-modal.css')) }}">
        <link rel="stylesheet" href="{{ asset('css/filament/shared/pagination-footer.css') }}?v={{ @filemtime(public_path('css/filament/shared/pagination-footer.css')) }}">
    @endpush

    @php
        $isPhysioPanel = filament()->getId() === 'physio';
    @endphp

    @php
        $notifications = $this->notifications;
        $tabCounts = $this->tabCounts;
        $unreadCount = $tabCounts['unread'] ?? 0;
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

    <div
        class="notif-page"
        x-data="{
            deleteConfirmOpen: false,
            deleteConfirming: false,
            markAllConfirmOpen: false,
            markAllConfirming: false,
            detailModalOpen: false,
        }"
        x-on:open-notification-detail.window="detailModalOpen = true"
        x-effect="document.body.style.overflow = (deleteConfirmOpen || markAllConfirmOpen || detailModalOpen) ? 'hidden' : ''"
    >
        <div class="notif-page__inner">
        @if (filament()->getId() === 'admin')
            <x-ui.admin-page-header
                :title="$this->panelTitle"
                :subtitle="$this->panelSubtitle"
            >
                @if ($unreadCount > 0)
                    <x-slot:actions>
                        <button
                            type="button"
                            x-on:click="markAllConfirmOpen = true"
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
                    </x-slot:actions>
                @endif
            </x-ui.admin-page-header>
        @elseif (filament()->getId() === 'physio')
            <header class="notif-page__header">
                <div>
                    <h1 class="notif-page__title">{{ $this->panelTitle }}</h1>
                    <p class="notif-page__subtitle">{{ $this->panelSubtitle }}</p>
                </div>

                @if ($unreadCount > 0)
                    <div class="notif-page__header-actions">
                        <button
                            type="button"
                            x-on:click="markAllConfirmOpen = true"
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

                @if ($unreadCount > 0)
                    <div class="notif-page__header-actions">
                        <button
                            type="button"
                            x-on:click="markAllConfirmOpen = true"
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
                        wire:click="bulkMarkAsRead"
                        @class([
                            'pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact' => $isPhysioPanel,
                            'notif-bulk-bar__btn notif-bulk-bar__btn--read' => ! $isPhysioPanel,
                        ])
                    >
                        @if ($isPhysioPanel)
                            <x-ui.icon name="check" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Mark as read</span>
                        @else
                            <x-ui.icon name="check" class="notif-bulk-bar__btn-icon" />
                            Mark as read
                        @endif
                    </button>
                    <button
                        type="button"
                        x-on:click="deleteConfirmOpen = true"
                        @class([
                            'pcd-btn pcd-btn--secondary pcd-btn--secondary-red pcd-btn--section-edit pcd-btn--compact' => $isPhysioPanel,
                            'notif-bulk-bar__btn notif-bulk-bar__btn--delete' => ! $isPhysioPanel,
                        ])
                    >
                        @if ($isPhysioPanel)
                            <x-ui.icon name="trash" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Delete</span>
                        @else
                            <x-ui.icon name="trash" class="notif-bulk-bar__btn-icon" />
                            Delete
                        @endif
                    </button>
                    <button
                        type="button"
                        wire:click="$set('selectedIds', [])"
                        @class([
                            'pcd-btn pcd-btn--ghost pcd-btn--section-edit pcd-btn--compact' => $isPhysioPanel,
                            'notif-bulk-bar__btn notif-bulk-bar__btn--deselect' => ! $isPhysioPanel,
                        ])
                    >
                        @if ($isPhysioPanel)
                            <span class="pcd-btn__label">Clear</span>
                        @else
                            Clear
                        @endif
                    </button>
                </div>
            @endif

            @if ($pinnedSecurityAlerts->isNotEmpty())
                <div class="notif-pinned-section" wire:key="notif-pinned-security">
                    <p class="notif-pinned-section__label">
                        <x-ui.icon name="shield-exclamation" class="notif-pinned-section__icon" />
                        Security alerts
                    </p>
                    @foreach ($pinnedSecurityAlerts as $notification)
                        @include('filament.shared.pages.partials.notification-item', [
                            'notification' => $notification,
                            'isSecurity' => true,
                        ])
                    @endforeach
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

            {{-- Load More --}}
            @if ($loadedCount < $totalFilteredCount)
                <div class="notif-load-more-wrap">
                    <button
                        wire:click="loadMore"
                        wire:loading.attr="disabled"
                        wire:target="loadMore"
                        type="button"
                        @class([
                            'pcd-btn pcd-btn--secondary pcd-btn--section-edit' => $isPhysioPanel,
                            'notif-load-more-btn' => ! $isPhysioPanel,
                        ])
                    >
                        <span wire:loading.remove wire:target="loadMore">
                            @if ($isPhysioPanel)
                                <span class="pcd-btn__label">
                                    Load more
                                    ({{ $loadedCount }} of {{ $totalFilteredCount }})
                                </span>
                            @else
                                Load more
                                <span class="notif-load-more-btn__count">
                                    ({{ $loadedCount }} of {{ $totalFilteredCount }})
                                </span>
                            @endif
                        </span>
                        <span wire:loading wire:target="loadMore">
                            @if ($isPhysioPanel)
                                <span class="pcd-btn__label">Loading&hellip;</span>
                            @else
                                Loading&hellip;
                            @endif
                        </span>
                    </button>
                </div>
            @endif

            {{-- All loaded indicator --}}
            @if ($totalFilteredCount > 0 && $loadedCount >= $totalFilteredCount)
                <p class="notif-all-loaded">
                    All {{ $totalFilteredCount }} notifications loaded
                </p>
            @endif
        </div>

        <x-confirm-modal
            title="Mark all as read?"
            subtitle="All {{ $unreadCount }} unread notifications will be marked as read."
            alpine-show="markAllConfirmOpen"
            lock-when="markAllConfirming"
            dialog-id="notif-mark-all-read"
        >
            <p class="tm-confirm-text">
                This will mark all <strong class="tm-confirm-name">{{ $unreadCount }}</strong>
                unread notification(s) as read. This cannot be undone.
            </p>

            <x-slot name="footer">
                <button
                    type="button"
                    class="tm-btn tm-btn--cancel"
                    x-bind:disabled="markAllConfirming"
                    x-on:click="markAllConfirmOpen = false"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--primary"
                    x-bind:disabled="markAllConfirming"
                    x-on:click="
                        if (markAllConfirming) return;
                        markAllConfirming = true;
                        $wire.markAllAsRead().finally(() => {
                            markAllConfirming = false;
                            markAllConfirmOpen = false;
                        });
                    "
                >
                    <x-loading.busy-button
                        alpine-busy="markAllConfirming"
                        idle-label="Mark all as read"
                        busy-label="Marking…"
                    />
                </button>
            </x-slot>
        </x-confirm-modal>

        <x-confirm-modal
            title="Delete notifications?"
            subtitle="This action cannot be undone."
            alpine-show="deleteConfirmOpen"
            lock-when="deleteConfirming"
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
                    x-bind:disabled="deleteConfirming"
                    x-on:click="deleteConfirmOpen = false"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    class="tm-btn tm-btn--danger"
                    x-bind:disabled="deleteConfirming"
                    x-on:click="
                        if (deleteConfirming) return;
                        deleteConfirming = true;
                        $wire.bulkDelete().finally(() => {
                            deleteConfirming = false;
                            deleteConfirmOpen = false;
                        });
                    "
                >
                    <x-loading.busy-button
                        alpine-busy="deleteConfirming"
                        idle-label="Delete"
                        busy-label="Deleting…"
                    />
                </button>
            </x-slot>
        </x-confirm-modal>

        @include('filament.shared.pages.partials.notification-detail-modal')
    </div>
</x-filament-panels::page>
