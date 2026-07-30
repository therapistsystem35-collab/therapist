<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class ReconcileStuckTherapistExports extends Command
{
    protected $signature = 'theralink:reconcile-stuck-therapist-exports';

    protected $description = 'Fail therapist export requests stuck in pending/generating past the job timeout (e.g. a queue-worker timeout kill).';

    // Job timeout is 1800s (GenerateTherapistExportJob); this buffer covers normal
    // queue latency before treating a request as abandoned rather than just slow.
    private const int STUCK_AFTER_SECONDS = 2100;

    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $cutoff = now()->subSeconds(self::STUCK_AFTER_SECONDS);
        $reconciled = 0;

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
            ->chunkById(100, function (Collection $requests) use (&$reconciled): void {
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

                    $this->line("Request {$request->id}: reconciled to Failed (stuck since ".($request->export_started_at ?? $request->requested_at).')');
                    $reconciled++;
                }
            });

        $this->info("Reconciled {$reconciled} stuck therapist export(s).");

        return self::SUCCESS;
    }
}
