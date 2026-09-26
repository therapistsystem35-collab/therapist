<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Actions;

use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Jobs\GenerateCaseAgentBriefJob;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRepository;
use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Core\AgenticAi\Services\CaseAgentBriefDebugLogger;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\Patients\Services\PatientService;

final class QueueCaseAgentBriefAction
{
    public function __construct(
        private readonly PatientService $patientService,
        private readonly InjuryService $injuryService,
        private readonly CaseAgentBriefRepository $briefRepository,
        private readonly CaseAgentBriefUsageRepository $usageRepository,
        private readonly CaseAgentBriefDebugLogger $debugLogger,
    ) {}

    public function execute(LoadCaseAgentContextData $data): CaseAgentBrief
    {
        $patient = $this->patientService->findForTherapist(
            $data->patientId,
            $data->actingTherapistId,
        );

        if ($patient === null) {
            throw new CaseAgentBriefCannotGenerateException;
        }

        $case = $this->injuryService->findOwnedCaseForTherapist(
            $data->caseId,
            (int) $patient->user_id,
            $data->actingTherapistId,
        );

        if ($case === null) {
            throw new CaseAgentBriefCannotGenerateException;
        }

        if (CaseMutationGuard::isClosed($case)) {
            throw new CaseAgentBriefCannotGenerateException('This case is closed.');
        }

        $brief = $this->briefRepository->findOwnedForTherapist(
            $data->caseId,
            $data->actingTherapistId,
        );

        if ($brief !== null && $brief->status === CaseAgentBriefStatus::Pending) {
            if (! $this->briefRepository->isPendingStale($brief)) {
                $this->debugLogger->event('queue.skip_fresh_pending', $this->ids($brief, $data));

                return $brief;
            }

            $brief = $this->briefRepository->markPending($brief);
            $this->debugLogger->event('queue.redispatch_stale', $this->ids($brief, $data));
            $this->dispatchJob($brief, $data);

            return $brief;
        }

        $this->usageRepository->consume($data->actingTherapistId);

        $event = $brief !== null && $brief->status === CaseAgentBriefStatus::Ready
            ? 'queue.regenerated'
            : 'queue.dispatched';

        if ($brief === null) {
            $brief = $this->briefRepository->createPending(
                (int) $case->id,
                (int) $patient->id,
                $data->actingTherapistId,
            );
        } elseif ($brief->status === CaseAgentBriefStatus::Ready) {
            $this->briefRepository->archive($brief);
            $brief = $this->briefRepository->createPending(
                (int) $case->id,
                (int) $patient->id,
                $data->actingTherapistId,
            );
        } else {
            $brief = $this->briefRepository->markPending($brief);
        }

        $this->debugLogger->event($event, $this->ids($brief, $data));
        $this->dispatchJob($brief, $data);

        return $brief;
    }

    /**
     * @return array<string, int>
     */
    private function ids(CaseAgentBrief $brief, LoadCaseAgentContextData $data): array
    {
        return [
            'brief' => (int) $brief->id,
            'case' => $data->caseId,
            'patient' => $data->patientId,
            'therapist' => $data->actingTherapistId,
        ];
    }

    private function dispatchJob(CaseAgentBrief $brief, LoadCaseAgentContextData $data): void
    {
        GenerateCaseAgentBriefJob::dispatch(
            (int) $brief->id,
            $data->patientId,
            $data->caseId,
            $data->actingTherapistId,
        );
    }
}
