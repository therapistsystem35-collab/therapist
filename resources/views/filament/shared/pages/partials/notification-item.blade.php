@php
    /** @var \App\Domains\Notifications\Models\Notification $notification */
    $isUnread = $isUnread ?? \App\Domains\Notifications\Presenters\NotificationPresenter::isUnread($notification);
    $isSelected = $isSelected ?? in_array((string) $notification->id, array_map('strval', $selectedIds ?? []), true);
    $isViewing = (bool) ($isViewing ?? false);

    $fromLabel = \App\Domains\Notifications\Presenters\NotificationPresenter::senderName($notification);

    $created = $notification->created_at;
    if ($created->isToday()) {
        $dateLabel = $created->format('g:i A');
    } elseif ($created->isCurrentYear()) {
        $dateLabel = $created->format('M j');
    } else {
        $dateLabel = $created->format('M j, Y');
    }

    $preview = trim((string) \App\Domains\Notifications\Presenters\NotificationPresenter::body($notification));
    $type = (string) $notification->type;
    $isExportReady = $type === \App\Domains\Notifications\Enums\System\SystemNotificationType::EXPORT_READY->value;
    $isExportFailed = $type === \App\Domains\Notifications\Enums\System\SystemNotificationType::EXPORT_FAILED->value;
    $exportToneClass = $isExportReady ? 'notif-item--export-ready' : ($isExportFailed ? 'notif-item--export-failed' : '');
@endphp

<div
    @class([
        'notif-item',
        $exportToneClass => $exportToneClass !== '',
        'unread' => $isUnread,
        'selected' => $isSelected || $isViewing,
    ])
    wire:key="notif-item-{{ $notification->id }}"
    role="button"
    tabindex="0"
    wire:click="openNotificationDetail({{ $notification->id }})"
    wire:keydown.enter.prevent="openNotificationDetail({{ $notification->id }})"
    aria-label="{{ $isUnread ? 'Unread notification: ' : 'Notification: ' }}{{ $notification->title }}"
>
    <div class="notif-item__controls" x-on:click.stop>
        <label class="notif-checkbox">
            <input
                type="checkbox"
                wire:model.live="selectedIds"
                value="{{ $notification->id }}"
                x-on:click.stop
                aria-label="Select notification"
            >
            <span class="notif-checkbox__box" aria-hidden="true"></span>
        </label>
    </div>

    <span class="notif-item__from" title="{{ $fromLabel }}">{{ $fromLabel }}</span>

    <div class="notif-item__main">
        <span class="notif-item__subject">
            @if ($isExportReady || $isExportFailed)
                <span class="notif-item__type-icon" aria-hidden="true">
                    <x-ui.icon :name="$isExportReady ? 'download' : 'exclamation-triangle'" />
                </span>
            @endif
            <span>{{ $notification->title }}</span>
        </span>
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

    <span class="notif-item__trail" aria-hidden="true">
        <x-ui.icon name="chevron-right" class="notif-item__trail-icon" />
    </span>
</div>
