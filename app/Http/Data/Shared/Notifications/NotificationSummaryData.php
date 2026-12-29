<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\Notifications;

use Spatie\LaravelData\Data;

/** The opened notification. */
final class NotificationSummaryData extends Data
{
    public function __construct(
        public string $id,
        public string $title,
        public string $body,
        public string $subtitle,
        public string $type,
    ) {}
}
