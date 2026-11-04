import { IncomeStatementReport, incomeStatementFixture, incomeStatementSchema } from '@print/IncomeStatementReport';
import { reportPdf } from '@print/parts';
import { PatientSessionReport, patientSessionReportFixture, patientSessionReportSchema } from '@print/PatientSessionReport';
import { defineEntry, type Registry } from './types';

/** Track F: PDF templates. The name is the export's (tests/Fixtures/pdf/{name}.json). */
export const registry: Registry = {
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
};
