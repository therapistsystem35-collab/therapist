<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Exceptions\TherapistExportNotAvailableException;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Storage\Support\PatientDocumentStorage;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Presenters\UserNamePresenter;

final class GenerateTherapistExportDownloadUrlAction
{
    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(TherapistExportRequest $request, int $downloadedByAdminId): string
    {
        if (! $request->isReadyAndNotExpired() || $request->r2_path === null) {
            throw new TherapistExportNotAvailableException(match (true) {
                $request->status === TherapistExportStatus::Pending,
                $request->status === TherapistExportStatus::Generating => 'This export is still being generated. You will be notified when it is ready.',
                $request->status === TherapistExportStatus::Failed => 'This export failed to generate. Please request a new export.',
                default => 'This export has expired. Please request a new export.',
            });
        }

        $fileName = $this->buildFileName($request);

        // 5-minute expiry, mirroring PatientDocumentService::temporaryDownloadUrl() —
        // never persist the signed URL itself, only r2_path is stored on the model.
        $url = PatientDocumentStorage::disk()->temporaryUrl(
            $request->r2_path,
            now()->addMinutes(5),
            [
                'ResponseContentDisposition' => 'attachment; filename="'.addslashes($fileName).'"',
            ],
        );

        $this->auditLogService->log(
            'therapist.export_downloaded',
            $request,
            $downloadedByAdminId,
            [],
            ['therapist_id' => $request->therapist_id],
        );

        return $url;
    }

    private function buildFileName(TherapistExportRequest $request): string
    {
        $therapistName = UserNamePresenter::format($request->therapist) ?: 'Therapist';
        $safeName = preg_replace('/[^\pL\pN]+/u', '_', $therapistName) ?? 'Therapist';
        $date = $request->generated_at?->format('Ymd') ?? now()->format('Ymd');

        return trim($safeName, '_')."_Export_{$date}.zip";
    }
}
