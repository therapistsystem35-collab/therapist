<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Exports\Support\ExportDownloadUrlEngine;
use App\Domains\Exports\Support\ExportTenantStrategy;

final class GeneratePhysioExportDownloadUrlAction
{
    public function __construct(
        private readonly ExportDownloadUrlEngine $exportDownloadUrlEngine,
    ) {}

    public function execute(PhysioExportRequest $request, int $downloadedByUserId): string
    {
        return $this->exportDownloadUrlEngine->execute(
            $request,
            $downloadedByUserId,
            ExportTenantStrategy::physio(),
        );
    }
}
