<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Actions;

use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Exports\AnalyticsExport;
use App\Core\Export\ExportBinary;
use Carbon\Carbon;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

final class ExportPhysioAnalyticsExcelAction
{
    public function __construct(
        private readonly ExportPhysioAnalyticsPdfAction $pdfAction,
    ) {}

    public function execute(
        AnalyticsFilterData $filter,
        string $period,
        string $dateFrom,
        string $dateTo,
    ): ExportBinary {
        $data = $this->pdfAction->buildExportData($filter);

        $contents = Excel::raw(
            new AnalyticsExport(
                statCards: $data['statCards'],
                bookedVsCompleted: $data['bookedVsCompleted'],
                appointmentStatus: $data['appointmentStatus'],
                casesOpenedVsClosed: $data['casesOpenedVsClosed'],
                bodyAreas: $data['bodyAreas'],
                caseSeverity: $data['caseSeverity'],
                busiestDays: $data['busiestDays'],
                peakHours: $data['peakHours'],
                inactivePatients: $data['inactivePatients'],
            ),
            ExcelFormat::XLSX,
        );

        return new ExportBinary(
            contents: $contents,
            fileName: $this->pdfAction->filename($period, $dateFrom, $dateTo, 'xlsx'),
            mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
    }
}
