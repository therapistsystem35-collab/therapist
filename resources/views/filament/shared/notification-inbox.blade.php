@php
    $notifications = $this->getNotifications;
    $unreadCount = $this->getUnreadCount;

    $tabs = [
        'all'      => 'All',
        'unread'   => 'Unread',
        'system'   => 'System',
        'activity' => 'Activity',
    ];

    $datePresets = [
        'today' => 'Today',
        'week'  => 'This Week',
        'month' => 'This Month',
        'all'   => 'All Time',
        'custom'=> 'Custom',
    ];
@endphp

<div class="notifications-page">

    {{-- Zone 1 — Header --}}
    <div class="notif-header">
        <h1 class="notif-header__title">Notifications</h1>
        @if ($unreadCount > 0)
            <button wire:click="markAllRead" class="notif-header__mark-all">
                Mark all as read
            </button>
        @endif
    </div>

    {{-- Zone 2 — Filter tabs --}}
    <div class="notif-tabs">
        @foreach ($tabs as $tabKey => $tabLabel)
            <button
                type="button"
                class="notif-tab {{ $filter === $tabKey ? 'notif-tab--active' : '' }}"
                wire:click="setFilter('{{ $tabKey }}')"
                wire:key="notif-tab-{{ $tabKey }}"
            >
                {{ $tabLabel }}
                @if ($tabKey === 'unread' && $unreadCount > 0)
                    <span class="notif-tab__badge">{{ $unreadCount }}</span>
                @endif
            </button>
        @endforeach
    </div>

    {{-- Zone 3 — Date bar --}}
    <div class="notif-date-bar">
        @foreach ($datePresets as $presetKey => $presetLabel)
            <button
                type="button"
                class="notif-date-btn {{ $presetKey === 'custom' ? 'notif-date-btn--custom' : '' }} {{ $datePreset === $presetKey ? 'notif-date-btn--active' : '' }}"
                wire:click="setDatePreset('{{ $presetKey }}')"
                wire:key="notif-date-{{ $presetKey }}"
            >
                {{ $presetLabel }}
            </button>
        @endforeach

        <div x-data x-show="$wire.datePreset === 'custom'" class="notif-date-custom" x-cloak>
            <input type="date"
                   wire:model.live="fromDate"
                   wire:change="setCustomDateRange($event.target.value, '{{ $toDate ?? '' }}')"
                   class="notif-date-input"
                   placeholder="From">
            <input type="date"
                   wire:model.live="toDate"
                   wire:change="setCustomDateRange('{{ $fromDate ?? '' }}', $event.target.value)"
                   class="notif-date-input"
                   placeholder="To">
        </div>
    </div>

    {{-- Zone 4 — Bulk action bar --}}
    @if (count($selectedIds) > 0)
        <div class="notif-bulk-bar">
            <span class="notif-bulk-bar__count">{{ count($selectedIds) }} selected</span>
            <button wire:click="markAllRead" class="notif-bulk-bar__btn notif-bulk-bar__btn--read">
                Mark read
            </button>
            <button wire:click="deleteSelected"
                    wire:confirm="Delete {{ count($selectedIds) }} notification(s)? This cannot be undone."
                    class="notif-bulk-bar__btn notif-bulk-bar__btn--delete">
                Delete
            </button>
            <button wire:click="clearSelection" class="notif-bulk-bar__btn notif-bulk-bar__btn--clear">
                Clear
            </button>
        </div>
    @endif

    {{-- Zone 5 — Notification list --}}
    @php $grouped = $this->groupNotificationsByDate($notifications); @endphp

    @forelse ($grouped as $dateLabel => $items)
        <div class="notif-group">
            <div class="notif-group__label">{{ $dateLabel }}</div>

            @foreach ($items as $notification)
                @php
                    $severity   = $this->getSeverity($notification->type);
                    $isUnread   = $notification->status === 'unread';
                    $isExpanded = $expandedId === $notification->id;
                    $isSelected = in_array($notification->id, $selectedIds);
                @endphp

                <div class="notif-item notif-item--{{ $severity }} {{ $isUnread ? 'notif-item--unread' : '' }} {{ $isExpanded ? 'notif-item--expanded' : '' }}"
                     wire:key="notif-{{ $notification->id }}">

                    {{-- Checkbox --}}
                    <input type="checkbox"
                           class="notif-item__checkbox"
                           wire:click="toggleSelect({{ $notification->id }})"
                           @checked($isSelected)>

                    {{-- Severity icon --}}
                    <div class="notif-item__icon notif-item__icon--{{ $severity }}">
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
                    <div class="notif-item__body" wire:click="toggleExpand({{ $notification->id }})">
                        <div class="notif-item__title {{ $isUnread ? 'notif-item__title--unread' : '' }}">
                            {{ $notification->title }}
                        </div>
                        <div class="notif-item__message {{ $isExpanded ? '' : 'notif-item__message--truncated' }}">
                            {{ $notification->message }}
                        </div>
                        @if ($isExpanded)
                            <div class="notif-item__timestamp">
                                {{ $notification->created_at->format('M d, Y — g:i A') }}
                            </div>
                        @else
                            <div class="notif-item__time">
                                {{ $notification->created_at->diffForHumans() }}
                            </div>
                        @endif
                    </div>

                    {{-- Unread dot --}}
                    @if ($isUnread)
                        <div class="notif-item__dot"></div>
                    @endif

                </div>
            @endforeach
        </div>
    @empty
        <div class="notif-empty">
            <i class="ti ti-bell-off notif-empty__icon"></i>
            <p class="notif-empty__title">
                @if ($filter === 'unread') You're all caught up.
                @elseif ($filter === 'system') No system alerts.
                @elseif ($filter === 'activity') No activity yet.
                @else No notifications yet.
                @endif
            </p>
            <p class="notif-empty__sub">Notifications will appear here when there is activity.</p>
        </div>
    @endforelse

    {{-- Load more --}}
    @if ($notifications->count() >= $limit)
        <div class="notif-load-more">
            <button wire:click="loadMore" class="notif-load-more__btn">
                Load more
            </button>
        </div>
    @endif

</div>
