<?php

declare(strict_types=1);

namespace App\Domains\Exports\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Domains\Exports\Actions\GeneratePhysioExportAction;
use App\Domains\Exports\Models\PhysioExportRequest;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * @extends AbstractExportGenerationJob<PhysioExportRequest>
 */
final class GeneratePhysioExportJob extends AbstractExportGenerationJob
{
    /**
     * Multi-minute job for large accounts. Must stay comfortably below the 'exports' connection's
     * retry_after (config/queue.php) or the queue driver re-dispatches it while still running.
     */
    public int $timeout = 1800;

    public function __construct(
        public readonly int $physioExportRequestId,
    ) {
        // Queueable declares untyped $connection/$queue without a default; redeclaring them is a
        // fatal trait composition conflict, so they are assigned here.
        $this->connection = 'exports';
        $this->queue = 'exports';
    }

    protected function findRequest(): ?Model
    {
        return PhysioExportRequest::query()->find($this->physioExportRequestId);
    }

    /** @param  PhysioExportRequest  $request */
    protected function generate(Model $request): void
    {
        app(GeneratePhysioExportAction::class)->execute($request);

        $request->refresh();
    }

    /** @param  PhysioExportRequest  $request */
    protected function ownerName(Model $request): string
    {
        return ($request->therapist?->fullName() ?? '') ?: 'Therapist';
    }

    protected function downloadRouteName(): string
    {
        return 'physio.exports.download';
    }

    /** @param  PhysioExportRequest  $request */
    protected function exportLabel(Model $request): string
    {
        return $request->export_type->label();
    }

    protected function failedAuditAction(): AuditAction
    {
        return AuditAction::PhysioExportFailed;
    }

    /** @param  PhysioExportRequest  $request */
    protected function failedAuditMetadata(Model $request, Throwable $exception): array
    {
        return [
            'therapist_id' => $request->therapist_id,
            'export_type' => $request->export_type->value,
            'exception_class' => $exception::class,
        ];
    }

    protected function logLabel(): string
    {
        return 'Physio export';
    }

    protected function logContext(): array
    {
        return ['GeneratePhysioExportJob0' => $this->physioExportRequestId];
    }
}
