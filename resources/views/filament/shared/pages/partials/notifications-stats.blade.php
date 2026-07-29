@php
    /** @var array{total: int, unread: int, system: int, activity: int} $tabCounts */
    $statItems = [
        'all' => [
            'label' => 'Total',
            'value' => $tabCounts['total'] ?? 0,
            'meta' => 'In selected period',
            'icon' => 'bell',
        ],
        'unread' => [
            'label' => 'Unread',
            'value' => $tabCounts['unread'] ?? 0,
            'meta' => 'Need your attention',
            'icon' => 'exclamation-circle',
            'modifier' => 'unread',
        ],
        'system' => [
            'label' => 'System',
            'value' => $tabCounts['system'] ?? 0,
            'meta' => 'Platform & security',
            'icon' => 'shield-exclamation',
        ],
        'activity' => [
            'label' => 'Activity',
            'value' => $tabCounts['activity'] ?? 0,
            'meta' => $this->activityStatMeta,
            'icon' => 'bolt',
        ],
    ];
@endphp

<section class="notif-stats" aria-label="Notification overview">
    @foreach ($statItems as $tabKey => $stat)
        <button
            type="button"
            wire:click="setTab('{{ $tabKey }}')"
            wire:key="notif-stat-{{ $tabKey }}-{{ $stat['value'] }}"
            @class([
                'notif-stat',
                'notif-stat--active' => $activeTab === $tabKey,
                'notif-stat--unread' => ($stat['modifier'] ?? null) === 'unread' && ($stat['value'] ?? 0) > 0,
            ])
            aria-pressed="{{ $activeTab === $tabKey ? 'true' : 'false' }}"
        >
            <div class="notif-stat__head">
                <p class="notif-stat__label">{{ $stat['label'] }}</p>
                <span @class([
                    'notif-stat__icon',
                    'notif-stat__icon--unread' => ($stat['modifier'] ?? null) === 'unread',
                ]) aria-hidden="true">
                    <x-ui.icon :name="$stat['icon']" class="notif-stat__icon-svg" />
                </span>
            </div>
            <p class="notif-stat__value">{{ number_format($stat['value']) }}</p>
            <p class="notif-stat__meta">{{ $stat['meta'] }}</p>
        </button>
    @endforeach
</section>
