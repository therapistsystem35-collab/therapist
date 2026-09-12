<?php

declare(strict_types=1);

namespace App\Domains\Sessions\Queries;

use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\WorkoutSession;
use Illuminate\Database\Eloquent\Collection;

final class GetCasePainChartQuery
{
    public function __construct(
        private readonly ISessionService $sessionService,
    ) {}

    /**
     * @param  Collection<int, WorkoutSession>|null  $sessions
     * @return array{
     *     hasChart: bool,
     *     points: list<array{
     *         label: string,
     *         ordinal: int,
     *         before: int|null,
     *         after: int|null,
     *         progression: string|null,
     *     }>,
     * }
     */
    public function execute(int $caseId, ?Collection $sessions = null): array
    {
        $sessionsList = $sessions ?? ($caseId > 0 ? $this->sessionService->listForCase($caseId) : new Collection);

        $sorted = $sessionsList
            ->sortBy([
                ['session_date', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        $points = [];

        foreach ($sorted as $session) {
            $before = $session->pain_level_before;
            $after = $session->pain_level_after;

            if ($before === null && $after === null) {
                continue;
            }

            $points[] = [
                'label' => $session->session_date?->format('M j') ?? '—',
                'ordinal' => (int) ($session->getAttribute('case_ordinal') ?? 0),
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
        ];
    }
}
