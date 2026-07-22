<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions;

use App\Core\Export\ExportBinary;
use App\Domains\Patients\Exports\MonthlyNeglectedCasesExport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

final class ExportMonthlyNeglectedCasesReportAction
{
    public function execute(Collection $rows, CarbonImmutable $reportMonth): ExportBinary
    {
        return new ExportBinary(
            contents: Excel::raw(new MonthlyNeglectedCasesExport($rows), ExcelFormat::XLSX),
            fileName: 'neglected-cases-'.$reportMonth->format('Y-m').'.xlsx',
            mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
    }
}
