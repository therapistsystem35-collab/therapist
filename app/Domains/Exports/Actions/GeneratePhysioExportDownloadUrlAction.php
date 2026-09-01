<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Exceptions\PhysioExportNotAvailableException;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

final class GeneratePhysioExportDownloadUrlAction
{
    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(PhysioExportRequest $request, int $downloadedByUserId): string
    {
        if ((int) $request->requested_by !== $downloadedByUserId) {
            throw new PhysioExportNotAvailableException('You are not authorized to download this export.');
        }

        if (! $request->isReadyAndNotExpired() || $request->r2_path === null) {
            throw new PhysioExportNotAvailableException(match (true) {
                $request->status === TherapistExportStatus::Pending,
                $request->status === TherapistExportStatus::Generating => 'This export is still being generated. You will be notified when it is ready.',
                $request->status === TherapistExportStatus::Failed => 'This export failed to generate. Please request a new export.',
                default => 'This export has expired. Please request a new export.',
            });
        }

        $fileName = $request->file_name ?? 'export.'.$request->export_type->extension();

        $url = PatientDocumentStorage::disk()->temporaryUrl(
            $request->r2_path,
            now()->addMinutes(5),
            [
                'ResponseContentDisposition' => 'attachment; filename="'.addslashes($fileName).'"',
            ],
        );

        $this->auditLogService->log(
            'physio.export_downloaded',
            $request,
            $downloadedByUserId,
            [],
            [
                'therapist_id' => $request->therapist_id,
                'export_type' => $request->export_type->value,
            ],
        );

        return $url;
    }
}
