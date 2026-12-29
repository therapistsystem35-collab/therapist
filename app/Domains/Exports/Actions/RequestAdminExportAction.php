<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\Exports\DTO\RequestAdminExportData;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Exceptions\AdminExportAlreadyInProgressException;
use App\Domains\Exports\Jobs\GenerateAdminExportJob;
use App\Domains\Exports\Models\AdminExportRequest;

final class RequestAdminExportAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(RequestAdminExportData $data): AdminExportRequest
    {
        $alreadyInProgress = AdminExportRequest::query()
            ->where('admin_id', $data->adminId)
            ->whereIn('status', [
                TherapistExportStatus::Pending->value,
                TherapistExportStatus::Generating->value,
            ])
            ->exists();

        if ($alreadyInProgress) {
            throw new AdminExportAlreadyInProgressException(
                'An export is already in progress. Please wait for it to finish before starting another.',
            );
        }

        $request = AdminExportRequest::create([
            'admin_id' => $data->adminId,
            'requested_by' => $data->requestedBy,
            'export_type' => $data->exportType,
            'payload' => $data->payload,
            'status' => TherapistExportStatus::Pending,
            'requested_at' => now(),
        ]);

        GenerateAdminExportJob::dispatch($request->id)->afterCommit();

        $this->auditLogService->log(
            AuditAction::AdminExportRequested,
            $request,
            $data->requestedBy,
            [],
            [
                'admin_id' => $data->adminId,
                'export_type' => $data->exportType->value,
            ],
        );

        return $request;
    }
}
