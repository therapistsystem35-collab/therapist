<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Requests;

use App\Domains\Injuries\Models\IsncsciExam;
use App\Domains\Injuries\Support\IsncsciScores;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Save an ISNCSCI exam (create or edit). A draft may leave scores empty and has no results; a completed exam needs
 * every score, both anal observations and the calculated results. The exam date and examiner are not sent: the
 * server sets them when the exam is created.
 */
final class IsncsciExamRules
{
    /** @return array<string, mixed> */
    public static function rules(): array
    {
        $motorLevels = IsncsciScores::MOTOR_LEVELS;
        $result = ['required_if:status,'.IsncsciExam::STATUS_COMPLETED, 'nullable', 'string', 'max:32'];

        return [
            'status' => ['required', Rule::in([IsncsciExam::STATUS_DRAFT, IsncsciExam::STATUS_COMPLETED])],
            'comments' => ['nullable', 'string', 'max:5000'],
            'scores' => ['present', 'array', static function (string $attribute, mixed $value, Closure $fail): void {
                $bad = IsncsciScores::firstInvalid($value);
                if ($bad !== null) {
                    $fail("A score is not allowed ({$bad}).");
                }
            }],
            'voluntary_anal_contraction' => ['nullable', Rule::in(IsncsciScores::BINARY)],
            'deep_anal_pressure' => ['nullable', Rule::in(IsncsciScores::BINARY)],
            'right_lowest_non_key_muscle' => ['nullable', Rule::in($motorLevels)],
            'left_lowest_non_key_muscle' => ['nullable', Rule::in($motorLevels)],
            'calculator_version' => ['nullable', 'string', 'max:32'],
            'results' => ['required_if:status,'.IsncsciExam::STATUS_COMPLETED, 'nullable', 'array'],
            'results.classification' => ['required_with:results', 'array'],
            'results.classification.ASIAImpairmentScale' => $result,
            'results.classification.neurologicalLevelOfInjury' => $result,
            'results.classification.injuryComplete' => $result,
            'results.classification.neurologicalLevels' => ['required_with:results', 'array'],
            'results.classification.neurologicalLevels.*' => ['nullable', 'string', 'max:32'],
            'results.classification.zoneOfPartialPreservations' => ['required_with:results', 'array'],
            'results.classification.zoneOfPartialPreservations.*' => ['nullable', 'string', 'max:32'],
            'results.totals' => ['required_with:results', 'array'],
            'results.totals.upperExtremity' => $result,
            'results.totals.lowerExtremity' => $result,
            'results.totals.lightTouch' => $result,
            'results.totals.pinPrick' => $result,
            'results.totals.right' => ['required_with:results', 'array'],
            'results.totals.right.*' => ['nullable', 'string', 'max:32'],
            'results.totals.left' => ['required_with:results', 'array'],
            'results.totals.left.*' => ['nullable', 'string', 'max:32'],
        ];
    }
}
