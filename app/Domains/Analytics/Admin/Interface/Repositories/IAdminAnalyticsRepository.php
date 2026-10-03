<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

use App\Domains\Analytics\Admin\DTO\AdminAnalyticsFilterData;
use Carbon\CarbonImmutable;

interface IAdminAnalyticsRepository
{
    /** @return array<string, mixed> */
    public function overview(AdminAnalyticsFilterData $filter): array;

    /** @return array{plans: list<array{id:int,name:string}>, therapists: list<array{id:int,name:string}>} */
    public function filterOptions(): array;

    /** @return list<array<string, mixed>> */
    public function snapshotRows(CarbonImmutable $date): array;
}
