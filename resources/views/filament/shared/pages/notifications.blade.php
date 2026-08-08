<x-filament-panels::page>
    @php
        $isPhysioPanel = filament()->getId() === 'physio';
        $isAdminPanel = filament()->getId() === 'admin';
        $isPatientPanel = filament()->getId() === 'patient';
        $usePcdActions = $isAdminPanel || $isPhysioPanel || $isPatientPanel;
    @endphp

    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/filament/shared/notifications.css') }}?v={{ @filemtime(public_path('css/filament/shared/notifications.css')) }}">
        @if ($isPatientPanel)
            <link rel="stylesheet" href="{{ asset('css/filament/Physio/Patient/patientCaseDetail.css') }}?v={{ @filemtime(public_path('css/filament/Physio/Patient/patientCaseDetail.css')) }}">
        @endif
    @endpush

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
                    broadcastModalOpen: false,
                    broadcastConfirmOpen: false,
                    broadcastSubmitting: false,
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
        class="notif-page fi-not-prose"
        x-data="{
            closeNotificationDetailModal() {
                $store.notifModals.detailModalOpen = false;
                $wire.closeNotificationDetail();
            },
            @if ($isAdminPanel)
            closeBroadcastModal() {
                if ($store.notifModals.broadcastSubmitting) return;
                $store.notifModals.broadcastConfirmOpen = false;
                $store.notifModals.broadcastModalOpen = false;
                $wire.resetBroadcastForm();
            },
            @endif
        }"
        x-on:open-notification-detail.window="$store.notifModals.detailModalOpen = true"
        @if ($isAdminPanel)
        x-on:open-broadcast-confirm.window="$store.notifModals.broadcastConfirmOpen = true"
        x-on:close-broadcast-modal.window="
            $store.notifModals.broadcastConfirmOpen = false;
            $store.notifModals.broadcastModalOpen = false;
            $store.notifModals.broadcastSubmitting = false;
        "
        @endif
        x-effect="document.body.style.overflow = ($store.notifModals.deleteConfirmOpen || $store.notifModals.markAllConfirmOpen || $store.notifModals.detailModalOpen || ($store.notifModals.broadcastModalOpen || false) || ($store.notifModals.broadcastConfirmOpen || false)) ? 'hidden' : ''"
    >
        <div class="notif-page__inner">
        @if (filament()->getId() === 'admin')
            <x-ui.admin-page-header
                :title="$this->panelTitle"
                :subtitle="$this->panelSubtitle"
            >
                {{-- Broadcast is anchored to this Admin Notifications header slot only — never inserted by DOM position relative to other nav/actions. --}}
                <x-slot:actions>
                    <div
                        class="notif-broadcast-header-actions"
                        data-admin-notifications-header-actions
                    >
                        <button
                            type="button"
                            data-admin-notifications-broadcast
                            x-on:click="$store.notifModals.broadcastModalOpen = true"
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                        >
                            <x-ui.icon name="megaphone" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Broadcast</span>
                        </button>
                        @if ($globalUnreadCount > 0)
                            <button
                                type="button"
                                data-admin-notifications-mark-all-read
                                x-on:click="$store.notifModals.markAllConfirmOpen = true"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit"
                            >
                                <x-ui.icon name="check" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Mark all as read</span>
                            </button>
                        @endif
                    </div>
                </x-slot:actions>
            </x-ui.admin-page-header>
        @elseif ($isPatientPanel)
            <x-ui.admin-page-header
                :title="$this->panelTitle"
                :subtitle="$this->panelSubtitle"
            >
                @if ($globalUnreadCount > 0)
                    <x-slot:actions>
                        <div class="notif-page__header-actions">
                            <button
                                type="button"
                                x-on:click="$store.notifModals.markAllConfirmOpen = true"
                                class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit w-full! md:w-auto!"
                            >
                                <x-ui.icon name="check" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                                <span class="pcd-btn__label">Mark all as read</span>
                            </button>
                        </div>
                    </x-slot:actions>
                @endif
            </x-ui.admin-page-header>
        @elseif ($isPhysioPanel)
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
                            class="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit w-full! md:w-auto!"
                        >
                            <x-ui.icon name="check" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                            <span class="pcd-btn__label">Mark all as read</span>
                        </button>
                    </div>
                @endif
            </header>
        @endif

            @include('filament.shared.pages.partials.notifications-stats')

            @include('filament.shared.pages.partials.notifications-toolbar')

            @php
                $selectedCount = count($selectedIds);
                $hasSelection = $selectedCount > 0;
            @endphp

            <div
                @class([
                    'notif-bulk-bar',
                    'notif-bulk-bar--idle' => ! $hasSelection,
                ])
                aria-label="Notification bulk actions"
            >
                <span class="notif-bulk-bar__count">
                    @if (! $hasSelection)
                        Select notifications to enable actions
                    @elseif ($selectAll)
                        All {{ $totalFilteredCount }} selected
                    @else
                        {{ $selectedCount }} selected
                    @endif
                </span>
                <button
                    type="button"
                    wire:click="bulkMarkAsRead"
                    @disabled(! $hasSelection)
                    @class([
                        'pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact' => $usePcdActions,
                        'notif-bulk-bar__btn notif-bulk-bar__btn--read' => ! $usePcdActions,
                    ])
                >
                    @if ($usePcdActions)
                        <x-ui.icon name="check" class="pcd-icon pcd-icon--sm" aria-hidden="true" />
                        <span class="pcd-btn__label">Mark read</span>
                    @else
                        <x-ui.icon name="check" class="notif-bulk-bar__btn-icon" />
                        Mark read
                    @endif
                </button>
                <button
                    type="button"
                    x-on:click="$store.notifModals.deleteConfirmOpen = true"
                    @disabled(! $hasSelection)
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
                    @disabled(! $hasSelection)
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

            <section class="notif-inbox" aria-label="Notification inbox">
            @if ($pinnedSecurityAlerts->isNotEmpty())
                <div wire:key="notif-pinned-security">
                    <div class="notif-section-label">Security alerts</div>
                    <div class="notif-list notif-card">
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

                    <div class="notif-list notif-card">
                        @if ($loop->first && $notifications->isNotEmpty())
                            <div class="notif-select-all-row" wire:click="$toggle('selectAll')">
                                <label class="notif-checkbox notif-checkbox--select-all" wire:click.stop>
                                    <input
                                        type="checkbox"
                                        wire:model.live="selectAll"
                                        id="notif-select-all"
                                        aria-label="Select all notifications"
                                    >
                                    <span class="notif-checkbox__box" aria-hidden="true"></span>
                                </label>
                                <label for="notif-select-all" class="notif-select-all-row__label">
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
                <div class="notif-empty notif-card">
                    <div class="notif-empty__icon-wrap" aria-hidden="true">
                        <x-ui.icon name="bell" class="notif-empty__icon" />
                    </div>
                    <p class="notif-empty__title">No notifications yet</p>
                    <p class="notif-empty__subtitle">Notifications will appear here when there is activity on your account.</p>
                </div>
                @endif
            @endforelse
            </section>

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

        @if ($isAdminPanel && $this instanceof \App\Filament\Admin\Pages\Notifications)
            @include('filament.admin.pages.partials.broadcast-notification-modal')
        @endif
    </div>
</x-filament-panels::page>
