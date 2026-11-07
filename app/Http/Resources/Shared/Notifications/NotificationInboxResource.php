<?php

declare(strict_types=1);

namespace App\Http\Resources\Shared\Notifications;

use App\Domains\Notifications\DTO\NotificationInboxPageData;
use App\Http\Resources\NumberedPageMeta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/me/notifications: one inbox page with its tab counts and the inbox-wide unread count;
 * `meta` is the page (lib/api/types.ts NumberedPageMeta).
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
            'counts' => $page->counts,
            'globalUnread' => $page->globalUnread,
        ];
    }

    /**
     * @return array{meta: array{total: int, per_page: int, current_page: int, last_page: int}}
     */
    public function with(Request $request): array
    {
        /** @var NotificationInboxPageData $page */
        $page = $this->resource;

        return ['meta' => NumberedPageMeta::make($page->total, $page->perPage, $page->page, $page->lastPage)];
    }
}
