<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

use Carbon\Carbon;

final readonly class AiUsageFilterData
{
    public function __construct(
        public Carbon $from,
        public Carbon $to,
        public string $label,
        public string $status,
    ) {}
}
