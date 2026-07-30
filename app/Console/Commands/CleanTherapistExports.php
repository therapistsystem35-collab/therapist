<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Logging\LogRedactor;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class CleanTherapistExports extends Command
{
    protected $signature = 'theralink:clean-therapist-exports';

    protected $description = 'Delete R2 objects and expire therapist export requests past their expires_at';

    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $expired = 0;
        $failed = 0;

        TherapistExportRequest::query()
            ->where('status', TherapistExportStatus::Ready->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->orderBy('id')
            ->chunkById(100, function (Collection $requests) use (&$expired, &$failed): void {
                foreach ($requests as $request) {
                    // One request's R2 failure must not stop the rest of the batch.
                    try {
                        if ($request->r2_path !== null && PatientDocumentStorage::disk()->exists($request->r2_path)) {
                            PatientDocumentStorage::disk()->delete($request->r2_path);
                        }
                    } catch (Throwable $exception) {
                        $failed++;
                        $exceptionClass = $exception::class;
                        $this->line("Request {$request->id}: R2 delete failed, expiring row anyway ({$exceptionClass})");

                        try {
                            $this->auditLogService->log(
                                'therapist.export_expire_failed',
                                $request,
                                null,
                                [],
                                [
                                    'therapist_id' => $request->therapist_id,
                                    'exception_class' => $exception::class,
                                    'error' => LogRedactor::maskSensitiveSubstrings($exception->getMessage()),
                                ],
                            );
                        } catch (Throwable) {
                            // Audit failures must never block expiry cleanup from proceeding.
                        }
                    }

                    $request->forceFill([
                        'status' => TherapistExportStatus::Expired,
                        'r2_path' => null,
                    ])->save();

                    $this->auditLogService->log(
                        'therapist.export_expired',
                        $request,
                        null,
                        [],
                        ['therapist_id' => $request->therapist_id],
                    );

                    $expired++;
                }
            });

        $this->info("Expired {$expired} therapist export(s).");

        if ($failed > 0) {
            $this->line("{$failed} R2 object(s) could not be deleted (rows were expired anyway).");
        }

        return self::SUCCESS;
    }
}
