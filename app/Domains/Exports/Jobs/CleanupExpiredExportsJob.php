<?php

declare(strict_types=1);

namespace App\Domains\Exports\Jobs;

use App\Domains\Exports\Interface\Services\IExportStorageService;
use App\Domains\Exports\Models\GeneratedExport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class CleanupExpiredExportsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function handle(IExportStorageService $storageService): void
    {
        GeneratedExport::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->orderBy('id')
            ->chunkById(100, function ($exports) use ($storageService): void {
                foreach ($exports as $export) {
                    if (is_string($export->file_path) && $export->file_path !== '') {
                        $storageService->delete($export->file_path);
                    }

                    $export->delete();
                }
            });
    }
}
