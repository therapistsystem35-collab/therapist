<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\DTO;

final readonly class ParsedPlanDurationToken
{
    public function __construct(
        public ?int $durationMonths,
        public ?int $durationDays,
        public ?int $customDurationMonths,
    ) {}

    public function isEmpty(): bool
    {
        return ($this->durationMonths === null || $this->durationMonths <= 0)
            && ($this->durationDays === null || $this->durationDays <= 0)
            && ($this->customDurationMonths === null || $this->customDurationMonths <= 0);
    }
}
