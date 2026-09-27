<?php

declare(strict_types=1);

namespace App\Domains\Analytics\Physio\Actions;

use App\Core\Export\ExportBinary;
use App\Domains\Analytics\Physio\DTO\AnalyticsFilterData;
use App\Domains\Analytics\Physio\Exports\AnalyticsExport;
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
                appointmentsByStatus: $data['appointmentsByStatus'],
                casesOpenedVsClosed: $data['casesOpenedVsClosed'],
                caseCompletionRate: $data['caseCompletionRate'],
                busiestDays: $data['busiestDays'],
                peakHours: $data['peakHours'],
                unbookedPatients: $data['unbookedPatients'],
                exerciseUsage: $data['exerciseUsage'],
                bodyAreas: $data['bodyAreas'],
                remindersSentStat: $data['remindersSentStat'],
                remindersSent: $data['remindersSent'],
                noShowBySlot: $data['noShowBySlot'],
                bookingLeadTime: $data['bookingLeadTime'],
                clinicalPainChange: $data['clinicalPainChange'],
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
