<?php

declare(strict_types=1);

namespace App\Domains\Exports\Interface\Generators;

use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Models\GeneratedExport;

interface ExportGeneratorInterface
{
    public function kind(): ExportKind;

    public function generate(GeneratedExport $export): GeneratedExportBinary;
}
