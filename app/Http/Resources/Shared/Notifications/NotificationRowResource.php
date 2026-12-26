<?php

declare(strict_types=1);

namespace App\Http\Resources\Shared\Notifications;

use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Presenters\NotificationPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One inbox row. `group` is TODAY, THIS WEEK or EARLIER; `dateLabel` is the time today, the date otherwise.
 *
 * @mixin Notification
 */
final class NotificationRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Notification $notification */
        $notification = $this->resource;
        $created = $notification->created_at ?? now();
        $type = (string) $notification->type;

        if ($created->isToday()) {
            $dateLabel = $created->format('g:i A');
            $group = 'TODAY';
        } elseif ($created->isCurrentWeek()) {
            $dateLabel = $created->isCurrentYear() ? $created->format('M j') : $created->format(DisplayDate::FORMAT);
            $group = 'THIS WEEK';
        } else {
            $dateLabel = $created->isCurrentYear() ? $created->format('M j') : $created->format(DisplayDate::FORMAT);
            $group = 'EARLIER';
        }

        return [
            'id' => EncryptedId::encode((int) $notification->id),
            'title' => (string) $notification->title,
            'preview' => NotificationPresenter::body($notification),
            'from' => NotificationPresenter::senderName($notification),
            'type' => $type,
            'unread' => NotificationPresenter::isUnread($notification),
            'createdAt' => $created->toIso8601String(),
            'dateLabel' => $dateLabel,
            'fullDate' => $created->format('M d, Y g:i A'),
            'group' => $group,
            'exportReady' => $type === SystemNotificationType::EXPORT_READY->value,
            'exportFailed' => $type === SystemNotificationType::EXPORT_FAILED->value,
        ];
    }
}
