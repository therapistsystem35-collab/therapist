@php
    /** @var \App\Domains\Notifications\Models\Notification $notification */
    $isSecurity = $isSecurity ?? ($notification->type === 'security');
    $severity = $severity ?? ($notification->severity ?? ($isSecurity ? 'danger' : 'default'));
    $isUnread = $isUnread ?? $notification->isUnread();
    $isSelected = $isSelected ?? in_array((string) $notification->id, array_map('strval', $selectedIds ?? []));
@endphp

<div
    class="notif-item notif-item--{{ $severity }} {{ $isSecurity ? 'notif-item--security' : '' }} {{ $isUnread ? 'unread' : '' }} {{ $isSelected ? 'selected' : '' }}"
    wire:key="notif-item-{{ $notification->id }}"
    role="button"
    tabindex="0"
    wire:click="openNotificationDetail({{ $notification->id }})"
>
    <div class="notif-checkbox">
        <input
            type="checkbox"
            wire:model.live="selectedIds"
            value="{{ $notification->id }}"
            wire:click.stop
        >
    </div>

    <div class="notif-icon notif-icon--{{ $severity }} {{ $isSecurity ? 'notif-icon--security' : '' }}">
        @if ($isSecurity)
            <x-ui.icon name="shield-exclamation" />
        @else
            @switch($severity)
                @case('danger')
                    <x-ui.icon name="exclamation-circle" />
                    @break
                @case('warning')
                    <x-ui.icon name="exclamation-triangle" />
                    @break
                @case('success')
                    <x-ui.icon name="check-circle" />
                    @break
                @default
                    <x-ui.icon name="bell" />
            @endswitch
        @endif
    </div>

    <div class="notif-item__body">
        <div class="notif-title-row">
            <p class="notif-title">{{ $notification->title }}</p>
            @if ($isSecurity && $isUnread)
                <span class="notif-security-badge">Security alert</span>
            @endif
        </div>
        <p class="notif-body">{{ $notification->displayBody() }}</p>
        <p class="notif-time">{{ $notification->created_at->diffForHumans() }}</p>
    </div>

    @if ($isUnread)
        <span class="notif-unread-dot" aria-hidden="true"></span>
    @endif
</div>
