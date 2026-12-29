<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Templates;

use App\Domains\Templates\DTO\TemplateQuestionSummaryData;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The answers to one question, summed up for the responses tab. */
#[MapOutputName(SnakeCaseMapper::class)]
final class TemplateQuestionSummaryViewData extends Data
{
    /**
     * @param  list<array{label: string, count: int, percent: int|float}>  $buckets
     * @param  list<array{patient: string, value: string}>  $samples
     */
    public function __construct(
        public int $number,
        public string $label,
        public string $typeLabel,
        public int $responseCount,
        public bool $deactivated,
        public string $kind,
        public array $buckets,
        public ?string $average,
        public ?string $minimum,
        public ?string $maximum,
        public array $samples,
        public int $sampleTotal,
    ) {}

    public static function forQuestion(TemplateQuestionSummaryData $question): self
    {
        return new self(
            number: $question->number,
            label: $question->label,
            typeLabel: $question->typeLabel,
            responseCount: $question->responseCount,
            deactivated: $question->deactivated,
            kind: $question->kind,
            buckets: $question->buckets,
            average: $question->average,
            minimum: $question->minimum,
            maximum: $question->maximum,
            samples: $question->samples,
            sampleTotal: $question->sampleTotal,
        );
    }
}
