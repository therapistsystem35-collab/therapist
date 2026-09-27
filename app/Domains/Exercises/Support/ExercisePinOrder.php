<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Support;

use App\Domains\Exercises\Models\TherapistExercisePin;

/**
 * Pin count helper for therapist-owned exercise library pins (no position order).
 */
final class ExercisePinOrder
{
    public const MAX_PINNED = 15;

    public static function countForTherapist(int $therapistUserId): int
    {
        return (int) TherapistExercisePin::query()
            ->where('therapist_user_id', $therapistUserId)
            ->count();
    }

    public static function isPinned(int $therapistUserId, int $exerciseId): bool
    {
        return TherapistExercisePin::query()
            ->where('therapist_user_id', $therapistUserId)
            ->where('exercise_id', $exerciseId)
            ->exists();
    }
}
