<?php

declare(strict_types=1);

namespace App\Domains\Exports\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Database\PostgresStatementTimeout;
use App\Core\Logging\LogRedactor;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\Exports\Models\PatientExportRequest;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Notifications\Events\System\ExportFailed;
use App\Domains\Notifications\Events\System\ExportReady;
use App\Domains\Notifications\Services\NotificationService;
use App\Domains\Users\Support\SystemActor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Generates one pending export request on the exports queue, then tells the requester it is ready
 * or why it failed. The four export kinds (admin, patient, physio, therapist) differ only in the
 * hooks below. Each subclass keeps its own constructor and request id property: both are part of
 * the queued payload.
 *
 * @template TRequest of AdminExportRequest|PatientExportRequest|PhysioExportRequest|TherapistExportRequest
 */
abstract class AbstractExportGenerationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * No automatic retry: a partial re-run risks duplicate R2 objects and confusing status
     * transitions. On failure the requester starts a fresh export.
     */
    public int $tries = 1;

    /** @return TRequest|null */
    abstract protected function findRequest(): ?Model;

    /**
     * Runs the export action for the request; the request's expires_at must be current afterwards.
     *
     * @param  TRequest  $request
     */
    abstract protected function generate(Model $request): void;

    /**
     * The name the ready and failed notifications show.
     *
     * @param  TRequest  $request
     */
    abstract protected function ownerName(Model $request): string;

    abstract protected function downloadRouteName(): string;

    /** @param  TRequest  $request */
    abstract protected function exportLabel(Model $request): ?string;

    abstract protected function failedAuditAction(): AuditAction;

    /**
     * @param  TRequest  $request
     * @return array<string, mixed>
     */
    abstract protected function failedAuditMetadata(Model $request, Throwable $exception): array;

    /** Log prefix, e.g. "Physio export". */
    abstract protected function logLabel(): string;

    /** @return array<string, int> the request id under its log key */
    abstract protected function logContext(): array;

    /**
     * Whether a failure to save the failed status, write the audit row or send the notification
     * is logged on its own line.
     */
    protected function logsStepFailures(): bool
    {
        return true;
    }

    public function handle(AuditLogService $auditLogService, NotificationService $notificationService): void
    {
        $request = $this->findRequest();

        if ($request === null) {
            return;
        }

        if ($request->status !== TherapistExportStatus::Pending) {
            // Already generating/ready/failed — never double-process the same request.
            return;
        }

        try {
            PostgresStatementTimeout::raise();
            $this->generate($request);

            $expiresAt = $request->expires_at !== null
                ? $request->expires_at->format('M d, Y H:i').' Beirut time'
                : '';

            $notificationService->notify(new ExportReady(
                requestedByUserId: (int) $request->requested_by,
                fromUserId: SystemActor::userId() ?? (int) $request->requested_by,
                therapistName: $this->ownerName($request),
                expiresAt: $expiresAt,
                downloadUrl: route($this->downloadRouteName(), $request),
                expiresAtIso: $request->expires_at?->toIso8601String(),
                exportLabel: $this->exportLabel($request),
            ));
        } catch (Throwable $exception) {
            $this->markFailed($request, $exception, $auditLogService, $notificationService);
        }
    }

    /**
     * Reached on a queue-worker timeout kill, which bypasses handle()'s own try/catch entirely.
     */
    public function failed(Throwable $exception): void
    {
        $request = $this->findRequest();

        if ($request === null) {
            return;
        }

        // Already resolved (Ready/Failed/Expired) by the normal handle() path — don't clobber it.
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

    /**
     * @param  TRequest  $request
     */
    private function markFailed(
        Model $request,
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
            $this->logStepFailure('could not persist failed status.', $saveException);
        }

        try {
            $auditLogService->log(
                $this->failedAuditAction(),
                $request,
                (int) $request->requested_by,
                [],
                $this->failedAuditMetadata($request, $exception),
            );
        } catch (Throwable $auditException) {
            $this->logStepFailure('could not write failure audit log.', $auditException);
        }

        try {
            $notificationService->notify(new ExportFailed(
                requestedByUserId: (int) $request->requested_by,
                fromUserId: SystemActor::userId() ?? (int) $request->requested_by,
                therapistName: $this->ownerName($request),
                reason: $reason,
                exportLabel: $this->exportLabel($request),
            ));
        } catch (Throwable $notificationException) {
            $this->logStepFailure('could not send failure notification.', $notificationException);
        }

        $this->writeLog($this->logLabel().' generation failed.', $exception);
    }

    private function logStepFailure(string $what, Throwable $exception): void
    {
        if ($this->logsStepFailures()) {
            $this->writeLog($this->logLabel().': '.$what, $exception);
        }
    }

    private function writeLog(string $message, Throwable $exception): void
    {
        try {
            Log::log('error', $message, [
                ...$this->logContext(),
                'exception_class' => $exception::class,
                'error' => LogRedactor::maskSensitiveSubstrings($exception->getMessage()),
            ]);
        } catch (Throwable) {
            // Logging must never escape the queue retry boundary.
        }
    }
}
