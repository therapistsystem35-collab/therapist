<?php

declare(strict_types=1);

namespace App\Domains\Exports\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Domains\Exports\Actions\GenerateAdminExportAction;
use App\Domains\Exports\Models\AdminExportRequest;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * @extends AbstractExportGenerationJob<AdminExportRequest>
 */
final class GenerateAdminExportJob extends AbstractExportGenerationJob
{
    /**
     * Multi-minute job for large accounts. Must stay comfortably below the 'exports' connection's
     * retry_after (config/queue.php) or the queue driver re-dispatches it while still running.
     */
    public int $timeout = 1800;

    public function __construct(
        public readonly int $adminExportRequestId,
    ) {
        // Queueable declares untyped $connection/$queue without a default; redeclaring them is a
        // fatal trait composition conflict, so they are assigned here.
        $this->connection = 'exports';
        $this->queue = 'exports';
    }

    protected function findRequest(): ?Model
    {
        return AdminExportRequest::query()->find($this->adminExportRequestId);
    }

    /** @param  AdminExportRequest  $request */
    protected function generate(Model $request): void
    {
        app(GenerateAdminExportAction::class)->execute($request);

        $request->refresh();
    }

    /** @param  AdminExportRequest  $request */
    protected function ownerName(Model $request): string
    {
        return 'Admin';
    }

    protected function downloadRouteName(): string
    {
        return 'admin.exports.download';
    }

    /** @param  AdminExportRequest  $request */
    protected function exportLabel(Model $request): string
    {
        return $request->export_type->label();
    }

    protected function failedAuditAction(): AuditAction
    {
        return AuditAction::AdminExportFailed;
    }

    /** @param  AdminExportRequest  $request */
    protected function failedAuditMetadata(Model $request, Throwable $exception): array
    {
        return [
            'admin_id' => $request->admin_id,
            'export_type' => $request->export_type->value,
            'exception_class' => $exception::class,
        ];
    }

    protected function logLabel(): string
    {
        return 'Admin export';
    }

    protected function logContext(): array
    {
        return ['GenerateAdminExportJob0' => $this->adminExportRequestId];
    }
}
