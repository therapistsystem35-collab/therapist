<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\AgenticAi\DTO\CaseAgentBriefSheetView;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The AI case brief sheet: the current brief in both languages, its progress, the quota and the history. */
#[MapOutputName(SnakeCaseMapper::class)]
final class CaseBriefData extends Data
{
    /**
     * @param  list<array<string, mixed>>  $sectionsEn  {heading?, body?, lines?}
     * @param  list<array<string, mixed>>  $sectionsAr
     * @param  list<BriefHistoryItemData>  $history
     */
    public function __construct(
        public string $status,
        public string $failedMessage,
        public bool $canGenerate,
        public string $generateLabel,
        public string $generateBusyLabel,
        public bool $hasEnglish,
        public bool $hasArabic,
        public array $sectionsEn,
        public array $sectionsAr,
        public int $stepIndex,
        public bool $atLimit,
        public CaseBriefUsageData $usage,
        #[DataCollectionOf(BriefHistoryItemData::class)]
        public array $history,
    ) {}

    /**
     * @param  list<array{id: string, when: string, preview: string, canDelete: bool}>  $history
     */
    public static function forView(CaseAgentBriefSheetView $view, CaseBriefUsageData $usage, array $history): self
    {
        return new self(
            status: $view->status,
            failedMessage: $view->failedMessage,
            canGenerate: $view->canGenerate,
            generateLabel: $view->generateIdleLabel,
            generateBusyLabel: $view->generateBusyLabel,
            hasEnglish: $view->hasEnglish,
            hasArabic: $view->hasArabic,
            sectionsEn: $view->sectionsEn,
            sectionsAr: $view->sectionsAr,
            stepIndex: $view->stepIndex,
            atLimit: $view->atLimit,
            usage: $usage,
            history: BriefHistoryItemData::collect($history),
        );
    }
}
