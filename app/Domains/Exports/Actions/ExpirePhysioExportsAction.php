<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Core\Logging\LogRedactor;
use App\Domains\Exports\DTO\ExportCleanupResult;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Storage\Support\PatientDocumentStorage;
use App\Core\Audit\Services\AuditLogService;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

final class ExpirePhysioExportsAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(): ExportCleanupResult
    {
        $expired = 0;
        $failed = 0;
        $messages = [];

        PhysioExportRequest::query()
            ->where('status', TherapistExportStatus::Ready->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->orderBy('id')
            ->chunkById(100, function (Collection $requests) use (&$expired, &$failed, &$messages): void {
                foreach ($requests as $request) {
                    try {
                        if ($request->r2_path !== null && PatientDocumentStorage::disk()->exists($request->r2_path)) {
                            PatientDocumentStorage::disk()->delete($request->r2_path);
                        }
                    } catch (Throwable $exception) {
                        $failed++;
                        $exceptionClass = $exception::class;
                        $messages[] = "Request {$request->id}: R2 delete failed, expiring row anyway ({$exceptionClass})";

                        try {
                            $this->auditLogService->log(
                                'physio.export_expire_failed',
                                $request,
                                null,
                                [],
                                [
                                    'therapist_id' => $request->therapist_id,
                                    'export_type' => $request->export_type->value,
                                    'exception_class' => $exceptionClass,
                                    'error' => LogRedactor::maskSensitiveSubstrings($exception->getMessage()),
                                ],
                            );
                        } catch (Throwable) {
                        }
                    }

                    $request->forceFill([
                        'status' => TherapistExportStatus::Expired,
                        'r2_path' => null,
                    ])->save();

                    $this->auditLogService->log(
                        'physio.export_expired',
                        $request,
                        null,
                        [],
                        [
                            'therapist_id' => $request->therapist_id,
                            'export_type' => $request->export_type->value,
                        ],
                    );

                    $expired++;
                }
            });

        return new ExportCleanupResult(processed: $expired, failed: $failed, messages: $messages);
    }
}
