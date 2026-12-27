<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\Notifications;

use Spatie\LaravelData\Data;

/** The inbox tab counts. */
final class NotificationCountsData extends Data
{
    public function __construct(
        public int $total,
        public int $unread,
        public int $system,
        public int $activity,
    ) {}
}
