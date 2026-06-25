<x-filament::page>
    <link href="{{ asset('css/filament/Patient/Pages/notifications.css') }}?v={{ @filemtime(public_path('css/filament/Patient/Pages/notifications.css')) }}" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@3.26.0/dist/tabler-icons.min.css">

    @php
        $notifications = $this->getNotifications;
        $unreadCount   = $this->getUnreadCount;

        $tabs = [
            'all'      => 'All',
            'unread'   => 'Unread',
            'system'   => 'System',
            'activity' => 'Activity',
        ];

        $datePresets = [
            'today'  => 'Today',
            'week'   => 'This Week',
            'month'  => 'This Month',
            'all'    => 'All Time',
            'custom' => 'Custom',
        ];
    @endphp

    <div class="ntf-page">

        {{-- Zone 1 — Header --}}
        <div class="ntf-header">
            <h1 class="ntf-header__title">Notifications</h1>
            @if ($unreadCount > 0)
                <button wire:click="markAllRead" class="ntf-header__mark-all">
                    Mark all as read
                </button>
            @endif
        </div>

        {{-- Zone 2 — Filter tabs --}}
        <div class="ntf-tabs">
            @foreach ($tabs as $tabKey => $tabLabel)
                <button
                    type="button"
                    class="ntf-tab {{ $filter === $tabKey ? 'ntf-tab--active' : '' }}"
                    wire:click="setFilter('{{ $tabKey }}')"
                    wire:key="ntf-tab-{{ $tabKey }}"
                >
                    {{ $tabLabel }}
                    @if ($tabKey === 'unread' && $unreadCount > 0)
                        <span class="ntf-tab__badge">{{ $unreadCount }}</span>
                    @endif
                </button>
            @endforeach
        </div>

        {{-- Zone 3 — Date bar --}}
        <div class="ntf-date-bar">
            @foreach ($datePresets as $presetKey => $presetLabel)
                <button
                    type="button"
                    class="ntf-date-btn {{ $presetKey === 'custom' ? 'ntf-date-btn--custom' : '' }} {{ $datePreset === $presetKey ? 'ntf-date-btn--active' : '' }}"
                    wire:click="setDatePreset('{{ $presetKey }}')"
                    wire:key="ntf-date-{{ $presetKey }}"
                >
                    {{ $presetLabel }}
                </button>
            @endforeach

            <div x-data x-show="$wire.datePreset === 'custom'" class="ntf-date-custom" x-cloak>
                <input type="date"
                       wire:model.live="fromDate"
                       wire:change="setCustomDateRange($event.target.value, '{{ $toDate ?? '' }}')"
                       class="ntf-date-input"
                       placeholder="From">
                <input type="date"
                       wire:model.live="toDate"
                       wire:change="setCustomDateRange('{{ $fromDate ?? '' }}', $event.target.value)"
                       class="ntf-date-input"
                       placeholder="To">
            </div>
        </div>

        {{-- Zone 4 — Bulk action bar --}}
        @if (count($selectedIds) > 0)
            <div class="ntf-bulk-bar">
                <span class="ntf-bulk-bar__count">{{ count($selectedIds) }} selected</span>
                <button wire:click="markAllRead" class="ntf-bulk-bar__btn ntf-bulk-bar__btn--read">
                    Mark read
                </button>
                <button wire:click="deleteSelected"
                        wire:confirm="Delete {{ count($selectedIds) }} notification(s)? This cannot be undone."
                        class="ntf-bulk-bar__btn ntf-bulk-bar__btn--delete">
                    Delete
                </button>
                <button wire:click="clearSelection" class="ntf-bulk-bar__btn ntf-bulk-bar__btn--clear">
                    Clear
                </button>
            </div>
        @endif

        {{-- Zone 5 — Notification list --}}
        @php $grouped = $this->groupNotificationsByDate($notifications); @endphp

        @forelse ($grouped as $dateLabel => $items)
            <div class="ntf-group">
                <div class="ntf-group__label">{{ $dateLabel }}</div>

                @foreach ($items as $notification)
                    @php
                        $severity   = $this->getSeverity($notification->type);
                        $isUnread   = $notification->status === 'unread';
                        $isExpanded = $expandedId === $notification->id;
                        $isSelected = in_array($notification->id, $selectedIds);
                    @endphp

                    <div class="ntf-item ntf-item--{{ $severity }} {{ $isUnread ? 'ntf-item--unread' : '' }} {{ $isExpanded ? 'ntf-item--expanded' : '' }}"
                         wire:key="ntf-{{ $notification->id }}">

                        {{-- Checkbox --}}
                        <input type="checkbox"
                               class="ntf-item__checkbox"
                               wire:click="toggleSelect({{ $notification->id }})"
                               @checked($isSelected)>

                        {{-- Severity icon --}}
                        <div class="ntf-item__icon ntf-item__icon--{{ $severity }}">
                            @if ($severity === 'critical')
                                <i class="ti ti-alert-circle"></i>
                            @elseif ($severity === 'warning')
                                <i class="ti ti-alert-triangle"></i>
                            @elseif ($severity === 'info')
                                <i class="ti ti-info-circle"></i>
                            @else
                                <i class="ti ti-bell"></i>
                            @endif
                        </div>

                        {{-- Body --}}
                        <div class="ntf-item__body" wire:click="toggleExpand({{ $notification->id }})">
                            <div class="ntf-item__title {{ $isUnread ? 'ntf-item__title--unread' : '' }}">
                                {{ $notification->title }}
                            </div>
                            <div class="ntf-item__message {{ $isExpanded ? '' : 'ntf-item__message--truncated' }}">
                                {{ $notification->message }}
                            </div>
                            @if ($isExpanded)
                                <div class="ntf-item__timestamp">
                                    {{ $notification->created_at->format('M d, Y — g:i A') }}
                                </div>
                            @else
                                <div class="ntf-item__time">
                                    {{ $notification->created_at->diffForHumans() }}
                                </div>
                            @endif
                        </div>

                        {{-- Unread dot --}}
                        @if ($isUnread)
                            <div class="ntf-item__dot"></div>
                        @endif

                    </div>
                @endforeach
            </div>
        @empty
            <div class="ntf-empty">
                <i class="ti ti-bell-off ntf-empty__icon"></i>
                <p class="ntf-empty__title">
                    @if ($filter === 'unread') You're all caught up.
                    @elseif ($filter === 'system') No system alerts.
                    @elseif ($filter === 'activity') No activity yet.
                    @else No notifications yet.
                    @endif
                </p>
                <p class="ntf-empty__sub">Notifications will appear here when there is activity.</p>
            </div>
        @endforelse

        {{-- Load more --}}
        @if ($notifications->count() >= $limit)
            <div class="ntf-load-more">
                <button wire:click="loadMore" class="ntf-load-more__btn">
                    Load more
                </button>
            </div>
        @endif

    </div>
</x-filament::page>
