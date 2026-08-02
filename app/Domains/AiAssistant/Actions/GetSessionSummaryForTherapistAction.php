<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Actions;

use App\Domains\AiAssistant\Support\ResolveOwnedCase;
use App\Domains\Sessions\Interface\Services\ISessionExerciseService;
use App\Domains\Sessions\Interface\Services\ISessionService;
use Carbon\CarbonInterface;

final class GetSessionSummaryForTherapistAction
{
    public function __construct(
        private readonly ISessionService $sessionService,
        private readonly ISessionExerciseService $sessionExerciseService,
        private readonly ResolveOwnedCase $resolveOwnedCase,
    ) {}

    /**
     * Flat session detail, or ['error' => 'not_found_or_forbidden'].
     *
     * @return array<string, mixed>
     */
    public function execute(int $sessionId, int $therapistId): array
    {
        $session = $this->sessionService->findById($sessionId);

        if ($session === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $case = $this->resolveOwnedCase->find((int) $session->injury_id, $therapistId);

        if ($case === null) {
            return ['error' => 'not_found_or_forbidden'];
        }

        $date = $session->session_date instanceof CarbonInterface
            ? $session->session_date->format('Y-m-d')
            : (string) $session->session_date;

        $exercisesCount = $this->sessionExerciseService
            ->listForSession((int) $session->id)
            ->count();

        return [
            'session_id' => (int) $session->id,
            'case_id' => (int) $case->id,
            'date' => $date,
            'pain_level_before' => $session->pain_level_before,
            'pain_level_after' => $session->pain_level_after,
            'progression_evaluation' => $session->progression_evaluation,
            'notes' => $session->notes,
            'exercises_count' => $exercisesCount,
        ];
    }
}
