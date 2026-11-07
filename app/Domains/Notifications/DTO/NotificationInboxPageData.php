<?php

declare(strict_types=1);

namespace App\Domains\Notifications\DTO;

use App\Domains\Notifications\Models\Notification;
use Illuminate\Support\Collection;

/**
 * One page of a user's inbox: the rows, the page clamped to the last one, the per-tab counts of the
 * same period and search, and the unread count across the whole inbox.
 */
final readonly class NotificationInboxPageData
{
    /**
     * @param  Collection<int, Notification>  $rows
     * @param  array<string, int>  $counts
     */
    public function __construct(
        public Collection $rows,
        public int $total,
        public int $page,
        public int $perPage,
        public int $lastPage,
        public array $counts,
        public int $globalUnread,
    ) {}
}
