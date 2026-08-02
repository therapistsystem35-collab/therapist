<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Actions;

use App\Domains\Injuries\Interface\Services\IInjuryService;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Interface\Services\ISessionExerciseService;
use App\Domains\Sessions\Interface\Services\ISessionService;
use App\Domains\Sessions\Models\WorkoutSession;
use Carbon\CarbonInterface;

final class GetLastSessionForCaseAction
{
    public function __construct(
        private readonly IInjuryService $injuryService,
        private readonly ISessionService $sessionService,
        private readonly ISessionExerciseService $sessionExerciseService,
    ) {}

    /**
     * Latest session payload for an owned patient. Returns null when authorized
     * but no sessions exist. Returns ['error' => 'not_found_or_forbidden'] when
     * an explicit case_id is not owned by the therapist/patient.
     *
     * @return array<string, mixed>|null
     */
    public function execute(Patient $patient, int $therapistId, ?int $caseId = null): ?array
    {
        $cases = $this->injuryService->listForPatient((int) $patient->user_id, $therapistId);

        if ($caseId !== null) {
            $owned = $cases->first(
                fn (Injury $case): bool => (int) $case->id === $caseId,
            );

            if ($owned === null) {
                return ['error' => 'not_found_or_forbidden'];
            }

            $targetCases = collect([$owned]);
        } else {
            $targetCases = $cases;
        }

        $latest = null;
        $latestCaseId = null;

        /** @var Injury $case */
        foreach ($targetCases as $case) {
            /** @var WorkoutSession|null $session */
            $session = $this->sessionService->listForCase((int) $case->id)->first();
            if ($session === null) {
                continue;
            }

            if ($latest === null || $this->isNewerSession($session, $latest)) {
                $latest = $session;
                $latestCaseId = (int) $case->id;
            }
        }

        if ($latest === null) {
            return null;
        }

        $date = $latest->session_date instanceof CarbonInterface
            ? $latest->session_date->format('Y-m-d')
            : (string) $latest->session_date;

        $exercisesCount = $this->sessionExerciseService
            ->listForSession((int) $latest->id)
            ->count();

        return [
            'session_id' => (int) $latest->id,
            'case_id' => $latestCaseId,
            'date' => $date,
            'pain_level_before' => $latest->pain_level_before,
            'pain_level_after' => $latest->pain_level_after,
            'progression_evaluation' => $latest->progression_evaluation,
            'notes' => $latest->notes,
            'exercises_count' => $exercisesCount,
        ];
    }

    private function isNewerSession(WorkoutSession $candidate, WorkoutSession $current): bool
    {
        $candidateDate = $candidate->session_date instanceof CarbonInterface
            ? $candidate->session_date->format('Y-m-d')
            : (string) $candidate->session_date;
        $currentDate = $current->session_date instanceof CarbonInterface
            ? $current->session_date->format('Y-m-d')
            : (string) $current->session_date;

        if ($candidateDate !== $currentDate) {
            return $candidateDate > $currentDate;
        }

        return (int) $candidate->id > (int) $current->id;
    }
}
