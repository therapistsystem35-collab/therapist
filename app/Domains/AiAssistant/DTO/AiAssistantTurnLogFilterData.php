<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\DTO;

use Carbon\CarbonInterface;

final readonly class AiAssistantTurnLogFilterData
{
    public function __construct(
        public string $search = '',
        public ?CarbonInterface $dateFrom = null,
        public ?CarbonInterface $dateTo = null,
    ) {}
}
