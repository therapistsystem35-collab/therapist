<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Admin\DTO;

use Carbon\CarbonImmutable;

final readonly class AdminAnalyticsFilterData
{
    public function __construct(
        public string $preset,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public CarbonImmutable $previousFrom,
        public CarbonImmutable $previousTo,
        public bool $compare = true,
        public ?int $planId = null,
        public ?int $therapistId = null,
        public string $timezone = 'Asia/Beirut',
    ) {}

    public function fingerprint(): string
    {
        return hash('sha256', json_encode([
            'preset' => $this->preset,
            'from' => $this->from->toIso8601String(),
            'to' => $this->to->toIso8601String(),
            'previous_from' => $this->previousFrom->toIso8601String(),
            'previous_to' => $this->previousTo->toIso8601String(),
            'compare' => $this->compare,
            'plan_id' => $this->planId,
            'therapist_id' => $this->therapistId,
            'timezone' => $this->timezone,
        ], JSON_THROW_ON_ERROR));
    }
}
