<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

final readonly class CaseAgentContextChange
{
    public function __construct(
        public string $path,
        public string $kind,
        public ?string $before,
        public ?string $after,
        public string $group,
    ) {}
}
