@php
    $notifications = $this->getNotifications;
    $unreadCount = $this->getUnreadCount;

    $tabs = [
        'all' => 'All',
        'unread' => 'Unread',
        'system' => 'System',
        'activity' => 'Activity',
    ];
@endphp

<div class="notifications-page">
    <div class="notifications-header">
        <div>
            <p class="notifications-header__subtitle">
                Stay updated with patient activity, case changes, and system alerts.
            </p>
        </div>
        @if ($unreadCount > 0)
            <div class="notification-actions">
                <button
                    type="button"
                    class="mark-all-btn"
                    wire:click="markAllRead"
                    wire:loading.attr="disabled"
                    wire:target="markAllRead"
                >
                    Mark all as read
                </button>
            </div>
        @endif
    </div>

    <div class="notification-filters" role="tablist" aria-label="Notification filters">
        @foreach ($tabs as $tabKey => $tabLabel)
            <button
                type="button"
                role="tab"
                class="filter {{ $filter === $tabKey ? 'active' : '' }}"
                wire:click="$set('filter', '{{ $tabKey }}')"
                wire:key="notification-filter-{{ $tabKey }}"
                aria-selected="{{ $filter === $tabKey ? 'true' : 'false' }}"
            >
                {{ $tabLabel }}
                @if ($tabKey === 'unread' && $unreadCount > 0)
                    <span class="filter-badge">{{ $unreadCount }}</span>
                @endif
            </button>
        @endforeach
    </div>

    @if ($notifications->isEmpty())
        <div class="empty-notifications">
            <div class="empty-notifications__icon-wrap" aria-hidden="true">
                <x-heroicon-o-bell class="empty-notifications__icon" />
            </div>
            <h3>No notifications yet.</h3>
        </div>
    @else
        <div class="notification-list">
            @foreach ($notifications as $notification)
                @php
                    $isSystem = $this->isSystemNotificationType($notification->type);
                    $isUnread = $notification->status === 'unread';
                @endphp
                <article
                    wire:key="notification-{{ $notification->id }}"
                    class="notification-item {{ $isUnread ? 'notification-item--unread' : '' }}"
                    wire:click="markRead({{ $notification->id }})"
                    role="button"
                    tabindex="0"
                    @keydown.enter.prevent="$wire.markRead({{ $notification->id }})"
                >
                    @if ($isUnread)
                        <span class="notification-item__dot" aria-hidden="true"></span>
                    @endif

                    <div class="notification-item__icon-wrap notification-item__icon-wrap--{{ $isSystem ? 'system' : 'activity' }}">
                        @if ($isSystem)
                            <x-heroicon-o-bell class="notification-item__icon" />
                        @else
                            <x-heroicon-o-user class="notification-item__icon" />
                        @endif
                    </div>

                    <div class="notification-content">
                        <p class="notification-title">{{ $notification->title }}</p>
                        <p class="notification-text">{{ $notification->message }}</p>
                        <p class="notification-time">{{ $notification->created_at?->diffForHumans() }}</p>
                    </div>
                </article>
            @endforeach
        </div>
    @endif
</div>
