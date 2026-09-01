<?php

declare(strict_types=1);

namespace App\Domains\Exports\Enums;

enum PhysioExportType: string
{
    case AnalyticsPdf = 'analytics_pdf';
    case AnalyticsXlsx = 'analytics_xlsx';
    case InactivePatientsXlsx = 'inactive_patients_xlsx';
    case PatientRecordPdf = 'patient_record_pdf';
    case CaseReportPdf = 'case_report_pdf';
    case IncomeStatementPdf = 'income_statement_pdf';
    case AppointmentsDayPdf = 'appointments_day_pdf';
    case AppointmentsWeekPdf = 'appointments_week_pdf';
    case AppointmentsMonthPdf = 'appointments_month_pdf';

    public function label(): string
    {
        return match ($this) {
            self::AnalyticsPdf => 'Analytics PDF',
            self::AnalyticsXlsx => 'Analytics Excel',
            self::InactivePatientsXlsx => 'Inactive patients Excel',
            self::PatientRecordPdf => 'Patient record PDF',
            self::CaseReportPdf => 'Case report PDF',
            self::IncomeStatementPdf => 'Income statement PDF',
            self::AppointmentsDayPdf => 'Daily appointments PDF',
            self::AppointmentsWeekPdf => 'Weekly appointments PDF',
            self::AppointmentsMonthPdf => 'Monthly appointments PDF',
        };
    }

    public function extension(): string
    {
        return match ($this) {
            self::AnalyticsPdf,
            self::PatientRecordPdf,
            self::CaseReportPdf,
            self::IncomeStatementPdf,
            self::AppointmentsDayPdf,
            self::AppointmentsWeekPdf,
            self::AppointmentsMonthPdf => 'pdf',
            self::AnalyticsXlsx,
            self::InactivePatientsXlsx => 'xlsx',
        };
    }

    public function mimeType(): string
    {
        return match ($this->extension()) {
            'pdf' => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        };
    }
}
