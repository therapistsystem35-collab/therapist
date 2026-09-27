<?php

declare(strict_types=1);

namespace App\Domains\Exports\Support;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Logging\LogRedactor;
use App\Domains\Exports\DTO\ExportCleanupResult;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Storage\Support\PatientDocumentStorage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Throwable;

final class ExpireExportsEngine
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(ExportTenantStrategy $strategy): ExportCleanupResult
    {
        $expired = 0;
        $failed = 0;
        $messages = [];

        $strategy->modelClass::query()
            ->where('status', TherapistExportStatus::Ready->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->orderBy('id')
            ->chunkById(100, function (Collection $requests) use ($strategy, &$expired, &$failed, &$messages): void {
                foreach ($requests as $request) {
                    /** @var Model $request */
                    try {
                        $r2Path = $request->getAttribute('r2_path');

                        if ($r2Path !== null && PatientDocumentStorage::disk()->exists($r2Path)) {
                            PatientDocumentStorage::disk()->delete($r2Path);
                        }
                    } catch (Throwable $exception) {
                        $failed++;
                        $exceptionClass = $exception::class;
                        $messages[] = "Request {$request->getKey()}: R2 delete failed, expiring row anyway ({$exceptionClass})";

                        try {
                            $this->auditLogService->log(
                                $strategy->auditAction('expire_failed'),
                                $request,
                                null,
                                [],
                                [
                                    ...$strategy->auditContext($request),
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
                        $strategy->auditAction('expired'),
                        $request,
                        null,
                        [],
                        $strategy->auditContext($request),
                    );

                    $expired++;
                }
            });

        return new ExportCleanupResult(processed: $expired, failed: $failed, messages: $messages);
    }
}
