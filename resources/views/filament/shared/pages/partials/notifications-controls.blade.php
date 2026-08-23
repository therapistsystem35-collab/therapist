@php
    $tabs = [
        'all' => 'All',
        'unread' => 'Unread',
        'system' => 'System',
        'activity' => 'Activity',
    ];

    $dateRanges = [
        'today' => 'Today',
        'this_week' => 'This Week',
        'this_month' => 'This Month',
        'all_time' => 'All Time',
        'custom' => 'Custom',
    ];

    $filtersActive = $activeTab !== 'all'
        || $activeDateRange !== 'all_time';

    $hasSelection = $hasSelection ?? false;
    $selectedCount = $selectedCount ?? 0;
@endphp

<section class="notif-controls notif-card" aria-label="Search, filter, and notification actions">
    <div class="notif-controls__row">
        <div class="notif-controls__left">
            <div class="notif-controls__search">
                <label class="sr-only" for="notif-search-input">Search notifications</label>
                <div class="notif-controls__search-field">
                    <x-heroicon-o-magnifying-glass class="notif-controls__search-icon" aria-hidden="true" />
                    <input
                        id="notif-search-input"
                        type="search"
                        wire:model.live.debounce.300ms="search"
                        placeholder="Search notifications…"
                        autocomplete="off"
                        class="notif-controls__search-input"
                    >
                    @if ($search !== '')
                        <button
                            type="button"
                            class="notif-controls__search-clear"
                            wire:click="$set('search', '')"
                            aria-label="Clear search"
                        >
                            <x-heroicon-o-x-mark class="notif-controls__search-clear-icon" aria-hidden="true" />
                        </button>
                    @endif
                </div>
            </div>

            <div class="notif-controls__filter">
                <button
                    type="button"
                    class="notif-controls__filter-trigger"
                    x-on:click="$store.notifUi.filtersOpen = ! $store.notifUi.filtersOpen"
                    x-bind:aria-expanded="$store.notifUi.filtersOpen ? 'true' : 'false'"
                    aria-controls="notif-filters-panel"
                    aria-label="Open notification filters"
                >
                    <x-heroicon-o-adjustments-horizontal class="notif-controls__filter-icon" aria-hidden="true" />
                    @if ($filtersActive)
                        <span class="notif-controls__filter-dot" aria-hidden="true"></span>
                    @endif
                </button>

                <div
                    id="notif-filters-panel"
                    class="notif-controls__dropdown"
                    x-show="$store.notifUi.filtersOpen"
                    x-cloak
                    x-transition:enter="transition ease-out duration-100"
                    x-transition:enter-start="opacity-0 scale-95"
                    x-transition:enter-end="opacity-100 scale-100"
                    x-transition:leave="transition ease-in duration-75"
                    x-transition:leave-start="opacity-100 scale-100"
                    x-transition:leave-end="opacity-0 scale-95"
                    x-on:click.outside="$store.notifUi.filtersOpen = false"
                    x-on:keydown.escape.window="$store.notifUi.filtersOpen = false"
                    role="region"
                    aria-label="Notification filters"
                >
                    <div class="notif-toolbar__groups">
                        <div class="notif-toolbar__group">
                            <span class="notif-toolbar__label" id="notif-type-filter-label">Type</span>
                            <div class="notif-period-pills" role="group" aria-labelledby="notif-type-filter-label">
                                @foreach ($tabs as $tabKey => $tabLabel)
                                    <button
                                        type="button"
                                        wire:click="setTab('{{ $tabKey }}')"
                                        wire:key="notif-tab-{{ $tabKey }}-{{ $tabCounts[$tabKey === 'all' ? 'total' : $tabKey] ?? 0 }}"
                                        @class(['is-active' => $activeTab === $tabKey])
                                    >
                                        {{ $tabLabel }}
                                        @php $count = $tabCounts[$tabKey === 'all' ? 'total' : $tabKey] ?? 0; @endphp
                                        @if ($count > 0)
                                            <span @class([
                                                'notif-pill-badge',
                                                'notif-pill-badge--unread' => $tabKey === 'unread',
                                            ])>{{ $count }}</span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        <div class="notif-toolbar__group">
                            <span class="notif-toolbar__label" id="notif-period-filter-label">Period</span>
                            <div class="notif-period-pills" role="group" aria-labelledby="notif-period-filter-label">
                                @foreach ($dateRanges as $rangeKey => $rangeLabel)
                                    <button
                                        type="button"
                                        wire:click="setDateRange('{{ $rangeKey }}')"
                                        wire:key="notif-date-{{ $rangeKey }}"
                                        @class(['is-active' => $activeDateRange === $rangeKey])
                                    >
                                        {{ $rangeLabel }}
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    @if ($activeDateRange === 'custom' || $showCustomDateInputs)
                        <div class="notif-toolbar__custom">
                            <div class="notif-custom-dates">
                                <div class="notif-custom-dates__field">
                                    <label class="notif-custom-dates__label" for="notif-custom-from">From</label>
                                    <input
                                        type="date"
                                        id="notif-custom-from"
                                        wire:model.live="customFrom"
                                        aria-label="From date"
                                    >
                                </div>
                                <div class="notif-custom-dates__field">
                                    <label class="notif-custom-dates__label" for="notif-custom-to">To</label>
                                    <input
                                        type="date"
                                        id="notif-custom-to"
                                        wire:model.live="customTo"
                                        aria-label="To date"
                                    >
                                </div>
                            </div>
                            @if ($activeDateRange === 'custom')
                                <button
                                    type="button"
                                    wire:click="clearDateRange"
                                    class="notif-date-clear"
                                >
                                    <x-ui.icon name="x-mark" class="notif-date-clear__icon" />
                                    Clear range
                                </button>
                            @endif
                        </div>
                    @endif

                    @if ($activeDateRange !== 'all_time' && ($tabCounts['total'] ?? 0) === 0)
                        <p class="notif-date-empty-hint">No notifications in this period.</p>
                    @endif
                </div>
            </div>
        </div>

        <div class="notif-controls__actions" aria-label="Notification actions">
            <button
                type="button"
                wire:click="bulkMarkAsRead"
                class="tm-btn tm-btn--compact tm-btn--secondary"
                @disabled(! $hasSelection)
                @if (! $hasSelection) aria-hidden="true" tabindex="-1" @endif
            >
                <x-ui.icon name="check" class="size-4" aria-hidden="true" />
                Mark read
            </button>

            @if ($hasSelection)
                <span class="notif-controls__selection-count">
                    @if ($selectAll)
                        All {{ $totalFilteredCount }} selected
                    @else
                        {{ $selectedCount }} selected
                    @endif
                </span>
                <button
                    type="button"
                    x-on:click="$store.notifModals.deleteConfirmOpen = true"
                    class="tm-btn tm-btn--compact tm-btn--danger"
                >
                    <x-ui.icon name="trash" class="size-4" aria-hidden="true" />
                    Delete
                </button>
                <button
                    type="button"
                    wire:click="cancelSelection"
                    class="tm-btn tm-btn--compact tm-btn--ghost"
                >
                    Cancel
                </button>
            @endif

            @if ($globalUnreadCount > 0)
                <button
                    type="button"
                    data-notifications-mark-all-read
                    x-on:click="$store.notifModals.markAllConfirmOpen = true"
                    class="tm-btn tm-btn--compact tm-btn--secondary"
                >
                    <x-ui.icon name="check" class="size-4" aria-hidden="true" />
                    Mark all as read
                </button>
            @endif
        </div>
    </div>

    @if (strlen(trim($search)) === 1)
        <p class="notif-controls__search-hint">Type at least 2 characters to search</p>
    @endif
</section>
