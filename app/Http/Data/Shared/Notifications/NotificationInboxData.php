<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\Notifications;

use App\Domains\Notifications\DTO\NotificationInboxPageData;
use App\Domains\Notifications\Models\Notification;
use Spatie\LaravelData\Data;

/** GET /api/me/notifications: one page of the inbox. The controller adds `meta` beside `data`. */
final class NotificationInboxData extends Data
{
    /**
     * @param  list<NotificationRowData>  $rows
     */
    public function __construct(
        public array $rows,
        public NotificationCountsData $counts,
        public int $globalUnread,
    ) {}

    public static function forPage(NotificationInboxPageData $page): self
    {
        return new self(
            rows: $page->rows->map(static fn (Notification $row): NotificationRowData => NotificationRowData::forNotification($row))->values()->all(),
            counts: NotificationCountsData::from($page->counts),
            globalUnread: $page->globalUnread,
        );
    }
}
