<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Core\Audit\Services\AuditLogService;
use App\Domains\Exports\DTO\ExportCleanupResult;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\PhysioExportRequest;
use Illuminate\Database\Eloquent\Collection;

final class ReconcileStuckPhysioExportsAction
{
    private const int STUCK_AFTER_SECONDS = 2100;

    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(): ExportCleanupResult
    {
        $cutoff = now()->subSeconds(self::STUCK_AFTER_SECONDS);
        $reconciled = 0;
        $messages = [];

        PhysioExportRequest::query()
            ->where(function ($query) use ($cutoff): void {
                $query->where(function ($q) use ($cutoff): void {
                    $q->where('status', TherapistExportStatus::Pending->value)
                        ->where('requested_at', '<', $cutoff);
                })->orWhere(function ($q) use ($cutoff): void {
                    $q->where('status', TherapistExportStatus::Generating->value)
                        ->where('updated_at', '<', $cutoff);
                });
            })
            ->orderBy('id')
            ->chunkById(100, function (Collection $requests) use (&$reconciled, &$messages): void {
                foreach ($requests as $request) {
                    $request->forceFill([
                        'status' => TherapistExportStatus::Failed,
                        'failure_reason' => 'Reconciled: export exceeded maximum runtime.',
                    ])->save();

                    $this->auditLogService->log(
                        'physio.export_failed',
                        $request,
                        null,
                        [],
                        [
                            'therapist_id' => $request->therapist_id,
                            'export_type' => $request->export_type->value,
                            'source' => 'reconciliation',
                        ],
                    );

                    $messages[] = "Request {$request->id}: reconciled to Failed (stuck since {$request->requested_at})";
                    $reconciled++;
                }
            });

        return new ExportCleanupResult(processed: $reconciled, failed: 0, messages: $messages);
    }
}
