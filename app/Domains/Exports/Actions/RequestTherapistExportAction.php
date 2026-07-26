<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Exceptions\TherapistExportAlreadyInProgressException;
use App\Domains\Exports\Jobs\GenerateTherapistExportJob;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

final class RequestTherapistExportAction
{
    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(int $therapistId, int $requestedByAdminId): TherapistExportRequest
    {
        $alreadyInProgress = TherapistExportRequest::query()
            ->where('therapist_id', $therapistId)
            ->whereIn('status', [
                TherapistExportStatus::Pending->value,
                TherapistExportStatus::Generating->value,
            ])
            ->exists();

        if ($alreadyInProgress) {
            throw new TherapistExportAlreadyInProgressException(
                'An export is already in progress for this therapist.',
            );
        }

        $request = TherapistExportRequest::create([
            'therapist_id' => $therapistId,
            'requested_by' => $requestedByAdminId,
            'status' => TherapistExportStatus::Pending,
            'requested_at' => now(),
        ]);

        GenerateTherapistExportJob::dispatch($request->id)->afterCommit();

        $this->auditLogService->log(
            'therapist.export_requested',
            $request,
            $requestedByAdminId,
            [],
            ['therapist_id' => $therapistId],
        );

        return $request;
    }
}
