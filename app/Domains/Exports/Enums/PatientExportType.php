<?php

declare(strict_types=1);

namespace App\Domains\Exports\Enums;

enum PatientExportType: string
{
    case CaseReportPdf = 'case_report_pdf';
    case SessionReportPdf = 'session_report_pdf';

    public function label(): string
    {
        return match ($this) {
            self::CaseReportPdf => 'Case report PDF',
            self::SessionReportPdf => 'Session report PDF',
        };
    }

    public function extension(): string
    {
        return 'pdf';
    }

    public function mimeType(): string
    {
        return 'application/pdf';
    }
}
