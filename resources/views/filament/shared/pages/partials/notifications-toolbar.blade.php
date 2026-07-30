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
@endphp

<section class="notif-toolbar notif-card" aria-label="Notification filters">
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
</section>
