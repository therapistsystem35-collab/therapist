<?php

declare(strict_types=1);

namespace App\Domains\Exports\Jobs;

use App\Domains\Exports\Enums\GeneratedExportStatus;
use App\Domains\Exports\Events\ExportFailed;
use App\Domains\Exports\Events\ExportReady;
use App\Domains\Exports\Models\GeneratedExport;
use App\Domains\Exports\Registry\ExportGeneratorRegistry;
use App\Domains\Exports\Interface\Services\IExportStorageService;
use App\Domains\Notifications\Interface\Services\INotificationService;
use App\Core\Logging\LogRedactor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProcessExportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    private const int RETENTION_HOURS = 48;

    public function __construct(
        public readonly int $exportId,
    ) {}

    public function handle(
        ExportGeneratorRegistry $registry,
        IExportStorageService $storageService,
        INotificationService $notificationService,
    ): void {
        $export = GeneratedExport::query()->find($this->exportId);

        if ($export === null) {
            return;
        }

        if ($export->status !== GeneratedExportStatus::Pending->value) {
            return;
        }

        try {
            $generator = $registry->resolve($export->exportKind());
            $binary = $generator->generate($export);

            $extension = pathinfo($binary->fileName, PATHINFO_EXTENSION) ?: 'bin';
            $path = $storageService->put(
                (int) $export->user_id,
                (string) $export->uuid,
                $extension,
                $binary->contents,
            );

            $export->forceFill([
                'status' => GeneratedExportStatus::Ready->value,
                'file_path' => $path,
                'file_name' => $binary->fileName,
                'mime_type' => $binary->mimeType,
                'file_size' => strlen($binary->contents),
                'expires_at' => now()->addHours(self::RETENTION_HOURS),
                'error_message' => null,
            ])->save();

            $notificationService->notify(new ExportReady($export->fresh()));
        } catch (Throwable $exception) {
            $this->markFailed($export, $exception, $notificationService);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $export = GeneratedExport::query()->find($this->exportId);

        if ($export === null || $export->status !== GeneratedExportStatus::Pending->value) {
            return;
        }

        $this->markFailed(
            $export,
            $exception ?? new \RuntimeException('Export job failed without an exception.'),
            app(INotificationService::class),
        );
    }

    private function markFailed(
        GeneratedExport $export,
        Throwable $exception,
        INotificationService $notificationService,
    ): void {
        $export->forceFill([
            'status' => GeneratedExportStatus::Failed->value,
            'error_message' => $exception->getMessage(),
            'expires_at' => now()->addHours(self::RETENTION_HOURS),
        ])->save();

        $this->logFailure($export, $exception);

        $notificationService->notify(new ExportFailed($export->fresh()));
    }

    private function logFailure(GeneratedExport $export, Throwable $exception): void
    {
        Log::error('Export generation failed', [
            'export_id' => $export->id,
            'export_uuid' => $export->uuid,
            'kind' => $export->kind,
            'user_id' => $export->user_id,
            'exception' => $exception->getMessage(),
        ]);

        if ($this->logBullReceivesDefaultChannel()) {
            return;
        }

        try {
            Log::channel('logbull')->error('export.generation_failed', array_merge(
                LogRedactor::exceptionContext($exception, null, (int) $export->user_id),
                [
                    'export_id' => $export->id,
                    'export_uuid' => $export->uuid,
                    'kind' => $export->kind,
                ],
            ));
        } catch (Throwable) {
            // Logging must never mask the original failure.
        }
    }

    private function logBullReceivesDefaultChannel(): bool
    {
        if (config('logging.default') !== 'stack') {
            return false;
        }

        $channels = config('logging.channels.stack.channels', []);

        return in_array('logbull', $channels, true);
    }
}
