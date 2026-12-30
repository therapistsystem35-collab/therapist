<?php

declare(strict_types=1);

namespace App\Core\AgenticAi\Jobs;

use App\Core\AgenticAi\Actions\GenerateCaseAgentBriefAction;
use App\Core\AgenticAi\DTO\LoadCaseAgentContextData;
use App\Core\AgenticAi\Services\CaseAgentBriefDebugLogger;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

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
    ) {
        // Its $timeout is above the 'redis' connection's 90 s retry_after (config/queue.php 'long').
        $this->onConnection('long');
    }

    public function handle(
        GenerateCaseAgentBriefAction $action,
        CaseAgentBriefDebugLogger $debugLogger,
    ): void {
        $debugLogger->event('job.start', [
            'brief' => $this->briefId,
            'case' => $this->caseId,
            'patient' => $this->patientId,
            'therapist' => $this->actingTherapistId,
        ]);

        $action->execute(new LoadCaseAgentContextData(
            patientId: $this->patientId,
            caseId: $this->caseId,
            actingTherapistId: $this->actingTherapistId,
        ));
    }
}
