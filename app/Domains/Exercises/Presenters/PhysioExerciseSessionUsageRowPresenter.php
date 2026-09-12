<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Presenters;

use App\Domains\Sessions\Models\SessionExercise;
use App\Domains\Users\Presenters\UserNamePresenter;

final class PhysioExerciseSessionUsageRowPresenter
{
    /**
     * @return array{
     *     session_exercise_id: int,
     *     session_id: int,
     *     injury_id: int|null,
     *     injury_title: string|null,
     *     injury_body_area: string|null,
     *     patient_user_id: int|null,
     *     patient_name: string,
     *     date: string|null,
     *     date_iso: string|null,
     *     sets: int|null,
     *     reps: int|null,
     *     weight: float|null,
     *     weight_label: string,
     *     duration_seconds: int|null,
     *     duration_label: string,
     *     notes: string|null,
     * }
     */
    public static function toArray(SessionExercise $sessionExercise): array
    {
        $session = $sessionExercise->session;
        $injury = $session?->injury;
        $patient = $injury?->user;

        $patientName = $patient !== null ? trim(UserNamePresenter::format($patient)) : '';
        if ($patientName === '' && $injury?->user_id !== null) {
            $patientName = 'Patient #'.(int) $injury->user_id;
        }

        $sessionDate = $session?->session_date;
        $weight = $sessionExercise->weight !== null ? (float) $sessionExercise->weight : null;
        $duration = $sessionExercise->duration_seconds !== null ? (int) $sessionExercise->duration_seconds : null;

        return [
            'session_exercise_id' => (int) $sessionExercise->getKey(),
            'session_id' => (int) ($sessionExercise->session_id ?? 0),
            'injury_id' => $injury !== null ? (int) $injury->getKey() : null,
            'injury_title' => self::trimmedOrNull($injury?->title),
            'injury_body_area' => self::trimmedOrNull($injury?->body_area),
            'patient_user_id' => $injury?->user_id !== null ? (int) $injury->user_id : null,
            'patient_name' => $patientName !== '' ? $patientName : '—',
            'date' => $sessionDate !== null ? $sessionDate->format('M j, Y') : null,
            'date_iso' => $sessionDate?->toDateString(),
            'sets' => $sessionExercise->sets !== null ? (int) $sessionExercise->sets : null,
            'reps' => $sessionExercise->reps !== null ? (int) $sessionExercise->reps : null,
            'weight' => $weight,
            'weight_label' => $weight !== null ? rtrim(rtrim(number_format($weight, 2, '.', ''), '0'), '.').' kg' : '—',
            'duration_seconds' => $duration,
            'duration_label' => self::formatDuration($duration),
            'notes' => self::trimmedOrNull($sessionExercise->notes),
        ];
    }

    private static function formatDuration(?int $seconds): string
    {
        if ($seconds === null || $seconds <= 0) {
            return '—';
        }

        if ($seconds < 60) {
            return $seconds.'s';
        }

        $minutes = intdiv($seconds, 60);
        $remainder = $seconds % 60;

        if ($remainder === 0) {
            return $minutes.'m';
        }

        return $minutes.'m '.$remainder.'s';
    }

    private static function trimmedOrNull(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
