<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\Enums\GeneratedExportStatus;
use App\Domains\Exports\Exceptions\ExportNotAvailableException;
use App\Domains\Exports\Interface\Services\IExportStorageService;
use App\Domains\Exports\Models\GeneratedExport;
use Illuminate\Auth\Access\AuthorizationException;

final class DownloadExportAction
{
    public function __construct(
        private readonly IExportStorageService $storageService,
    ) {}

    public function execute(GeneratedExport $export, int $userId): string
    {
        if ((int) $export->user_id !== $userId) {
            throw new AuthorizationException('You are not allowed to download this export.');
        }

        if ($export->status !== GeneratedExportStatus::Ready->value) {
            throw new ExportNotAvailableException('This export is not ready for download.');
        }

        if ($export->file_path === null || $export->file_name === null) {
            throw new ExportNotAvailableException('Export file metadata is missing.');
        }

        if ($export->expires_at !== null && $export->expires_at->isPast()) {
            throw new ExportNotAvailableException('This export has expired.');
        }

        if ($export->downloaded_at === null) {
            $export->forceFill(['downloaded_at' => now()])->save();
        }

        return $this->storageService->temporaryDownloadUrl(
            $export->file_path,
            $export->file_name,
        );
    }
}
