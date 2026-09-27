<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

final readonly class AssignPlanSubscriptionWithOptionalExtraDaysResult
{
    public function __construct(
        public bool $succeeded,
        public ?string $errorMessage = null,
        public bool $extraDaysFailed = false,
    ) {}

    public static function failure(string $message): self
    {
        return new self(succeeded: false, errorMessage: $message);
    }

    public static function success(bool $extraDaysFailed = false): self
    {
        return new self(succeeded: true, extraDaysFailed: $extraDaysFailed);
    }
}
