<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\DTO;

final readonly class AdminAnalyticsExportData
{
    public function __construct(
        public int $adminUserId,
        public AdminAnalyticsFilterData $filter,
        public string $period,
        public string $dateFrom,
        public string $dateTo,
        public bool $compare = true,
        public ?int $planId = null,
        public ?int $therapistId = null,
    ) {}
}
