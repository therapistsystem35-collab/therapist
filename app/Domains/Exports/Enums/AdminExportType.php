<?php

declare(strict_types=1);

namespace App\Domains\Exports\Enums;

enum AdminExportType: string
{
    case AnalyticsCsv = 'analytics_csv';
    case PatientsXlsx = 'patients_xlsx';
    case ContactSubmissionsCsv = 'contact_submissions_csv';

    public function label(): string
    {
        return match ($this) {
            self::AnalyticsCsv => 'Admin analytics CSV',
            self::PatientsXlsx => 'Admin patients Excel',
            self::ContactSubmissionsCsv => 'Contact submissions CSV',
        };
    }

    public function extension(): string
    {
        return match ($this) {
            self::AnalyticsCsv, self::ContactSubmissionsCsv => 'csv',
            self::PatientsXlsx => 'xlsx',
        };
    }

    public function mimeType(): string
    {
        return match ($this->extension()) {
            'csv' => 'text/csv; charset=UTF-8',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };
    }
}
