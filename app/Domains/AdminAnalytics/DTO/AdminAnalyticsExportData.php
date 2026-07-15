<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\DTO;

final readonly class AdminAnalyticsExportData
{
    public function __construct(
        public int $adminUserId,
        public AdminAnalyticsFilterData $filter,
        public string $period,
        public string $dateFrom,
        public string $dateTo,
    ) {}
}
