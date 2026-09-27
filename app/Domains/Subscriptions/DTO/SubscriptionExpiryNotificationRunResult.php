<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

final readonly class SubscriptionExpiryNotificationRunResult
{
    public function __construct(
        public bool $skipped,
        public ?string $skipReason,
        public int $notified,
    ) {}
}
