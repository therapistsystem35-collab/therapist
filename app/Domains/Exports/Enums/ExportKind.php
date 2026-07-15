<?php

declare(strict_types=1);

namespace App\Domains\Exports\Enums;

enum ExportKind: string
{
    case AdminAnalyticsCsv = 'admin_analytics_csv';
    case AdminPatientsXlsx = 'admin_patients_xlsx';
    case PhysioAnalyticsPdf = 'physio_analytics_pdf';
    case PhysioAnalyticsXlsx = 'physio_analytics_xlsx';
    case PhysioInactivePatientsXlsx = 'physio_inactive_patients_xlsx';
    case PhysioPatientRecordPdf = 'physio_patient_record_pdf';
    case PhysioCaseReportPdf = 'physio_case_report_pdf';
    case PhysioIncomeStatementPdf = 'physio_income_statement_pdf';
    case PhysioAppointmentsDayPdf = 'physio_appointments_day_pdf';
    case PhysioAppointmentsWeekPdf = 'physio_appointments_week_pdf';
    case PatientCaseReportPdf = 'patient_case_report_pdf';
    case PatientSessionReportPdf = 'patient_session_report_pdf';
}
