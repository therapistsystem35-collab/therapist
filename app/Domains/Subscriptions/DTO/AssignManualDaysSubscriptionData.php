<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

use App\Domains\Subscriptions\Enums\AddValidityDaySource;

readonly class AssignManualDaysSubscriptionData
{
    public function __construct(
        public int $therapistProfileId,
        public int $therapistUserId,
        public int $days,
        public ?string $notes = null,
        public bool $isGrace = false,
        public AddValidityDaySource $source = AddValidityDaySource::Manual,
        public ?int $subscriptionId = null,
    ) {}
}
