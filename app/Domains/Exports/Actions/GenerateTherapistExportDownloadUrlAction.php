<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Exports\Support\ExportDownloadUrlEngine;
use App\Domains\Exports\Support\ExportTenantStrategy;

final class GenerateTherapistExportDownloadUrlAction
{
    public function __construct(
        private readonly ExportDownloadUrlEngine $exportDownloadUrlEngine,
    ) {}

    public function execute(TherapistExportRequest $request, int $downloadedByAdminId): string
    {
        return $this->exportDownloadUrlEngine->execute(
            $request,
            $downloadedByAdminId,
            ExportTenantStrategy::therapist(),
        );
    }
}
