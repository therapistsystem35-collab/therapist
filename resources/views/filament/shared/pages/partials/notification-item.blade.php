@php
    /** @var \App\Domains\Notifications\Models\Notification $notification */
    $isUnread = $isUnread ?? $notification->isUnread();
    $isSelected = $isSelected ?? in_array((string) $notification->id, array_map('strval', $selectedIds ?? []), true);
    $isViewing = (bool) ($isViewing ?? false);

    $fromLabel = $notification->displaySenderName();

    $created = $notification->created_at;
    if ($created->isToday()) {
        $dateLabel = $created->format('g:i A');
    } elseif ($created->isCurrentYear()) {
        $dateLabel = $created->format('M j');
    } else {
        $dateLabel = $created->format('M j, Y');
    }

    $preview = trim((string) $notification->displayBody());
@endphp

<div
    class="notif-item {{ $isUnread ? 'unread' : '' }} {{ $isSelected || $isViewing ? 'selected' : '' }}"
    wire:key="notif-item-{{ $notification->id }}"
    role="button"
    tabindex="0"
    wire:click="openNotificationDetail({{ $notification->id }})"
    wire:keydown.enter.prevent="openNotificationDetail({{ $notification->id }})"
    aria-label="{{ $isUnread ? 'Unread notification: ' : 'Notification: ' }}{{ $notification->title }}"
>
    <div class="notif-item__controls" wire:click.stop>
        <label class="notif-checkbox">
            <input
                type="checkbox"
                wire:model.live="selectedIds"
                value="{{ $notification->id }}"
                wire:click.stop
                aria-label="Select notification"
            >
            <span class="notif-checkbox__box" aria-hidden="true"></span>
        </label>

        @if ($isUnread)
            <button
                type="button"
                class="notif-item__mark-read"
                wire:click.stop="markAsRead({{ $notification->id }})"
                wire:keydown.stop.prevent
                wire:loading.attr="disabled"
                wire:target="markAsRead({{ $notification->id }})"
                title="Mark as read"
                aria-label="Mark notification as read"
            >
                <svg
                    class="notif-item__mark-read-icon"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.75"
                    aria-hidden="true"
                >
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                </svg>
            </button>
        @else
            <span class="notif-item__mark-read notif-item__mark-read--spacer" aria-hidden="true"></span>
        @endif
    </div>

    <span class="notif-item__unread-marker" aria-hidden="true"></span>

    <span class="notif-item__from" title="{{ $fromLabel }}">{{ $fromLabel }}</span>

    <div class="notif-item__main">
        <span class="notif-item__subject">{{ $notification->title }}</span>
        @if ($preview !== '')
            <span class="notif-item__sep" aria-hidden="true">—</span>
            <span class="notif-item__preview">{{ $preview }}</span>
        @endif
    </div>

    <time
        class="notif-item__date"
        datetime="{{ $created->toIso8601String() }}"
        title="{{ $created->format('M d, Y g:i A') }}"
    >{{ $dateLabel }}</time>
</div>
