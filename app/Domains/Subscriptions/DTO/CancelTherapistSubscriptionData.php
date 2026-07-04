<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

readonly class CancelTherapistSubscriptionData
{
    public function __construct(
        public int $therapistUserId,
    ) {}
}
