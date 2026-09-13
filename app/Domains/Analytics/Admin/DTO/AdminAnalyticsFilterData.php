<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\DTO;

use Carbon\Carbon;

final readonly class AdminAnalyticsFilterData
{
    public function __construct(
        public Carbon $from,
        public Carbon $to,
    ) {}
}
