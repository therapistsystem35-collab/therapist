<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Actions;

use App\Domains\Exercises\DTO\PinExerciseData;
use App\Domains\Exercises\Exceptions\ExercisePinLimitExceededException;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\TherapistExercisePin;
use App\Domains\Exercises\Support\ExercisePinOrder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class PinExerciseAction
{
    public function execute(PinExerciseData $data): TherapistExercisePin
    {
        return DB::transaction(function () use ($data): TherapistExercisePin {
            $exercise = Exercise::query()->lockForUpdate()->findOrFail($data->exerciseId);

            $this->assertCanPin($exercise, $data->therapistUserId);

            $existing = TherapistExercisePin::query()
                ->where('therapist_user_id', $data->therapistUserId)
                ->where('exercise_id', $data->exerciseId)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            TherapistExercisePin::query()
                ->where('therapist_user_id', $data->therapistUserId)
                ->lockForUpdate()
                ->get(['id']);

            $count = ExercisePinOrder::countForTherapist($data->therapistUserId);
            if ($count >= ExercisePinOrder::MAX_PINNED) {
                throw ExercisePinLimitExceededException::maxReached(ExercisePinOrder::MAX_PINNED);
            }

            return TherapistExercisePin::query()->create([
                'therapist_user_id' => $data->therapistUserId,
                'exercise_id' => $data->exerciseId,
            ]);
        });
    }

    private function assertCanPin(Exercise $exercise, int $therapistUserId): void
    {
        if ((bool) $exercise->is_default) {
            throw new AuthorizationException('Default library exercises cannot be pinned.');
        }

        if ($exercise->user_id === null || (int) $exercise->user_id !== $therapistUserId) {
            throw new AuthorizationException('You can only pin exercises you own.');
        }
    }
}
