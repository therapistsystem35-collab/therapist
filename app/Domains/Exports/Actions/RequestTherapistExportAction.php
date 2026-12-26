<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Exceptions\TherapistExportAlreadyInProgressException;
use App\Domains\Exports\Jobs\GenerateTherapistExportJob;
use App\Domains\Exports\Models\TherapistExportRequest;

final class RequestTherapistExportAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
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
            AuditAction::TherapistExportRequested,
            $request,
            $requestedByAdminId,
            [],
            ['therapist_id' => $therapistId],
        );

        return $request;
    }
}
