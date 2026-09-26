<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Jobs;

use App\Core\AgenticAi\Actions\GenerateCaseAgentBriefAction;
use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefAlreadyReadyException;
use App\Core\AgenticAi\Exceptions\CaseAgentBriefCannotGenerateException;
use App\Core\AgenticAi\Repositories\CaseAgentBriefRepository;
use App\Core\AgenticAi\Services\CaseAgentBriefDebugLogger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class GenerateCaseAgentBriefJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 240;

    public function __construct(
        public readonly int $briefId,
        public readonly int $patientId,
        public readonly int $caseId,
        public readonly int $actingTherapistId,
    ) {}

    public function handle(
        GenerateCaseAgentBriefAction $action,
        CaseAgentBriefRepository $briefRepository,
        CaseAgentBriefDebugLogger $debugLogger,
    ): void {
        $debugLogger->event('job.start', [
            'brief' => $this->briefId,
            'case' => $this->caseId,
            'patient' => $this->patientId,
            'therapist' => $this->actingTherapistId,
        ]);

        try {
            $action->execute(new LoadCaseAgentContextData(
                patientId: $this->patientId,
                caseId: $this->caseId,
                actingTherapistId: $this->actingTherapistId,
            ));
        } catch (CaseAgentBriefAlreadyReadyException) {
            return;
        } catch (CaseAgentBriefCannotGenerateException) {
            return;
        } catch (Throwable $exception) {
            $brief = $briefRepository->findById($this->briefId);

            if ($brief !== null) {
                $briefRepository->markFailed(
                    $brief,
                    'The case brief could not be generated. Try again.',
                );
            }

            $debugLogger->event('job.failed', [
                'brief' => $this->briefId,
                'case' => $this->caseId,
                'exception' => $exception::class,
            ]);
            Log::error('case_agent_brief.job_failed', [
                'brief_id' => $this->briefId,
                'case_id' => $this->caseId,
                'exception' => $exception::class,
            ]);
        }
    }
}
