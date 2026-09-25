<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

class ReconcileStuckPhysioExports extends Command
{
    protected $signature = 'theralink:reconcile-stuck-physio-exports';

    protected $description = 'Fail physio export requests stuck in pending/generating past the job timeout.';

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
            ->chunkById(100, function (Collection $requests) use (&$reconciled): void {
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

                    $this->line("Request {$request->id}: reconciled to Failed (stuck since {$request->requested_at})");
                    $reconciled++;
                }
            });

        $this->info("Reconciled {$reconciled} stuck physio export(s).");

        return self::SUCCESS;
    }
}
