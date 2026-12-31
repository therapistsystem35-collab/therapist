<?php

declare(strict_types=1);

namespace App\Domains\Exports\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Domains\Exports\Actions\GenerateTherapistExportAction;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * An admin's full export of one therapist account. On failure the admin re-triggers it with a
 * fresh TherapistExportRequest (see RequestTherapistExportAction).
 *
 * @extends AbstractExportGenerationJob<TherapistExportRequest>
 */
final class GenerateTherapistExportJob extends AbstractExportGenerationJob
{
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

    protected function findRequest(): ?Model
    {
        return TherapistExportRequest::query()->find($this->therapistExportRequestId);
    }

    /** @param  TherapistExportRequest  $request */
    protected function generate(Model $request): void
    {
        app(GenerateTherapistExportAction::class)->execute($request);
    }

    /** @param  TherapistExportRequest  $request */
    protected function ownerName(Model $request): string
    {
        $therapistUser = User::query()->find($request->therapist_id);

        return ($therapistUser?->fullName() ?? '') ?: 'Therapist';
    }

    protected function downloadRouteName(): string
    {
        return 'admin.therapist-exports.download';
    }

    protected function exportLabel(Model $request): ?string
    {
        return null;
    }

    protected function failedAuditAction(): AuditAction
    {
        return AuditAction::TherapistExportFailed;
    }

    /** @param  TherapistExportRequest  $request */
    protected function failedAuditMetadata(Model $request, Throwable $exception): array
    {
        return [
            'therapist_id' => $request->therapist_id,
            'exception_class' => $exception::class,
        ];
    }

    protected function logLabel(): string
    {
        return 'Therapist export';
    }

    protected function logContext(): array
    {
        return ['therapist_export_request_id' => $this->therapistExportRequestId];
    }
}
