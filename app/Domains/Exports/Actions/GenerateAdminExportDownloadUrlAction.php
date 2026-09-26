<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\Exports\Support\ExportDownloadUrlEngine;
use App\Domains\Exports\Support\ExportTenantStrategy;

final class GenerateAdminExportDownloadUrlAction
{
    public function __construct(
        private readonly ExportDownloadUrlEngine $exportDownloadUrlEngine,
    ) {}

    public function execute(AdminExportRequest $request, int $downloadedByUserId): string
    {
        return $this->exportDownloadUrlEngine->execute(
            $request,
            $downloadedByUserId,
            ExportTenantStrategy::admin(),
        );
    }
}
