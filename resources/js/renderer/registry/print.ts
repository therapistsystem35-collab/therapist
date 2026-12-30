import { AnalyticsReport, analyticsReportFixture, analyticsReportSchema } from '@print/AnalyticsReport';
import { CaseReport, caseReportFixture, caseReportSchema } from '@print/CaseReport';
import { ExerciseProgram, exerciseProgramFixture, exerciseProgramPdf, exerciseProgramSchema } from '@print/ExerciseProgram';
import { IcfChartReport, icfChartReportFixture, icfChartReportSchema } from '@print/IcfChartReport';
import { IncomeStatementReport, incomeStatementFixture, incomeStatementSchema } from '@print/IncomeStatementReport';
import { reportPdf } from '@print/parts';
import { PatientCaseReport, patientCaseReportFixture, patientCaseReportSchema } from '@print/PatientCaseReport';
import { TherapistExportCaseReport, therapistExportCaseReportFixture, therapistExportCaseReportSchema } from '@print/TherapistExportCaseReport';
import { PatientRecord, patientRecordFixture, patientRecordSchema } from '@print/PatientRecord';
import { PatientSessionReport, patientSessionReportFixture, patientSessionReportSchema } from '@print/PatientSessionReport';
import {
    AppointmentsScheduleReport,
    appointmentsScheduleFixture,
    appointmentsScheduleSchema,
} from '@print/AppointmentsScheduleReport';
import { PaymentReceipt, paymentReceiptFixture, paymentReceiptSchema } from '@print/PaymentReceipt';
import { defineEntry, type Registry } from './types';

/** PDF templates. The name is the export's (tests/Fixtures/pdf/{name}.json). */
export const registry: Registry = {
    'appointments-schedule': defineEntry({
        component: AppointmentsScheduleReport,
        schema: appointmentsScheduleSchema,
        fixture: appointmentsScheduleFixture,
        pdf: (props) => reportPdf({ footer: props.footer }),
    }),
    'income-statement-report': defineEntry({
        component: IncomeStatementReport,
        schema: incomeStatementSchema,
        fixture: incomeStatementFixture,
        pdf: (props) => reportPdf({ footer: props.footer }),
    }),
    'patient-session-report': defineEntry({
        component: PatientSessionReport,
        schema: patientSessionReportSchema,
        fixture: patientSessionReportFixture,
        pdf: () => reportPdf(),
    }),
    'patient-case-report': defineEntry({
        component: PatientCaseReport,
        schema: patientCaseReportSchema,
        fixture: patientCaseReportFixture,
        pdf: () => reportPdf(),
    }),
    'case-report': defineEntry({
        component: CaseReport,
        schema: caseReportSchema,
        fixture: caseReportFixture,
        pdf: () => reportPdf(),
    }),
    'icf-chart': defineEntry({
        component: IcfChartReport,
        schema: icfChartReportSchema,
        fixture: icfChartReportFixture,
        pdf: () => reportPdf(),
    }),
    'therapist-export-case-report': defineEntry({
        component: TherapistExportCaseReport,
        schema: therapistExportCaseReportSchema,
        fixture: therapistExportCaseReportFixture,
        pdf: () => reportPdf(),
    }),
    'analytics-report': defineEntry({
        component: AnalyticsReport,
        schema: analyticsReportSchema,
        fixture: analyticsReportFixture,
        pdf: (props) => reportPdf({ footer: props.footer }),
    }),
    'exercise-program': defineEntry({
        component: ExerciseProgram,
        schema: exerciseProgramSchema,
        fixture: exerciseProgramFixture,
        pdf: exerciseProgramPdf,
    }),
    'payment-receipt': defineEntry({
        component: PaymentReceipt,
        schema: paymentReceiptSchema,
        fixture: paymentReceiptFixture,
        pdf: () => reportPdf(),
    }),
    'patient-record': defineEntry({
        component: PatientRecord,
        schema: patientRecordSchema,
        fixture: patientRecordFixture,
        pdf: () => reportPdf(),
    }),
};
