<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Actions;

use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Enums\CaseAgentBriefStatus;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefNotEnabledException;
use App\Core\AgenticAi\Jobs\GenerateCaseAgentBriefJob;
use App\Core\AgenticAi\Models\CaseAgentBrief;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRepository;
use App\Core\AgenticAi\Repositories\CaseAgentBriefUsageRepository;
use App\Core\AgenticAi\Services\CaseAgentBriefDebugLogger;
use App\Core\AgenticAi\Services\CaseAgentCaseAccess;
use App\Domains\Injuries\Support\CaseMutationGuard;

final class QueueCaseAgentBriefAction
{
    public function __construct(
        private readonly CaseAgentCaseAccess $caseAccess,
        private readonly CaseAgentBriefRepository $briefRepository,
        private readonly CaseAgentBriefUsageRepository $usageRepository,
        private readonly CaseAgentBriefDebugLogger $debugLogger,
    ) {}

    public function execute(LoadCaseAgentContextData $data): CaseAgentBrief
    {
        $owned = $this->caseAccess->find($data->patientId, $data->caseId, $data->actingTherapistId);

        if ($owned === null) {
            throw new CaseAgentBriefCannotGenerateException;
        }

        if (CaseMutationGuard::isClosed($owned->case)) {
            throw new CaseAgentBriefCannotGenerateException('This case is closed.');
        }

        $brief = $this->briefRepository->findOwnedForTherapist(
            $data->caseId,
            $data->actingTherapistId,
        );

        if (! $this->usageRepository->isEnabled($data->actingTherapistId)
            && ! ($brief !== null && $brief->status === CaseAgentBriefStatus::Pending)) {
            throw new CaseAgentBriefNotEnabledException;
        }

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
                (int) $owned->case->id,
                (int) $owned->patient->id,
                $data->actingTherapistId,
            );
        } elseif ($brief->status === CaseAgentBriefStatus::Ready) {
            $this->briefRepository->archive($brief);
            $brief = $this->briefRepository->createPending(
                (int) $owned->case->id,
                (int) $owned->patient->id,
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
