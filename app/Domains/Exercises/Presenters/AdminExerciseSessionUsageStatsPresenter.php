<?php

declare(strict_types=1);

namespace App\Domains\Exercises\Presenters;

use Illuminate\Support\Carbon;

final class AdminExerciseSessionUsageStatsPresenter
{
    /**
     * @param  array{
     *     total: int,
     *     unique_patients: int,
     *     unique_sessions: int,
     *     earliest_date: string|null,
     *     latest_date: string|null,
     * }  $stats
     * @return array{
     *     total: int,
     *     unique_patients: int,
     *     unique_sessions: int,
     *     earliest_date: string|null,
     *     latest_date: string|null,
     *     earliest_date_label: string|null,
     *     latest_date_label: string|null,
     * }
     */
    public static function toArray(array $stats): array
    {
        return [
            'total' => (int) ($stats['total'] ?? 0),
            'unique_patients' => (int) ($stats['unique_patients'] ?? 0),
            'unique_sessions' => (int) ($stats['unique_sessions'] ?? 0),
            'earliest_date' => $stats['earliest_date'] ?? null,
            'latest_date' => $stats['latest_date'] ?? null,
            'earliest_date_label' => self::formatDateLabel($stats['earliest_date'] ?? null),
            'latest_date_label' => self::formatDateLabel($stats['latest_date'] ?? null),
        ];
    }

    private static function formatDateLabel(?string $isoDate): ?string
    {
        if ($isoDate === null || $isoDate === '') {
            return null;
        }

        try {
            return Carbon::parse($isoDate)->format('M j, Y');
        } catch (\Throwable) {
            return null;
        }
    }
}
