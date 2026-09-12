<?php

declare(strict_types=1);

namespace App\Domains\Finance\DTO;

use Illuminate\Support\Carbon;

/**
 * Resolved statement window + chart bucket for Income Statement.
 */
final readonly class IncomeStatementPeriodRange
{
    public function __construct(
        public Carbon $from,
        public Carbon $to,
        public string $bucket,
    ) {}

    public function equals(self $other): bool
    {
        return $this->from->equalTo($other->from)
            && $this->to->equalTo($other->to)
            && $this->bucket === $other->bucket;
    }

    public function __toString(): string
    {
        return sprintf(
            '%s..%s@%s',
            $this->from->toIso8601String(),
            $this->to->toIso8601String(),
            $this->bucket,
        );
    }
}
