<?php

declare(strict_types=1);

namespace App\Http\Resources\Shared\Notifications;

use App\Domains\Notifications\DTO\NotificationInboxPageData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/me/notifications: one inbox page with its tab counts and the inbox-wide unread count.
 *
 * @mixin NotificationInboxPageData
 */
final class NotificationInboxResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var NotificationInboxPageData $page */
        $page = $this->resource;

        return [
            'rows' => NotificationRowResource::collection($page->rows)->resolve($request),
            'total' => $page->total,
            'page' => $page->page,
            'lastPage' => $page->lastPage,
            'counts' => $page->counts,
            'globalUnread' => $page->globalUnread,
        ];
    }
}
