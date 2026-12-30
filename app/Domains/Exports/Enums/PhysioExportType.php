<?php

declare(strict_types=1);

namespace App\Domains\Exports\Enums;

enum PhysioExportType: string
{
    case AnalyticsPdf = 'analytics_pdf';
    case AnalyticsXlsx = 'analytics_xlsx';
    /**
     * The "mid-treatment, nothing booked" list. The stored value keeps its
     * original spelling so export rows queued before the panel was renamed
     * still resolve.
     *
     * Rename to `unbooked_patients_xlsx` after 2026-12-01. A ready export
     * expires 48h after generation (SharedExportLifecycle::markReady), so by
     * then no in-flight row can still carry the old value; the rename still
     * needs a data migration for historical physio_export_requests rows.
     */
    case UnbookedPatientsXlsx = 'inactive_patients_xlsx';
    case PatientRecordPdf = 'patient_record_pdf';
    case CaseReportPdf = 'case_report_pdf';
    case IncomeStatementPdf = 'income_statement_pdf';
    case AppointmentsDayPdf = 'appointments_day_pdf';
    case AppointmentsWeekPdf = 'appointments_week_pdf';
    case AppointmentsMonthPdf = 'appointments_month_pdf';
    case ExerciseProgramPdf = 'exercise_program_pdf';
    case IcfChartPdf = 'icf_chart_pdf';

    public function label(): string
    {
        return match ($this) {
            self::AnalyticsPdf => 'Analytics PDF',
            self::AnalyticsXlsx => 'Analytics Excel',
            self::UnbookedPatientsXlsx => 'Mid-treatment patients Excel',
            self::PatientRecordPdf => 'Patient record PDF',
            self::CaseReportPdf => 'Case report PDF',
            self::IncomeStatementPdf => 'Income statement PDF',
            self::AppointmentsDayPdf => 'Daily appointments PDF',
            self::AppointmentsWeekPdf => 'Weekly appointments PDF',
            self::AppointmentsMonthPdf => 'Monthly appointments PDF',
            self::ExerciseProgramPdf => 'Exercise program PDF',
            self::IcfChartPdf => 'ICF chart PDF',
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
            self::AppointmentsMonthPdf,
            self::ExerciseProgramPdf,
            self::IcfChartPdf => 'pdf',
            self::AnalyticsXlsx,
            self::UnbookedPatientsXlsx => 'xlsx',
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
