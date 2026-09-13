<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\DTO\ExportCleanupResult;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Core\Audit\Services\AuditLogService;
use Illuminate\Database\Eloquent\Collection;

final class ReconcileStuckTherapistExportsAction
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

        TherapistExportRequest::query()
            ->where(function ($query) use ($cutoff): void {
                $query->where(function ($q) use ($cutoff): void {
                    $q->where('status', TherapistExportStatus::Pending->value)
                        ->where('requested_at', '<', $cutoff);
                })->orWhere(function ($q) use ($cutoff): void {
                    $q->where('status', TherapistExportStatus::Generating->value)
                        ->where('export_started_at', '<', $cutoff);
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
                        'therapist.export_failed',
                        $request,
                        null,
                        [],
                        [
                            'therapist_id' => $request->therapist_id,
                            'source' => 'reconciliation',
                        ],
                    );

                    $messages[] = 'Request '.$request->id.': reconciled to Failed (stuck since '.($request->export_started_at ?? $request->requested_at).')';
                    $reconciled++;
                }
            });

        return new ExportCleanupResult(processed: $reconciled, failed: 0, messages: $messages);
    }
}
