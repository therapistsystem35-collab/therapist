<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Services;

use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Support\Collection;

/**
 * Pain-progression chart payload for physio case detail and patient portal.
 *
 * Gate: hasChart is true when count($points) >= 2, where a point is a session
 * with at least one of pain_level_before / pain_level_after not null.
 *
 * Do NOT alter the gate or thresholds without also updating CaseSessionEmbedTest
 * and CaseDetailProgressTest.
 */
class PainProgressionService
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

        // Prefer case_ordinal when SessionRepository set it (physio); otherwise
        // compute positional ordinals (patient portal eager-load).
        $ordinalMap = $sorted->mapWithKeys(
            static fn (WorkoutSession $session, int $index): array => [
                (int) $session->id => $index + 1,
            ]
        );

        $points = [];

        foreach ($sorted as $session) {
            $before = $session->pain_level_before;
            $after = $session->pain_level_after;

            if ($before === null && $after === null) {
                continue;
            }

            $caseOrdinal = $session->getAttribute('case_ordinal');

            $points[] = [
                'label' => $session->session_date?->format('M j') ?? '—',
                'ordinal' => $caseOrdinal !== null
                    ? (int) $caseOrdinal
                    : (int) ($ordinalMap->get((int) $session->id) ?? 0),
                'before' => $before !== null ? (int) $before : null,
                'after' => $after !== null ? (int) $after : null,
                'progression' => filled($session->progression_evaluation)
                    ? (string) $session->progression_evaluation
                    : null,
            ];
        }

        return [
            'hasChart' => count($points) >= 2,
            'points' => $points,
            'totalSessions' => $sessions->count(),
            'sessionsWithPainData' => count($points),
        ];
    }
}
