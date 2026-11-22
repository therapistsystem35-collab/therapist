<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Requests;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Enums\ExerciseSide;
use App\Domains\Sessions\Exceptions\InvalidSessionStateException;
use App\Domains\Sessions\Support\SessionFieldGuard;
use App\Domains\Sessions\Support\SessionProgressionEvaluations;
use Closure;
use Illuminate\Validation\Rule;

final class SessionFormRules
{
    /**
     * @return list<mixed>
     */
    public static function sessionDateRules(Injury $case): array
    {
        return [
            'required',
            'date',
            static function (string $attribute, mixed $value, Closure $fail) use ($case): void {
                if (! is_string($value) || trim($value) === '') {
                    return;
                }

                try {
                    SessionFieldGuard::assertDateWithinCase($value, $case);
                } catch (InvalidSessionStateException $exception) {
                    $fail($exception->getMessage());
                }
            },
        ];
    }

    /**
     * @return list<string>
     */
    public static function treatmentRule(): array
    {
        return ['nullable', 'string', 'max:5000'];
    }

    /**
     * Physio case page "add session" modal (`sessionForm_*`).
     *
     * @return array<string, list<mixed>>
     */
    public static function caseSessionStoreRules(Injury $case): array
    {
        return array_merge(
            ['sessionForm_date' => self::sessionDateRules($case)],
            self::sharedSessionFieldRules('sessionForm'),
        );
    }

    /**
     * Physio case page session edit (`sessionEdit_*`).
     *
     * @return array<string, list<mixed>>
     */
    public static function caseSessionUpdateRules(Injury $case, ?string $currentProgression): array
    {
        return array_merge(
            ['sessionEdit_date' => self::sessionDateRules($case)],
            self::sharedSessionFieldRules('sessionEdit', withTreatment: true, currentProgression: $currentProgression),
        );
    }

    /**
     * @return array<string, list<string>>
     */
    public static function caseSessionTreatmentRules(): array
    {
        return ['sessionTreatmentDraft' => self::treatmentRule()];
    }

    /**
     * Inline notes/feedback on the session panel (same max as sessionEdit_* notes/feedback).
     *
     * @return array<string, list<string>>
     */
    public static function caseSessionNotesRules(): array
    {
        return [
            'sessionNotesDraft' => self::treatmentRule(),
            'sessionFeedbackDraft' => self::treatmentRule(),
        ];
    }

    /**
     * Physio case page "add exercise": the exercise id may be an EncryptedId.
     *
     * @return array<string, list<mixed>>
     */
    public static function caseSessionExerciseRules(): array
    {
        $rules = self::exerciseFormRules('exerciseForm');
        $rules['exerciseForm_exercise_id'] = ['required', 'string'];

        return $rules;
    }

    /**
     * Physio case page "record payment" modal (`paymentForm.*`).
     *
     * @return array<string, list<string>>
     */
    public static function caseSessionPaymentRules(): array
    {
        return [
            'paymentForm.amount' => ['required', 'numeric', 'min:0.01'],
            'paymentForm.transactionDate' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function caseSessionPaymentMessages(): array
    {
        return [
            'paymentForm.amount.required' => 'Amount is required.',
            'paymentForm.amount.min' => 'Amount must be greater than zero.',
            'paymentForm.transactionDate.required' => 'Payment date is required.',
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function sharedSessionFieldRules(
        string $prefix,
        bool $withTreatment = false,
        ?string $currentProgression = null,
    ): array {
        $progressionOptions = SessionProgressionEvaluations::optionsFor($currentProgression);

        $rules = [
            "{$prefix}_duration" => ['nullable', 'integer', 'min:1', 'max:480'],
            "{$prefix}_pain_before" => ['nullable', 'integer', 'min:0', 'max:10'],
            "{$prefix}_pain_after" => ['nullable', 'integer', 'min:0', 'max:10'],
            "{$prefix}_progression" => ['nullable', 'string', 'max:500', Rule::in($progressionOptions)],
            "{$prefix}_notes" => ['nullable', 'string', 'max:5000'],
            "{$prefix}_feedback" => ['nullable', 'string', 'max:5000'],
        ];

        if ($withTreatment) {
            $rules["{$prefix}_treatment"] = ['nullable', 'string', 'max:5000'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function sharedSessionFieldMessages(string $prefix): array
    {
        return [
            "{$prefix}_date.required" => 'Session date is required.',
            "{$prefix}_duration.min" => 'Duration must be at least 1 minute.',
            "{$prefix}_duration.max" => 'Duration may not be greater than 480 minutes.',
            "{$prefix}_pain_before.min" => 'Pain before must be between 0 and 10.',
            "{$prefix}_pain_before.max" => 'Pain before must be between 0 and 10.',
            "{$prefix}_pain_after.min" => 'Pain after must be between 0 and 10.',
            "{$prefix}_pain_after.max" => 'Pain after must be between 0 and 10.',
            "{$prefix}_progression.in" => 'Select a valid progression evaluation.',
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function exerciseFormRules(string $prefix): array
    {
        return [
            "{$prefix}_exercise_id" => ['required', 'integer', 'exists:exercise,id'],
            "{$prefix}_sets" => ['nullable', 'integer', 'min:1', 'max:20'],
            "{$prefix}_reps" => ['nullable', 'integer', 'min:1', 'max:500'],
            "{$prefix}_duration_seconds" => ['nullable', 'integer', 'min:1', 'max:86400'],
            "{$prefix}_times_per_day" => ['nullable', 'integer', 'min:1', 'max:10'],
            "{$prefix}_days_per_week" => ['nullable', 'integer', 'min:1', 'max:7'],
            "{$prefix}_side" => ['nullable', 'string', Rule::in(ExerciseSide::values())],
            "{$prefix}_weight" => ['nullable', 'numeric', 'min:0', 'max:1000'],
            "{$prefix}_equipment" => ['nullable', 'string', 'max:255'],
            "{$prefix}_notes" => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function exerciseFormMessages(string $prefix): array
    {
        return [
            "{$prefix}_exercise_id.required" => 'Please select an exercise.',
            "{$prefix}_exercise_id.exists" => 'The selected exercise is invalid.',
            "{$prefix}_sets.min" => 'Sets must be at least 1.',
            "{$prefix}_sets.max" => 'Sets cannot exceed 20.',
            "{$prefix}_reps.min" => 'Reps must be at least 1.',
            "{$prefix}_reps.max" => 'Reps cannot exceed 500.',
            "{$prefix}_duration_seconds.min" => 'Duration must be at least 1 second.',
            "{$prefix}_duration_seconds.max" => 'Duration cannot exceed 86,400 seconds.',
            "{$prefix}_times_per_day.min" => 'Times per day must be at least 1.',
            "{$prefix}_times_per_day.max" => 'Times per day cannot exceed 10.',
            "{$prefix}_days_per_week.min" => 'Days per week must be at least 1.',
            "{$prefix}_days_per_week.max" => 'Days per week cannot exceed 7.',
            "{$prefix}_side.in" => 'Select a valid side.',
            "{$prefix}_weight.min" => 'Weight cannot be negative.',
            "{$prefix}_weight.max" => 'Weight cannot exceed 1,000 kg.',
            "{$prefix}_equipment.max" => 'Equipment cannot exceed 255 characters.',
            "{$prefix}_notes.max" => 'Notes cannot exceed 1,000 characters.',
        ];
    }
}
