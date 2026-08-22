<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

use App\Domains\Subscriptions\Models\Subscription;

readonly class TherapistSubscribeResult
{
    public function __construct(
        public bool $redirectToWhish,
        public ?string $collectUrl = null,
        public ?string $externalId = null,
        public ?Subscription $subscription = null,
    ) {}
}
