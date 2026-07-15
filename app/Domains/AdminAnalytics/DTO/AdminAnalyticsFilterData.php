<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\DTO;

use Carbon\Carbon;

final readonly class AdminAnalyticsFilterData
{
    public function __construct(
        public Carbon $from,
        public Carbon $to,
    ) {}
}
