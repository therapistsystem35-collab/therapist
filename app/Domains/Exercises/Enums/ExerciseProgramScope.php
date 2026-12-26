<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Enums;

use App\Domains\Sessions\Models\SessionExercise;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which of a session's exercises the exercise program PDF prints: the homework, the ones done in clinic, or both.
 * The therapist picks it from the Download PDF menu; an export queued without one prints everything.
 */
enum ExerciseProgramScope: string
{
    case Homework = 'homework';
    case Clinic = 'clinic';
    case All = 'all';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $scope): string => $scope->value, self::cases());
    }

    public static function fromPayload(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::All) : self::All;
    }

    /**
     * @param  Builder<SessionExercise>  $query
     * @return Builder<SessionExercise>
     */
    public function apply(Builder $query): Builder
    {
        return match ($this) {
            self::Homework => $query->where('is_homework', true),
            self::Clinic => $query->where('is_homework', false),
            self::All => $query,
        };
    }
}
