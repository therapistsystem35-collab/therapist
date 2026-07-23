<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Interface\Services;

interface IFeatureAccessService
{
    public function hasAutomation(int $therapistUserId): bool;

    public function analyticsExportsEnabled(int $therapistUserId): bool;

    public function hasAnalyticsMetric(int $therapistUserId, string $key): bool;
}
