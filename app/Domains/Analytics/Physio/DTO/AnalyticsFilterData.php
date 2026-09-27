<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\DTO;

use Carbon\Carbon;

readonly class AnalyticsFilterData
{
    public function __construct(
        public int $therapistId,
        public Carbon $from,
        public Carbon $to,
    ) {}
}
