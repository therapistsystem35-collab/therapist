<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Actions;

use App\Domains\AiAssistant\Support\ResolveOwnedCase;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\WorkoutSession;

final class GetCaseProgressSummaryAction
{
    public function __construct(
        private readonly ResolveOwnedCase $resolveOwnedCase,
        private readonly ISessionService $sessionService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function execute(int $caseId, int $therapistId): array
    {
        $case = $this->resolveOwnedCase->find($caseId, $therapistId);

        if ($case === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $sessions = $this->sessionService->listForCase($caseId);
        $sessionsCount = $sessions->count();

        $painTrend = null;
        if ($sessionsCount > 0) {
            /** @var WorkoutSession $latest */
            $latest = $sessions->first();
            /** @var WorkoutSession $first */
            $first = $sessions->last();

            $painTrend = [
                'first_before' => $first->pain_level_before,
                'latest_before' => $latest->pain_level_before,
                'latest_after' => $latest->pain_level_after,
            ];
        }

        return [
            'case_id' => (int) $case->id,
            'title' => $case->title,
            'status' => $case->status,
            'sessions_count' => $sessionsCount,
            'pain_trend' => $painTrend,
            'discharge_summary' => $case->discharge_summary,
        ];
    }
}