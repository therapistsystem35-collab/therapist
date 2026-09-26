<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\DTO;

final readonly class CaseAgentBriefSheetView
{
    /**
     * @param  list<array{heading: string, body: string, lines: list<string>}>  $sections
     * @param  list<array{heading: string, body: string, lines: list<string>}>  $sectionsEn
     * @param  list<array{heading: string, body: string, lines: list<string>}>  $sectionsAr
     */
    public function __construct(
        public string $status,
        public string $failedMessage,
        public bool $canGenerate,
        public string $generateIdleLabel,
        public string $generateBusyLabel,
        public bool $hasEnglish,
        public bool $hasArabic,
        public bool $hasSnapshot,
        public string $briefLocale,
        public array $sections,
        public array $sectionsEn,
        public array $sectionsAr,
        public ?int $pendingStartedAt,
        public int $stepIndex,
    ) {}
}
