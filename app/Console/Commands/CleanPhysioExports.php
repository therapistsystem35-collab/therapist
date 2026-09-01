<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Logging\LogRedactor;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Patients\Support\PatientDocumentStorage;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

class CleanPhysioExports extends Command
{
    protected $signature = 'theralink:clean-physio-exports';

    protected $description = 'Delete R2 objects and expire physio export requests past their expires_at';

    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $expired = 0;
        $failed = 0;

        PhysioExportRequest::query()
            ->where('status', TherapistExportStatus::Ready->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->orderBy('id')
            ->chunkById(100, function (Collection $requests) use (&$expired, &$failed): void {
                foreach ($requests as $request) {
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
                                'physio.export_expire_failed',
                                $request,
                                null,
                                [],
                                [
                                    'therapist_id' => $request->therapist_id,
                                    'export_type' => $request->export_type->value,
                                    'exception_class' => $exception::class,
                                    'error' => LogRedactor::maskSensitiveSubstrings($exception->getMessage()),
                                ],
                            );
                        } catch (Throwable) {
                        }
                    }

                    $request->forceFill([
                        'status' => TherapistExportStatus::Expired,
                        'r2_path' => null,
                    ])->save();

                    $this->auditLogService->log(
                        'physio.export_expired',
                        $request,
                        null,
                        [],
                        [
                            'therapist_id' => $request->therapist_id,
                            'export_type' => $request->export_type->value,
                        ],
                    );

                    $expired++;
                }
            });

        $this->info("Expired {$expired} physio export(s).");

        if ($failed > 0) {
            $this->line("{$failed} R2 object(s) could not be deleted (rows were expired anyway).");
        }

        return self::SUCCESS;
    }
}
