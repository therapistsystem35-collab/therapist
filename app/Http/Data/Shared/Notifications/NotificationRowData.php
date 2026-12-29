<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\Notifications;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Presenters\NotificationPresenter;
use Spatie\LaravelData\Data;

/** One notification in the inbox list (keys in camelCase, as the inbox always read them). */
final class NotificationRowData extends Data
{
    public function __construct(
        public string $id,
        public string $title,
        public string $preview,
        public string $from,
        public string $type,
        public bool $unread,
        /** ISO 8601 */
        public string $createdAt,
        public string $dateLabel,
        public string $fullDate,
        /** TODAY, THIS WEEK or EARLIER */
        public string $group,
        public bool $exportReady,
        public bool $exportFailed,
    ) {}

    public static function forNotification(Notification $notification): self
    {
        $created = $notification->created_at ?? now();
        $type = (string) $notification->type;

        if ($created->isToday()) {
            $dateLabel = $created->format('g:i A');
            $group = 'TODAY';
        } else {
            $dateLabel = $created->isCurrentYear() ? $created->format('M j') : $created->format(DisplayDate::FORMAT);
            $group = $created->isCurrentWeek() ? 'THIS WEEK' : 'EARLIER';
        }

        return new self(
            id: EncryptedId::encode((int) $notification->id),
            title: (string) $notification->title,
            preview: NotificationPresenter::body($notification),
            from: NotificationPresenter::senderName($notification),
            type: $type,
            unread: NotificationPresenter::isUnread($notification),
            createdAt: $created->toIso8601String(),
            dateLabel: $dateLabel,
            fullDate: $created->format('M d, Y g:i A'),
            group: $group,
            exportReady: $type === SystemNotificationType::EXPORT_READY->value,
            exportFailed: $type === SystemNotificationType::EXPORT_FAILED->value,
        );
    }
}
