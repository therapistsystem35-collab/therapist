<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Requests;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Sessions\Exceptions\InvalidSessionStateException;
use App\Domains\Sessions\Support\SessionFieldGuard;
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
    public static function sharedSessionFieldRules(string $prefix): array
    {
        return [
            "{$prefix}_duration" => ['nullable', 'integer', 'min:1', 'max:480'],
            "{$prefix}_pain_before" => ['nullable', 'integer', 'min:0', 'max:10'],
            "{$prefix}_pain_after" => ['nullable', 'integer', 'min:0', 'max:10'],
            "{$prefix}_progression" => ['nullable', 'string', 'max:500'],
            "{$prefix}_notes" => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, list<mixed>>
     */
    public static function exerciseFormRules(string $prefix): array
    {
        return [
            "{$prefix}_exercise_id" => ['required', 'integer', 'exists:exercise,id'],
            "{$prefix}_sets" => [
                'nullable',
                'integer',
                'min:1',
                'max:20',
                Rule::requiredWithoutAll("{$prefix}_reps", "{$prefix}_duration_seconds"),
            ],
            "{$prefix}_reps" => [
                'nullable',
                'integer',
                'min:1',
                'max:500',
                Rule::requiredWithoutAll("{$prefix}_sets", "{$prefix}_duration_seconds"),
            ],
            "{$prefix}_duration_seconds" => [
                'nullable',
                'integer',
                'min:1',
                'max:86400',
                Rule::requiredWithoutAll("{$prefix}_sets", "{$prefix}_reps"),
            ],
            "{$prefix}_weight" => ['nullable', 'numeric', 'min:0', 'max:1000'],
            "{$prefix}_equipment" => ['nullable', 'string', 'max:255'],
            "{$prefix}_notes" => ['nullable', 'string', 'max:1000'],
        ];
    }
}
