<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Interface\Services;

use Illuminate\Support\Collection;

interface IPainProgressionService
{
    /**
     * Build a pain-progression chart payload from a collection of WorkoutSession models.
     *
     * Gate: hasChart is true when at least 2 sessions have any pain value recorded
     * (pain_level_before or pain_level_after not null). This mirrors the exact gate
     * used by the physio PatientCaseDetail::painChartPayload() — do not alter.
     *
     * @param  Collection<int, \App\Domains\Sessions\Models\WorkoutSession>  $sessions
     * @return array{
     *     hasChart: bool,
     *     points: list<array{label: string, ordinal: int, before: int|null, after: int|null, progression: string|null}>,
     *     totalSessions: int,
     *     sessionsWithPainData: int,
     * }
     */
    public function buildChartPayload(Collection $sessions): array;
}
