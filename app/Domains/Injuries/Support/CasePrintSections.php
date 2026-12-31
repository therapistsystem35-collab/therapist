<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Support;

use App\Core\Export\PrintText;
use App\Domains\Injuries\Models\Injury;
use Illuminate\Support\Str;

/**
 * Case sections printed the same way in the patient record PDF and the therapist export case report.
 */
final class CasePrintSections
{
    /**
     * Sessions oldest first, each with its exercises.
     *
     * @return list<array<string, mixed>>
     */
    public static function sessions(Injury $case): array
    {
        $text = static fn (mixed $value): ?string => PrintText::text($value);

        return $case->workoutSessions->sortBy('session_date')->values()->map(static fn ($session): array => [
            'date' => PrintText::date($session->session_date),
            'durationMinutes' => $session->duration_minutes ? (int) $session->duration_minutes : null,
            'progression' => $text($session->progression_evaluation),
            'notes' => $text($session->notes !== null ? Str::limit($session->notes, 120) : null),
            'exercises' => $session->sessionExercises->map(static fn ($row): array => [
                'name' => $text($row->exercise?->name),
                'sets' => $row->sets !== null ? (string) $row->sets : null,
                'reps' => $row->reps !== null ? (string) $row->reps : null,
                'notes' => $text($row->notes),
            ])->values()->all(),
        ])->all();
    }

    /**
     * @return list<array<string, ?string>>
     */
    public static function lifestyle(Injury $case): array
    {
        $text = static fn (mixed $value): ?string => PrintText::text($value);

        return $case->lifestyles->map(static fn ($row): array => [
            'activity' => $text($row->physical_activities_level),
            'work' => $text($row->work_type),
            'sleep' => $text($row->sleep_quality),
            'diet' => $text($row->diet_quality),
            'smoking' => $text($row->smoking),
            'alcohol' => $text($row->alcohol),
            'notes' => $text($row->notes),
        ])->values()->all();
    }

    /**
     * @return list<array<string, ?string>>
     */
    public static function psychological(Injury $case): array
    {
        $text = static fn (mixed $value): ?string => PrintText::text($value);

        return $case->psychologicalRecords->map(static fn ($row): array => [
            'stress' => $row->stress_level !== null ? (string) $row->stress_level : null,
            'motivation' => $row->motivation_level !== null ? (string) $row->motivation_level : null,
            'barriers' => $text($row->mental_barriers),
            'compliance' => $text($row->compliance_level),
            'notes' => $text($row->notes),
        ])->values()->all();
    }
}
