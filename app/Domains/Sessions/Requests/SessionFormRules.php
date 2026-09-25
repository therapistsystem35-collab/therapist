<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Requests;

use App\Domains\Injuries\Models\Injury;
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
     * @return array<string, list<mixed>>
     */
    public static function exerciseFormRules(string $prefix): array
    {
        return [
            "{$prefix}_exercise_id" => ['required', 'integer', 'exists:exercise,id'],
            "{$prefix}_sets" => ['nullable', 'integer', 'min:1', 'max:20'],
            "{$prefix}_reps" => ['nullable', 'integer', 'min:1', 'max:500'],
            "{$prefix}_duration_seconds" => ['nullable', 'integer', 'min:1', 'max:86400'],
            "{$prefix}_weight" => ['nullable', 'numeric', 'min:0', 'max:1000'],
            "{$prefix}_equipment" => ['nullable', 'string', 'max:255'],
            "{$prefix}_notes" => ['nullable', 'string', 'max:1000'],
        ];
    }
}
