<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Cases;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\IsncsciExam;
use App\Domains\Injuries\Support\IsncsciScores;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One ISNCSCI exam of a case: the raw scores exactly as entered (a cell not entered is absent) and, once completed,
 * the results the isncsci package calculated. Result keys keep the package's names (ASIAImpairmentScale, …).
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class IsncsciExamData extends Data
{
    /**
     * @param  array{right: array{motor: array<string, string>, light_touch: array<string, string>, pin_prick: array<string, string>}, left: array{motor: array<string, string>, light_touch: array<string, string>, pin_prick: array<string, string>}}  $scores
     * @param  array{classification: array{ASIAImpairmentScale: string, neurologicalLevelOfInjury: string, injuryComplete: string, neurologicalLevels: array{sensoryRight: string, sensoryLeft: string, motorRight: string, motorLeft: string}, zoneOfPartialPreservations: array{sensoryRight: string, sensoryLeft: string, motorRight: string, motorLeft: string}}, totals: array{upperExtremity: string, lowerExtremity: string, lightTouch: string, pinPrick: string, right: array{upperExtremity: string, lowerExtremity: string, lightTouch: string, pinPrick: string, motor: string}, left: array{upperExtremity: string, lowerExtremity: string, lightTouch: string, pinPrick: string, motor: string}}}|null  $results
     */
    public function __construct(
        public string $id,
        /** Y-m-d */
        public string $examDate,
        public string $examinerName,
        /** draft | completed */
        public string $status,
        public array $scores,
        public ?string $voluntaryAnalContraction,
        public ?string $deepAnalPressure,
        public ?string $rightLowestNonKeyMuscle,
        public ?string $leftLowestNonKeyMuscle,
        public ?string $comments,
        public ?array $results,
        public ?string $calculatorVersion,
        /** ISO 8601 */
        public ?string $updatedAt,
    ) {}

    public static function forExam(IsncsciExam $exam): self
    {
        /** @var array{classification: array{ASIAImpairmentScale: string, neurologicalLevelOfInjury: string, injuryComplete: string, neurologicalLevels: array{sensoryRight: string, sensoryLeft: string, motorRight: string, motorLeft: string}, zoneOfPartialPreservations: array{sensoryRight: string, sensoryLeft: string, motorRight: string, motorLeft: string}}, totals: array{upperExtremity: string, lowerExtremity: string, lightTouch: string, pinPrick: string, right: array{upperExtremity: string, lowerExtremity: string, lightTouch: string, pinPrick: string, motor: string}, left: array{upperExtremity: string, lowerExtremity: string, lightTouch: string, pinPrick: string, motor: string}}}|null $results */
        $results = $exam->isCompleted() ? $exam->results : null;

        return new self(
            id: EncryptedId::encode($exam->id),
            examDate: $exam->exam_date->format('Y-m-d'),
            examinerName: $exam->examiner_name,
            status: $exam->status,
            scores: IsncsciScores::normalize($exam->scores),
            voluntaryAnalContraction: $exam->voluntary_anal_contraction,
            deepAnalPressure: $exam->deep_anal_pressure,
            rightLowestNonKeyMuscle: $exam->right_lowest_non_key_muscle,
            leftLowestNonKeyMuscle: $exam->left_lowest_non_key_muscle,
            comments: $exam->comments,
            results: $results,
            calculatorVersion: $exam->calculator_version,
            updatedAt: $exam->updated_at?->toIso8601String(),
        );
    }
}
