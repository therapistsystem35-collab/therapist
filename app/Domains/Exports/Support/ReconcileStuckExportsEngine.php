<?php

declare(strict_types=1);

namespace App\Domains\Exports\Support;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Exports\DTO\ExportCleanupResult;
use App\Domains\Exports\Enums\TherapistExportStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

final class ReconcileStuckExportsEngine
{
    public const int STUCK_AFTER_SECONDS = 2100;

    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(ExportTenantStrategy $strategy): ExportCleanupResult
    {
        $cutoff = now()->subSeconds(self::STUCK_AFTER_SECONDS);
        $reconciled = 0;
        $messages = [];
        $stuckColumn = $strategy->generatingStuckColumn;

        $strategy->modelClass::query()
            ->where(function ($query) use ($cutoff, $stuckColumn): void {
                $query->where(function ($q) use ($cutoff): void {
                    $q->where('status', TherapistExportStatus::Pending->value)
                        ->where('requested_at', '<', $cutoff);
                })->orWhere(function ($q) use ($cutoff, $stuckColumn): void {
                    $q->where('status', TherapistExportStatus::Generating->value)
                        ->where($stuckColumn, '<', $cutoff);
                });
            })
            ->orderBy('id')
            ->chunkById(100, function (Collection $requests) use ($strategy, &$reconciled, &$messages): void {
                foreach ($requests as $request) {
                    /** @var Model $request */
                    $request->forceFill([
                        'status' => TherapistExportStatus::Failed,
                        'failure_reason' => 'Reconciled: export exceeded maximum runtime.',
                    ])->save();

                    $this->auditLogService->log(
                        $strategy->auditAction('failed'),
                        $request,
                        null,
                        [],
                        [
                            ...$strategy->auditContext($request),
                            'source' => 'reconciliation',
                        ],
                    );

                    $stuckSince = $request->getAttribute('export_started_at')
                        ?? $request->getAttribute('requested_at');

                    $messages[] = "Request {$request->getKey()}: reconciled to Failed (stuck since {$stuckSince})";
                    $reconciled++;
                }
            });

        return new ExportCleanupResult(processed: $reconciled, failed: 0, messages: $messages);
    }
}
