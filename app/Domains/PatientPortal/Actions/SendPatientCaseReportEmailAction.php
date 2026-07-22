<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Mail\PatientCaseReportMail;
use App\Domains\PatientPortal\Services\PatientCaseReportEmailRecipientResolver;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class SendPatientCaseReportEmailAction
{
    public function __construct(
        private readonly RenderPatientCaseReportAction $renderReport,
        private readonly PatientCaseReportEmailRecipientResolver $recipientResolver,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(int $injuryId, string $deliveryToken): void
    {
        $injury = Injury::query()->find($injuryId);

        if (! $injury instanceof Injury || $injury->report_email_delivery_token !== $deliveryToken) {
            return;
        }

        if ($injury->report_emailed_at !== null) {
            $this->clearDelivery($injuryId, $deliveryToken);

            return;
        }

        if ($injury->status !== 'closed' || ! $injury->hasReport()) {
            $this->skip($injury, $deliveryToken, 'case_reopened');

            return;
        }

        $patient = $this->resolvePatient($injury);

        if (! $patient instanceof Patient) {
            $this->skip($injury, $deliveryToken, 'patient_relationship_missing');

            return;
        }

        if ($patient->reports_access_status !== PatientReportsAccessStatus::Approved) {
            $this->skip($injury, $deliveryToken, 'not_approved');

            return;
        }

        $recipient = $this->recipientResolver->resolve($patient);

        if ($recipient === null || $recipient->email === null) {
            $this->skip($injury, $deliveryToken, 'no_email');

            return;
        }

        if (filter_var($recipient->email, FILTER_VALIDATE_EMAIL) === false) {
            $this->skip($injury, $deliveryToken, 'invalid_email');

            return;
        }

        $patientName = trim($patient->fullName());
        $pdfData = $this->renderReport->execute($injury)->output();
        $filename = 'case-report-'.$injuryId.'-'.now()->format('Y-m-d').'.pdf';

        Mail::to($recipient->email)->send(new PatientCaseReportMail(
            recipientName: $recipient->name,
            patientName: $patientName !== '' ? $patientName : 'the patient',
            pdfData: $pdfData,
            filename: $filename,
        ));

        $updated = Injury::query()
            ->whereKey($injuryId)
            ->where('report_email_delivery_token', $deliveryToken)
            ->whereNull('report_emailed_at')
            ->update([
                'report_emailed_at' => now(),
                'report_email_delivery_token' => null,
                'report_email_queued_at' => null,
            ]);

        if ($updated !== 1) {
            return;
        }

        $this->safeAudit('patient.case_report_emailed', $injury, [
            'channel' => 'email',
            'recipient_kind' => $recipient->kind,
            'recipient_user_id' => $recipient->userId,
        ]);
    }

    private function resolvePatient(Injury $injury): ?Patient
    {
        return Patient::query()
            ->where('user_id', $injury->user_id)
            ->where('therapist_id', $injury->therapist_id)
            ->with('user')
            ->first();
    }

    private function skip(Injury $injury, string $deliveryToken, string $reason): void
    {
        $this->clearDelivery((int) $injury->id, $deliveryToken);

        $values = ['reason' => $reason];

        try {
            Log::info('patient.case_report_email_skipped', [
                'injury_id' => (int) $injury->id,
                'reason' => $reason,
            ]);
        } catch (Throwable) {
            // Logging must never affect queued delivery handling.
        }

        $this->safeAudit('patient.case_report_email_skipped', $injury, $values);
    }

    private function clearDelivery(int $injuryId, string $deliveryToken): void
    {
        Injury::query()
            ->whereKey($injuryId)
            ->where('report_email_delivery_token', $deliveryToken)
            ->update([
                'report_email_delivery_token' => null,
                'report_email_queued_at' => null,
            ]);
    }

    /** @param array<string, mixed> $values */
    private function safeAudit(string $action, Injury $injury, array $values): void
    {
        try {
            $this->auditLogService->log($action, $injury, null, [], $values);
        } catch (Throwable) {
            // Audit failure after mail handoff must not cause a duplicate retry.
        }
    }
}
