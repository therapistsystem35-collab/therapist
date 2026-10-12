<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\Interface\Repositories;

use App\Core\Analytics\DTO\AnalyticsPeriod;
use Illuminate\Support\Collection;

interface IAdminAiAnalyticsRepository
{
    /** @return Collection<int, object{bucket_key: string, success: int, failed: int, tokens: int}> */
    public function series(AnalyticsPeriod $period): Collection;

    /** @return array{requests: int, failed: int, tokens: int} */
    public function totals(AnalyticsPeriod $period, bool $previous = false): array;

    /** @return array<int, int> therapist user id => AI requests in the period */
    public function requestsByTherapist(AnalyticsPeriod $period): array;
}
