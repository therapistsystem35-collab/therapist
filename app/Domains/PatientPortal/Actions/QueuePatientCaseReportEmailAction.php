<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Logging\LogRedactor;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Jobs\SendPatientCaseReportEmailJob;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class QueuePatientCaseReportEmailAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(Injury $injury, string $trigger): void
    {
        try {
            $current = Injury::query()->find($injury->id);

            if (! $current instanceof Injury || $current->status !== 'closed' || ! $current->hasReport()) {
                return;
            }

            $patient = $this->resolvePatient($current);

            if (! $patient instanceof Patient) {
                $this->auditSkip($current, 'patient_relationship_missing', $trigger);

                return;
            }

            if ($patient->reports_access_status !== PatientReportsAccessStatus::Approved) {
                $this->auditSkip($current, 'not_approved', $trigger);

                return;
            }

            $token = DB::transaction(function () use ($current): ?string {
                $locked = Injury::query()->lockForUpdate()->find($current->id);

                if (! $locked instanceof Injury
                    || $locked->status !== 'closed'
                    || ! $locked->hasReport()
                    || $locked->report_emailed_at !== null
                    || $locked->report_email_delivery_token !== null) {
                    return null;
                }

                $token = (string) Str::uuid();

                $locked->forceFill([
                    'report_email_delivery_token' => $token,
                    'report_email_queued_at' => now(),
                ])->save();

                return $token;
            });

            if ($token === null) {
                return;
            }

            try {
                SendPatientCaseReportEmailJob::dispatch((int) $current->id, $token)->afterCommit();
            } catch (Throwable $failure) {
                Injury::query()
                    ->whereKey($current->id)
                    ->where('report_email_delivery_token', $token)
                    ->update([
                        'report_email_delivery_token' => null,
                        'report_email_queued_at' => null,
                    ]);

                $this->auditFailure($current, $failure, $trigger, 'dispatch');
            }
        } catch (Throwable $failure) {
            $this->auditFailure($injury, $failure, $trigger, 'coordination');
        }
    }

    private function resolvePatient(Injury $injury): ?Patient
    {
        return Patient::query()
            ->where('user_id', $injury->user_id)
            ->where('therapist_id', $injury->therapist_id)
            ->first();
    }

    private function auditSkip(Injury $injury, string $reason, string $trigger): void
    {
        $this->safeAudit(AuditAction::PatientCaseReportEmailSkipped, $injury, [
            'reason' => $reason,
            'trigger' => $trigger,
        ]);
    }

    private function auditFailure(Injury $injury, Throwable $failure, string $trigger, string $stage): void
    {
        $context = [
            'injury_id' => (int) $injury->id,
            'trigger' => $trigger,
            'stage' => $stage,
            'exception_class' => $failure::class,
            'error' => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),
        ];

        try {
            Log::error('patient.case_report_email_failed', $context);
        } catch (Throwable) {
            // Logging must never affect the case-close or approval flow.
        }

        $this->safeAudit(AuditAction::PatientCaseReportEmailFailed, $injury, $context);
    }

    /** @param array<string, mixed> $values */
    private function safeAudit(AuditAction $action, Injury $injury, array $values): void
    {
        try {
            $this->auditLogService->log($action, $injury, null, [], $values);
        } catch (Throwable) {
            // Audit failure must not affect the case-close or approval flow.
        }
    }
}
