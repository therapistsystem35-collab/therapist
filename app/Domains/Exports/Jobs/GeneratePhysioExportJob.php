<?php

declare(strict_types=1);

namespace App\Domains\Exports\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Database\PostgresStatementTimeout;
use App\Core\Logging\LogRedactor;
use App\Domains\Exports\Actions\GeneratePhysioExportAction;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Notifications\Events\System\ExportFailed;
use App\Domains\Notifications\Events\System\ExportReady;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class GeneratePhysioExportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(
        public readonly int $physioExportRequestId,
    ) {
        $this->connection = 'exports';
        $this->queue = 'exports';
    }

    public function handle(
        GeneratePhysioExportAction $action,
        AuditLogService $auditLogService,
        NotificationService $notificationService,
    ): void {
        $request = PhysioExportRequest::query()->find($this->physioExportRequestId);

        if ($request === null) {
            return;
        }

        if ($request->status !== TherapistExportStatus::Pending) {
            return;
        }

        try {
            PostgresStatementTimeout::raise();
            $action->execute($request);

            $request->refresh();

            $expiresAt = $request->expires_at !== null
                ? $request->expires_at->format('M d, Y H:i').' Beirut time'
                : '';

            $notificationService->notify(new ExportReady(
                requestedByUserId: (int) $request->requested_by,
                fromUserId: $this->systemUserId() ?? (int) $request->requested_by,
                therapistName: ($request->therapist?->fullName() ?? '') ?: 'Therapist',
                expiresAt: $expiresAt,
                downloadUrl: route('physio.exports.download', $request),
                expiresAtIso: $request->expires_at?->toIso8601String(),
                exportLabel: $request->export_type->label(),
            ));
        } catch (Throwable $exception) {
            $this->markFailed($request, $exception, $auditLogService, $notificationService);
        }
    }

    public function failed(Throwable $exception): void
    {
        $request = PhysioExportRequest::query()->find($this->physioExportRequestId);

        if ($request === null) {
            return;
        }

        if (! in_array($request->status, [TherapistExportStatus::Pending, TherapistExportStatus::Generating], true)) {
            return;
        }

        $this->markFailed(
            $request,
            $exception,
            app(AuditLogService::class),
            app(NotificationService::class),
        );
    }

    private function markFailed(
        PhysioExportRequest $request,
        Throwable $exception,
        AuditLogService $auditLogService,
        NotificationService $notificationService,
    ): void {
        $reason = LogRedactor::maskSensitiveSubstrings($exception->getMessage());

        try {
            $request->forceFill([
                'status' => TherapistExportStatus::Failed,
                'failure_reason' => $reason,
            ])->save();
        } catch (Throwable $saveException) {
            $this->writeLog('error', 'Physio export: could not persist failed status.', $saveException);
        }

        try {
            $auditLogService->log(
                AuditAction::PhysioExportFailed,
                $request,
                (int) $request->requested_by,
                [],
                [
                    'therapist_id' => $request->therapist_id,
                    'export_type' => $request->export_type->value,
                    'exception_class' => $exception::class,
                ],
            );
        } catch (Throwable $auditException) {
            $this->writeLog('error', 'Physio export: could not write failure audit log.', $auditException);
        }

        try {
            $notificationService->notify(new ExportFailed(
                requestedByUserId: (int) $request->requested_by,
                fromUserId: $this->systemUserId() ?? (int) $request->requested_by,
                therapistName: ($request->therapist?->fullName() ?? '') ?: 'Therapist',
                reason: $reason,
                exportLabel: $request->export_type->label(),
            ));
        } catch (Throwable $notificationException) {
            $this->writeLog('error', 'Physio export: could not send failure notification.', $notificationException);
        }

        $this->writeLog('error', 'Physio export generation failed.', $exception);
    }

    private function writeLog(string $level, string $message, Throwable $exception): void
    {
        try {
            Log::log($level, $message, [
                'physio_export_request_id' => $this->physioExportRequestId,
                'exception_class' => $exception::class,
                'error' => LogRedactor::maskSensitiveSubstrings($exception->getMessage()),
            ]);
        } catch (Throwable) {
        }
    }

    private function systemUserId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
