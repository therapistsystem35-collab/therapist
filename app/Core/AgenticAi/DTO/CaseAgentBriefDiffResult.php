<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

final readonly class CaseAgentBriefDiffResult
{
    /**
     * @param  array<string, list<array{path: string, kind: string, before: ?string, after: ?string}>>  $groups
     */
    public function __construct(
        public bool $hasSnapshot,
        public array $groups,
    ) {}
}
