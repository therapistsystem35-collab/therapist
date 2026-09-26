<?php

declare(strict_types=1);

namespace App\Domains\Exports\Support;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Storage\Support\PatientDocumentStorage;
use Illuminate\Database\Eloquent\Model;

final class ExportDownloadUrlEngine
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(Model $request, int $downloadedByUserId, ExportTenantStrategy $strategy): string
    {
        if ($strategy->requireRequesterMatch
            && (int) $request->getAttribute('requested_by') !== $downloadedByUserId) {
            throw $strategy->notAvailable('You are not authorized to download this export.');
        }

        $isReady = method_exists($request, 'isReadyAndNotExpired')
            ? $request->isReadyAndNotExpired()
            : false;

        if (! $isReady || $request->getAttribute('r2_path') === null) {
            $status = $request->getAttribute('status');

            throw $strategy->notAvailable(match (true) {
                $status === TherapistExportStatus::Pending,
                $status === TherapistExportStatus::Generating => 'This export is still being generated. You will be notified when it is ready.',
                $status === TherapistExportStatus::Failed => 'This export failed to generate. Please request a new export.',
                default => 'This export has expired. Please request a new export.',
            });
        }

        $fileName = $strategy->downloadFileName($request);
        $r2Path = (string) $request->getAttribute('r2_path');

        // 5-minute expiry — never persist the signed URL itself.
        $url = PatientDocumentStorage::disk()->temporaryUrl(
            $r2Path,
            now()->addMinutes(5),
            [
                'ResponseContentDisposition' => 'attachment; filename="'.addslashes($fileName).'"',
            ],
        );

        $this->auditLogService->log(
            $strategy->auditAction('downloaded'),
            $request,
            $downloadedByUserId,
            [],
            $strategy->auditContext($request),
        );

        return $url;
    }
}
