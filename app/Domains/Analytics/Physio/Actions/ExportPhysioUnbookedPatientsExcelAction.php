<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Actions;

use App\Core\Export\ExportBinary;
use App\Domains\Analytics\Physio\Exports\UnbookedPatientsExport;
use Carbon\Carbon;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

final class ExportPhysioUnbookedPatientsExcelAction
{
    public function execute(int $therapistId): ExportBinary
    {
        $contents = Excel::raw(
            new UnbookedPatientsExport($therapistId),
            ExcelFormat::XLSX,
        );

        return new ExportBinary(
            contents: $contents,
            fileName: 'mid-treatment-unbooked-'.Carbon::now()->format('Y-m-d').'.xlsx',
            mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
    }
}
