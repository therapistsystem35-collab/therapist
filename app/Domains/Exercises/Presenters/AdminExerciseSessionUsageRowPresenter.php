<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Presenters;

use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Users\Presenters\UserNamePresenter;

final class AdminExerciseSessionUsageRowPresenter
{
    /**
     * @return array{
     *     session_exercise_id: int,
     *     session_id: int,
     *     injury_id: int|null,
     *     patient_user_id: int|null,
     *     therapist_name: string,
     *     date: string|null,
     *     date_iso: string|null,
     * }
     */
    public static function toArray(SessionExercise $sessionExercise): array
    {
        $session = $sessionExercise->session;
        $injury = $session?->injury;
        $therapist = $session?->therapist;

        $therapistName = $therapist !== null ? trim(UserNamePresenter::format($therapist)) : '';
        if ($therapistName === '' && $therapist !== null) {
            $therapistName = 'User #'.(int) $therapist->getKey();
        }

        $sessionDate = $session?->session_date;

        return [
            'session_exercise_id' => (int) $sessionExercise->getKey(),
            'session_id' => (int) ($sessionExercise->session_id ?? 0),
            'injury_id' => $injury !== null ? (int) $injury->getKey() : null,
            'patient_user_id' => $injury !== null ? (int) $injury->user_id : null,
            'therapist_name' => $therapistName !== '' ? $therapistName : '—',
            'date' => $sessionDate !== null ? $sessionDate->format('M j, Y') : null,
            'date_iso' => $sessionDate?->toDateString(),
        ];
    }
}
