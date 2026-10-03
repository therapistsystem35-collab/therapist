<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

final readonly class CaseAgentBriefResult
{
    /**
     * @param  list<string>  $selectedDocumentNames
     * @param  array{en: list<array{heading: string, body: string}>, ar: list<array{heading: string, body: string}>}  $sections
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public array $selectedDocumentNames,
        public string $markdown,
        public array $sections,
        public array $context,
    ) {}
}
