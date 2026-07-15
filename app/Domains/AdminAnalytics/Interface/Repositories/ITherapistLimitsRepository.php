<?php

declare(strict_types=1);

namespace App\Domains\AdminAnalytics\Interface\Repositories;

use App\Domains\AdminAnalytics\DTO\TherapistLimitRowDTO;

interface ITherapistLimitsRepository
{
    /**
     * @return list<TherapistLimitRowDTO>
     */
    public function listNearLimits(int $limit = 10): array;
}
