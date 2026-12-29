<?php

declare(strict_types=1);

namespace App\Domains\Exports\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Database\PostgresStatementTimeout;
use App\Core\Logging\LogRedactor;
use App\Domains\Exports\Actions\GenerateTherapistExportAction;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\TherapistExportRequest;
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

final class GenerateTherapistExportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * No automatic retry: a partial re-run risks duplicate R2 objects and
     * confusing status transitions. On failure the admin re-triggers manually
     * via a fresh TherapistExportRequest (see RequestTherapistExportAction).
     */
    public int $tries = 1;

    /**
     * Multi-minute job for large accounts (500 patients, years of sessions).
     * Must stay comfortably below the 'exports' connection's retry_after
     * (config/queue.php) or the queue driver will consider the job's
     * reservation expired mid-run and re-dispatch it while still executing.
     */
    public int $timeout = 1800;

    public function __construct(
        public readonly int $therapistExportRequestId,
    ) {
        // Illuminate\Bus\Queueable already declares untyped $connection/$queue
        // properties with no default value — redeclaring them here (even
        // untyped, with a default) is a fatal trait/class property composition
        // conflict in PHP (confirmed by testing). Assigning at construction
        // time instead avoids redeclaring the property at all.
        $this->connection = 'exports';
        $this->queue = 'exports';
    }

    public function handle(
        GenerateTherapistExportAction $action,
        AuditLogService $auditLogService,
        NotificationService $notificationService,
    ): void {
        $request = TherapistExportRequest::query()->find($this->therapistExportRequestId);

        if ($request === null) {
            return;
        }

        if ($request->status !== TherapistExportStatus::Pending) {
            // Already generating/ready/failed — never double-process the same request.
            return;
        }

        try {
            PostgresStatementTimeout::raise();
            $action->execute($request);

            $therapistUser = User::query()->find($request->therapist_id);
            $therapistName = ($therapistUser?->fullName() ?? '') ?: 'Therapist';
            $expiresAt = $request->expires_at !== null
                ? $request->expires_at->format('M d, Y H:i').' Beirut time'
                : '';

            $notificationService->notify(new ExportReady(
                requestedByUserId: (int) $request->requested_by,
                fromUserId: $this->systemUserId() ?? (int) $request->requested_by,
                therapistName: $therapistName,
                expiresAt: $expiresAt,
                downloadUrl: route('admin.therapist-exports.download', $request),
                expiresAtIso: $request->expires_at?->toIso8601String(),
            ));
        } catch (Throwable $exception) {
            $this->markFailed($request, $exception, $auditLogService, $notificationService);
        }
    }

    // Reached on a queue-worker timeout kill, which bypasses handle()'s own try/catch entirely.
    public function failed(Throwable $exception): void
    {
        $request = TherapistExportRequest::query()->find($this->therapistExportRequestId);

        if ($request === null) {
            return;
        }

        if (! in_array($request->status, [TherapistExportStatus::Pending, TherapistExportStatus::Generating], true)) {
            // Already resolved (Ready/Failed/Expired) by the normal handle() path — don't clobber it.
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
        TherapistExportRequest $request,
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
            $this->writeLog('error', 'Therapist export: could not persist failed status.', $saveException);
        }

        try {
            $auditLogService->log(
                AuditAction::TherapistExportFailed,
                $request,
                (int) $request->requested_by,
                [],
                [
                    'therapist_id' => $request->therapist_id,
                    'exception_class' => $exception::class,
                ],
            );
        } catch (Throwable $auditException) {
            $this->writeLog('error', 'Therapist export: could not write failure audit log.', $auditException);
        }

        try {
            $therapistUser = User::query()->find($request->therapist_id);
            $therapistName = ($therapistUser?->fullName() ?? '') ?: 'Therapist';

            $notificationService->notify(new ExportFailed(
                requestedByUserId: (int) $request->requested_by,
                fromUserId: $this->systemUserId() ?? (int) $request->requested_by,
                therapistName: $therapistName,
                reason: $reason,
            ));
        } catch (Throwable $notificationException) {
            $this->writeLog('error', 'Therapist export: could not send failure notification.', $notificationException);
        }

        $this->writeLog('error', 'Therapist export generation failed.', $exception);
    }

    private function writeLog(string $level, string $message, Throwable $exception): void
    {
        try {
            Log::log($level, $message, [
                'therapist_export_request_id' => $this->therapistExportRequestId,
                'exception_class' => $exception::class,
                'error' => LogRedactor::maskSensitiveSubstrings($exception->getMessage()),
            ]);
        } catch (Throwable) {
            // Logging must never escape the queue retry boundary.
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
