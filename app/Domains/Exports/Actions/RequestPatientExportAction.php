<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Exports\DTO\RequestPatientExportData;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Exceptions\PatientExportAlreadyInProgressException;
use App\Domains\Exports\Jobs\GeneratePatientExportJob;
use App\Domains\Exports\Models\PatientExportRequest;

final class RequestPatientExportAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(RequestPatientExportData $data): PatientExportRequest
    {
        $alreadyInProgress = PatientExportRequest::query()
            ->where('patient_user_id', $data->patientUserId)
            ->whereIn('status', [
                TherapistExportStatus::Pending->value,
                TherapistExportStatus::Generating->value,
            ])
            ->exists();

        if ($alreadyInProgress) {
            throw new PatientExportAlreadyInProgressException(
                'An export is already in progress. Please wait for it to finish before starting another.',
            );
        }

        $request = PatientExportRequest::create([
            'patient_user_id' => $data->patientUserId,
            'requested_by' => $data->requestedBy,
            'export_type' => $data->exportType,
            'payload' => $data->payload,
            'status' => TherapistExportStatus::Pending,
            'requested_at' => now(),
        ]);

        GeneratePatientExportJob::dispatch((int) $request->id, app()->getLocale())->afterCommit();

        $this->auditLogService->log(
            AuditAction::PatientExportRequested,
            $request,
            $data->requestedBy,
            [],
            [
                'patient_user_id' => $data->patientUserId,
                'export_type' => $data->exportType->value,
            ],
        );

        return $request;
    }
}
