<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Actions;

use App\Domains\Analytics\Physio\Exports\InactivePatientsExport;
use App\Core\Export\ExportBinary;
use Carbon\Carbon;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

final class ExportPhysioInactivePatientsExcelAction
{
    public function execute(int $therapistId): ExportBinary
    {
        $contents = Excel::raw(
            new InactivePatientsExport($therapistId),
            ExcelFormat::XLSX,
        );

        return new ExportBinary(
            contents: $contents,
            fileName: 'inactive-patients-'.Carbon::now()->format('Y-m-d').'.xlsx',
            mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
    }
}
