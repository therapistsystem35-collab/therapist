<?php

declare(strict_types=1);

namespace App\Http\Resources\Api;

use App\Domains\Notifications\Models\Notification;
use App\Domains\Notifications\Presenters\NotificationPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Notification
 */
final class NotificationInboxItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Notification $notification */
        $notification = $this->resource;

        return [
            'id' => (int) $notification->id,
            'title' => (string) ($notification->title ?? ''),
            'body' => NotificationPresenter::body($notification),
            'type' => (string) $notification->type,
            'type_label' => NotificationPresenter::typeLabel($notification),
            'category' => NotificationPresenter::category($notification),
            'sender_name' => NotificationPresenter::senderName($notification),
            'is_unread' => NotificationPresenter::isUnread($notification),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
