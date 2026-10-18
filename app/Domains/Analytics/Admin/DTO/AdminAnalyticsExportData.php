<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\DTO;

use App\Core\Analytics\DTO\AnalyticsPeriod;

final readonly class AdminAnalyticsExportData
{
    public function __construct(
        public int $adminUserId,
        public AnalyticsPeriod $filter,
        public string $period,
        public bool $compare = true,
        public ?int $planId = null,
        public ?int $therapistId = null,
    ) {}
}
