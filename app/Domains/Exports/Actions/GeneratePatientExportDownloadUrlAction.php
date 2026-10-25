<?php

declare(strict_types=1);

namespace App\Domains\Exports\Actions;

use App\Domains\Exports\Models\PatientExportRequest;
use App\Domains\Exports\Support\ExportDownloadUrlEngine;
use App\Domains\Exports\Support\ExportTenantStrategy;

final class GeneratePatientExportDownloadUrlAction
{
    public function __construct(
        private readonly ExportDownloadUrlEngine $exportDownloadUrlEngine,
    ) {}

    public function execute(PatientExportRequest $request, int $downloadedByUserId): string
    {
        return $this->exportDownloadUrlEngine->execute(
            $request,
            $downloadedByUserId,
            ExportTenantStrategy::patient(),
        );
    }
}
