<?php

declare(strict_types=1);

namespace App\Domains\Exports\Generators;

use App\Domains\Analytics\Actions\ExportPhysioInactivePatientsExcelAction;
use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Interface\Generators\ExportGeneratorInterface;
use App\Domains\Exports\Models\GeneratedExport;

final class PhysioInactivePatientsXlsxGenerator implements ExportGeneratorInterface
{
    public function __construct(
        private readonly ExportPhysioInactivePatientsExcelAction $action,
    ) {}

    public function kind(): ExportKind
    {
        return ExportKind::PhysioInactivePatientsXlsx;
    }

    public function generate(GeneratedExport $export): GeneratedExportBinary
    {
        $payload = $export->payload ?? [];

        return $this->action->execute((int) ($payload['therapistId'] ?? 0));
    }
}
