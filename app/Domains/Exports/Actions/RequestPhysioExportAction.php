<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\DTO\RequestPhysioExportData;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Exceptions\PhysioExportAlreadyInProgressException;
use App\Domains\Exports\Jobs\GeneratePhysioExportJob;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

final class RequestPhysioExportAction
{
    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(RequestPhysioExportData $data): PhysioExportRequest
    {
        $alreadyInProgress = PhysioExportRequest::query()
            ->where('therapist_id', $data->therapistId)
            ->whereIn('status', [
                TherapistExportStatus::Pending->value,
                TherapistExportStatus::Generating->value,
            ])
            ->exists();

        if ($alreadyInProgress) {
            throw new PhysioExportAlreadyInProgressException(
                'An export is already in progress. Please wait for it to finish before starting another.',
            );
        }

        $request = PhysioExportRequest::create([
            'therapist_id' => $data->therapistId,
            'requested_by' => $data->requestedBy,
            'export_type' => $data->exportType,
            'payload' => $data->payload,
            'status' => TherapistExportStatus::Pending,
            'requested_at' => now(),
        ]);

        GeneratePhysioExportJob::dispatch($request->id)->afterCommit();

        $this->auditLogService->log(
            'physio.export_requested',
            $request,
            $data->requestedBy,
            [],
            [
                'therapist_id' => $data->therapistId,
                'export_type' => $data->exportType->value,
            ],
        );

        return $request;
    }
}
