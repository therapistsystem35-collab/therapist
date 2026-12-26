<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Logging\LogRedactor;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Actions\SendPatientCaseReportEmailAction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

final class SendPatientCaseReportEmailJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function __construct(
        public readonly int $injuryId,
        public readonly string $deliveryToken,
    ) {}

    public function handle(SendPatientCaseReportEmailAction $sendAction): void
    {
        try {
            $sendAction->execute($this->injuryId, $this->deliveryToken);
        } catch (Throwable $failure) {
            try {
                Log::warning('patient.case_report_email_retry', [
                    'injury_id' => $this->injuryId,
                    'attempt' => $this->attempts(),
                    'exception_class' => $failure::class,
                    'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
                ]);
            } catch (Throwable) {
                // Logging must never replace the delivery failure.
            }

            throw new RuntimeException('Case report email delivery failed.');
        }
    }

    public function failed(Throwable $failure): void
    {
        $injury = Injury::query()->find($this->injuryId);

        if (! $injury instanceof Injury || $injury->report_email_delivery_token !== $this->deliveryToken) {
            return;
        }

        $values = [
            'stage' => 'delivery',
            'attempts' => $this->tries,
            'exception_class' => $failure::class,
            'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
        ];

        try {
            app(AuditLogService::class)->log(
                AuditAction::PatientCaseReportEmailFailed,
                $injury,
                null,
                [],
                $values,
            );
        } catch (Throwable) {
            // The durable delivery token remains for operational recovery.
        }
    }
}
