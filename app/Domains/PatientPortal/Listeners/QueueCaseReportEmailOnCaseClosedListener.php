<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Listeners;

use App\Domains\Injuries\Events\CaseClosedWithReport;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Actions\QueuePatientCaseReportEmailAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Queues the patient case-report email after first close-with-report.
 * Keeps idempotency / approval checks inside QueuePatientCaseReportEmailAction.
 */
final class QueueCaseReportEmailOnCaseClosedListener implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(
        private readonly QueuePatientCaseReportEmailAction $queueCaseReportEmail,
    ) {}

    public function handle(CaseClosedWithReport $event): void
    {
        $injury = Injury::query()->find($event->injuryId);

        if (! $injury instanceof Injury) {
            return;
        }

        $this->queueCaseReportEmail->execute($injury, $event->trigger);
    }
}
