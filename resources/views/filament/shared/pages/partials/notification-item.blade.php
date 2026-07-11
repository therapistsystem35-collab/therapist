@php
    /** @var \App\Domains\Notifications\Models\Notification $notification */
    $isUnread = $isUnread ?? $notification->isUnread();
    $isSelected = $isSelected ?? in_array((string) $notification->id, array_map('strval', $selectedIds ?? []));
@endphp

<div
    class="notif-item {{ $isUnread ? 'unread' : '' }} {{ $isSelected ? 'selected' : '' }}"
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

    <div class="notif-item__body">
        <div class="notif-title-row">
            <p class="notif-title">{{ $notification->title }}</p>
            <span class="notif-badge">{{ $notification->displayTypeLabel() }}</span>
            @if ($isUnread)
                <span class="notif-badge notif-badge--status">Unread</span>
            @endif
        </div>
        <p class="notif-body">{{ $notification->displayBody() }}</p>
        <p class="notif-time">{{ $notification->created_at->diffForHumans() }}</p>
    </div>

    @if ($isUnread)
        <span class="notif-unread-dot" aria-hidden="true"></span>
    @endif
</div>
