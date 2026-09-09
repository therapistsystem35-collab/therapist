<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Services;

use App\Domains\Sessions\Interface\Services\IPainProgressionService;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Support\Collection;

/**
 * Patient-side pain-progression service.
 *
 * Duplicates the gate logic from
 * App\Filament\Physio\Patients\Pages\PatientCaseDetail::painChartPayload()
 * exactly — gate is count($points) >= 2 where a point is a session with
 * at least one of pain_level_before / pain_level_after not null.
 *
 * Do NOT alter the gate or thresholds without also updating the physio page
 * and the tests in CaseSessionEmbedTest.php.
 */
class PainProgressionService implements IPainProgressionService
{
    /**
     * @param  Collection<int, WorkoutSession>  $sessions
     * @return array{
     *     hasChart: bool,
     *     points: list<array{label: string, ordinal: int, before: int|null, after: int|null, progression: string|null}>,
     *     totalSessions: int,
     *     sessionsWithPainData: int,
     * }
     */
    public function buildChartPayload(Collection $sessions): array
    {
        $sorted = $sessions->sortBy([
            ['session_date', 'asc'],
            ['id', 'asc'],
        ])->values();

        // Compute positional ordinals — case_ordinal is only set by SessionRepository
        // on the physio side; the patient-side eager-load does not include it.
        $ordinalMap = $sorted->mapWithKeys(
            static fn (WorkoutSession $session, int $index): array => [
                (int) $session->id => $index + 1,
            ]
        );

        $points = [];

        foreach ($sorted as $session) {
            $before = $session->pain_level_before;
            $after  = $session->pain_level_after;

            if ($before === null && $after === null) {
                continue; // skip sessions with no pain data — exact gate match
            }

            $points[] = [
                'label'       => $session->session_date?->format('M j') ?? '—',
                'ordinal'     => (int) ($ordinalMap->get((int) $session->id) ?? 0),
                'before'      => $before !== null ? (int) $before : null,
                'after'       => $after  !== null ? (int) $after  : null,
                'progression' => filled($session->progression_evaluation)
                    ? (string) $session->progression_evaluation
                    : null,
            ];
        }

        return [
            'hasChart'             => count($points) >= 2,
            'points'               => $points,
            'totalSessions'        => $sessions->count(),
            'sessionsWithPainData' => count($points),
        ];
    }
}
