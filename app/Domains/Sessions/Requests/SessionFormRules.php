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
     * Physio case page "add session" modal.
     *
     * @return array<string, list<mixed>>
     */
    public static function caseSessionStoreRules(Injury $case): array
    {
        return array_merge(
            ['date' => self::sessionDateRules($case)],
            self::sharedSessionFieldRules(),
        );
    }

    /**
     * Physio case page session edit.
     *
     * @return array<string, list<mixed>>
     */
    public static function caseSessionUpdateRules(Injury $case, ?string $currentProgression): array
    {
        return array_merge(
            ['date' => self::sessionDateRules($case)],
            self::sharedSessionFieldRules(withTreatment: true, currentProgression: $currentProgression),
        );
    }

    /**
     * @return array<string, list<string>>
     */
    public static function caseSessionTreatmentRules(): array
    {
        return ['treatment' => self::treatmentRule()];
    }

    /**
     * Inline notes/feedback on the session panel (same max as the session edit notes/feedback).
     *
     * @return array<string, list<string>>
     */
    public static function caseSessionNotesRules(): array
    {
        return [
            'notes' => self::treatmentRule(),
            'feedback' => self::treatmentRule(),
        ];
    }

    /**
     * Physio case page "add exercise": the exercise id may be an EncryptedId.
     *
     * @return array<string, list<mixed>>
     */
    public static function caseSessionExerciseRules(): array
    {
        $rules = self::exerciseFormRules();
        $rules['exercise_id'] = ['required', 'string'];

        return $rules;
    }

    /**
     * Physio case page "record payment" modal.
     *
     * @return array<string, list<string>>
     */
    public static function caseSessionPaymentRules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01'],
            'transaction_date' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function caseSessionPaymentMessages(): array
    {
        return [
            'amount.required' => 'Amount is required.',
            'amount.min' => 'Amount must be greater than zero.',
            'transaction_date.required' => 'Payment date is required.',
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function sharedSessionFieldRules(
        bool $withTreatment = false,
        ?string $currentProgression = null,
    ): array {
        $progressionOptions = SessionProgressionEvaluations::optionsFor($currentProgression);

        $rules = [
            'duration' => ['nullable', 'integer', 'min:1', 'max:480'],
            'pain_before' => ['nullable', 'integer', 'min:0', 'max:10'],
            'pain_after' => ['nullable', 'integer', 'min:0', 'max:10'],
            'progression' => ['nullable', 'string', 'max:500', Rule::in($progressionOptions)],
            'notes' => ['nullable', 'string', 'max:5000'],
            'feedback' => ['nullable', 'string', 'max:5000'],
        ];

        if ($withTreatment) {
            $rules['treatment'] = ['nullable', 'string', 'max:5000'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public static function sharedSessionFieldMessages(): array
    {
        return [
            'date.required' => 'Session date is required.',
            'duration.min' => 'Duration must be at least 1 minute.',
            'duration.max' => 'Duration may not be greater than 480 minutes.',
            'pain_before.min' => 'Pain before must be between 0 and 10.',
            'pain_before.max' => 'Pain before must be between 0 and 10.',
            'pain_after.min' => 'Pain after must be between 0 and 10.',
            'pain_after.max' => 'Pain after must be between 0 and 10.',
            'progression.in' => 'Select a valid progression evaluation.',
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function exerciseFormRules(): array
    {
        return [
            'exercise_id' => ['required', 'integer', 'exists:exercise,id'],
            'sets' => ['nullable', 'integer', 'min:1', 'max:20'],
            'reps' => ['nullable', 'integer', 'min:1', 'max:500'],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:86400'],
            'times_per_day' => ['nullable', 'integer', 'min:1', 'max:10'],
            'days_per_week' => ['nullable', 'integer', 'min:1', 'max:7'],
            'side' => ['nullable', 'string', Rule::in(ExerciseSide::values())],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'equipment' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_homework' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function exerciseFormMessages(): array
    {
        return [
            'exercise_id.required' => 'Please select an exercise.',
            'exercise_id.exists' => 'The selected exercise is invalid.',
            'sets.min' => 'Sets must be at least 1.',
            'sets.max' => 'Sets cannot exceed 20.',
            'reps.min' => 'Reps must be at least 1.',
            'reps.max' => 'Reps cannot exceed 500.',
            'duration_seconds.min' => 'Duration must be at least 1 second.',
            'duration_seconds.max' => 'Duration cannot exceed 86,400 seconds.',
            'times_per_day.min' => 'Times per day must be at least 1.',
            'times_per_day.max' => 'Times per day cannot exceed 10.',
            'days_per_week.min' => 'Days per week must be at least 1.',
            'days_per_week.max' => 'Days per week cannot exceed 7.',
            'side.in' => 'Select a valid side.',
            'weight.min' => 'Weight cannot be negative.',
            'weight.max' => 'Weight cannot exceed 1,000 kg.',
            'equipment.max' => 'Equipment cannot exceed 255 characters.',
            'notes.max' => 'Notes cannot exceed 1,000 characters.',
        ];
    }
}
