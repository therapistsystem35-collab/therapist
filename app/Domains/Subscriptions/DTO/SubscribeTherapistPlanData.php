<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

readonly class SubscribeTherapistPlanData
{
    public function __construct(
        public int $therapistProfileId,
        public int $therapistUserId,
        public int $planId,
        public int $durationMonths,
    ) {}
}
