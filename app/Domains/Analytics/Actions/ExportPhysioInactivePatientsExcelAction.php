<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Actions;

use App\Domains\Analytics\Exports\InactivePatientsExport;
use App\Domains\Exports\DTO\GeneratedExportBinary;
use Carbon\Carbon;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

final class ExportPhysioInactivePatientsExcelAction
{
    public function execute(int $therapistId): GeneratedExportBinary
    {
        $contents = Excel::raw(
            new InactivePatientsExport($therapistId),
            ExcelFormat::XLSX,
        );

        return new GeneratedExportBinary(
            contents: $contents,
            fileName: 'inactive-patients-'.Carbon::now()->format('Y-m-d').'.xlsx',
            mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
    }
}
