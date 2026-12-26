<?php

declare(strict_types=1);

namespace App\Domains\Exports\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Database\PostgresStatementTimeout;
use App\Core\Logging\LogRedactor;
use App\Domains\Exports\Actions\GeneratePatientExportAction;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\PatientExportRequest;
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
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Throwable;

final class GeneratePatientExportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    /** Locale of the request, so the queue worker prints the PDF in the patient's language. */
    public string $locale = 'en';

    public function __construct(
        public readonly int $patientExportRequestId,
        string $locale = 'en',
    ) {
        $this->locale = $locale === 'ar' ? 'ar' : 'en';
        $this->connection = 'exports';
        $this->queue = 'exports';
    }

    public function handle(
        GeneratePatientExportAction $action,
        AuditLogService $auditLogService,
        NotificationService $notificationService,
    ): void {
        $request = PatientExportRequest::query()->find($this->patientExportRequestId);

        if ($request === null) {
            return;
        }

        if ($request->status !== TherapistExportStatus::Pending) {
            return;
        }

        try {
            PostgresStatementTimeout::raise();
            $previousLocale = App::getLocale();
            App::setLocale($this->locale);

            try {
                $action->execute($request);
            } finally {
                App::setLocale($previousLocale);
            }

            $request->refresh();

            $expiresAt = $request->expires_at !== null
                ? $request->expires_at->format('M d, Y H:i').' Beirut time'
                : '';

            $notificationService->notify(new ExportReady(
                requestedByUserId: (int) $request->requested_by,
                fromUserId: $this->systemUserId() ?? (int) $request->requested_by,
                therapistName: 'Patient',
                expiresAt: $expiresAt,
                downloadUrl: route('patient.exports.download', $request),
                expiresAtIso: $request->expires_at?->toIso8601String(),
                exportLabel: $request->export_type->label(),
            ));
        } catch (Throwable $exception) {
            $this->markFailed($request, $exception, $auditLogService, $notificationService);
        }
    }

    public function failed(Throwable $exception): void
    {
        $request = PatientExportRequest::query()->find($this->patientExportRequestId);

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
        PatientExportRequest $request,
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
        } catch (Throwable) {
        }

        try {
            $auditLogService->log(
                AuditAction::PatientExportFailed,
                $request,
                (int) $request->requested_by,
                [],
                [
                    'patient_user_id' => $request->patient_user_id,
                    'export_type' => $request->export_type->value,
                    'exception_class' => $exception::class,
                ],
            );
        } catch (Throwable) {
        }

        try {
            $notificationService->notify(new ExportFailed(
                requestedByUserId: (int) $request->requested_by,
                fromUserId: $this->systemUserId() ?? (int) $request->requested_by,
                therapistName: 'Patient',
                reason: $reason,
                exportLabel: $request->export_type->label(),
            ));
        } catch (Throwable) {
        }

        try {
            Log::error('Patient export generation failed.', [
                'patient_export_request_id' => $this->patientExportRequestId,
                'exception_class' => $exception::class,
                'error' => $reason,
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
