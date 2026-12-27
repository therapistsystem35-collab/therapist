<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Templates;

use App\Core\Support\EncryptedId;
use App\Domains\Templates\DTO\TemplateQuestionSummaryData;
use App\Domains\Templates\DTO\TemplateResponseOverviewData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/templates/{template}/responses: how many filled it, and the answers per question. */
#[MapOutputName(SnakeCaseMapper::class)]
final class TemplateResponsesData extends Data
{
    /**
     * @param  list<TemplateQuestionSummaryViewData>  $questions
     */
    public function __construct(
        /** A draft template collects nothing yet. */
        public bool $collecting,
        public int $total,
        public int $filled,
        public ?string $firstEntryId,
        public array $questions,
    ) {}

    public static function forOverview(TemplateResponseOverviewData $overview, ?int $firstEntryId): self
    {
        return new self(
            collecting: true,
            total: $overview->total,
            filled: $overview->filled,
            firstEntryId: $firstEntryId !== null ? EncryptedId::encode($firstEntryId) : null,
            questions: array_map(static fn (TemplateQuestionSummaryData $question): TemplateQuestionSummaryViewData => TemplateQuestionSummaryViewData::forQuestion($question), $overview->questions),
        );
    }

    public static function notCollecting(): self
    {
        return new self(collecting: false, total: 0, filled: 0, firstEntryId: null, questions: []);
    }
}
