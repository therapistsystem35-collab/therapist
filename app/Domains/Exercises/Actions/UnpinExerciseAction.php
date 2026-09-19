<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\UnpinExerciseData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\TherapistExercisePin;
use Illuminate\Auth\Access\AuthorizationException;

class UnpinExerciseAction
{
    public function execute(UnpinExerciseData $data): void
    {
        $exercise = Exercise::query()->findOrFail($data->exerciseId);

        if ((bool) $exercise->is_default) {
            throw new AuthorizationException('Default library exercises cannot be pinned.');
        }

        if ($exercise->user_id === null || (int) $exercise->user_id !== $data->therapistUserId) {
            throw new AuthorizationException('You can only unpin exercises you own.');
        }

        TherapistExercisePin::query()
            ->where('therapist_user_id', $data->therapistUserId)
            ->where('exercise_id', $data->exerciseId)
            ->delete();
    }
}
