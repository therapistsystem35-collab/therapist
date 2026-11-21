import { z } from 'zod';
import { formatDay } from '@/lib/dates/format';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import { DocumentHeader, FooterConfidential, Logo, PrintLayout, PrintSection } from './PrintLayout';
import { PrintTable } from './components/PrintTable';
import { CaseHeading, digits, PrintEmpty, PrintFactGrid, PrintLines, PrintNote } from './parts';

/**
 * The patient portal's case report, also mailed when a case closes
 * (App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction). Dates come as Y-m-d and the status as its code,
 * both written here in the report's locale; empty text comes as null.
 */
const text = z.string().nullable();

export const patientCaseReportSchema = z.object({
  logo: z.string(),
  therapist: z.object({ name: z.string(), clinicAddress: text, license: text, email: text }),
  generatedAt: text,
  caseTitle: text,
  patientName: z.string(),
  dateOfBirth: text,
  casePeriod: z.object({ start: text, end: text }).nullable(),
  facts: z.object({ diagnosis: text, severity: text, status: z.string(), referredBy: text }),
  referral: z.object({
    date: text,
    complaint: text,
    medicalHistory: text,
    healthStatus: text,
    medication: text,
    activities: z.object({ personal: text, work: text, devices: text }),
  }),
  notes: text,
  sessions: z.array(z.object({ date: text, durationMinutes: z.number().int().nullable(), exercises: z.string() })),
});

export type PatientCaseReportProps = z.infer<typeof patientCaseReportSchema>;

export const patientCaseReportFixture: PatientCaseReportProps = {
  logo: '',
  therapist: { name: 'Maya Haddad', clinicAddress: 'Hamra Street, Beirut', license: 'PT-9988', email: 'maya@example.test' },
  generatedAt: '2026-10-15',
  caseTitle: 'Left knee rehabilitation',
  patientName: 'Rana علي Saleh',
  dateOfBirth: '1990-03-04',
  casePeriod: { start: '2026-07-01', end: '2026-10-01' },
  facts: { diagnosis: 'التواء في الركبة اليسرى', severity: 'moderate', status: 'closed', referredBy: 'Dr. Khoury' },
  referral: {
    date: '2026-06-28',
    complaint: 'Knee pain on stairs',
    medicalHistory: null,
    healthStatus: 'Good',
    medication: null,
    activities: { personal: 'Running', work: null, devices: null },
  },
  notes: 'Quadriceps weakness after the sprain',
  sessions: [{ date: '2026-07-20', durationMinutes: 45, exercises: 'Wall squat hold' }],
};

export function PatientCaseReport(props: PatientCaseReportProps) {
  const { t, has } = useT();
  const { locale } = useLocale();
  const dash = t('print.common.dash');
  const patientName = locale === 'ar' ? <bdi dir="auto">{props.patientName}</bdi> : props.patientName;
  const or = (value: string | null): string => (value === null || value === '' ? dash : value);
  const day = (value: string | null): string | null => (value === null ? null : (formatDay(value, locale) ?? value));
  const coded = (prefix: string, value: string | null): string | null => (value !== null && has(`${prefix}${value}`) ? t(`${prefix}${value}`) : value);
  const status = coded('print.patient_case_report.status_', props.facts.status) ?? (props.facts.status.charAt(0).toUpperCase() + props.facts.status.slice(1)).replace(/_/g, ' ');
  const referral = props.referral;
  const referralDate = day(referral.date);
  const generatedAt = day(props.generatedAt);
  const dateOfBirth = day(props.dateOfBirth);
  const activities = [
    referral.activities.personal !== null ? t('print.patient_case_report.activities_personal', { text: referral.activities.personal }) : null,
    referral.activities.work !== null ? t('print.patient_case_report.activities_work', { text: referral.activities.work }) : null,
    referral.activities.devices !== null ? t('print.patient_case_report.activities_devices', { text: referral.activities.devices }) : null,
  ].filter((line): line is string => line !== null);
  const boxes = [
    { key: 'complaint', title: t('print.patient_case_report.chief_complaint'), text: referral.complaint },
    { key: 'history', title: t('print.patient_case_report.medical_history'), text: referral.medicalHistory },
    { key: 'health', title: t('print.patient_case_report.health_status'), text: referral.healthStatus },
    { key: 'medication', title: t('print.patient_case_report.medication'), text: referral.medication },
  ].filter((box) => box.text !== null);
  const hasBackground = referralDate !== null || boxes.length > 0 || activities.length > 0;

  return (
    <PrintLayout
      title={t('print.patient_case_report.document_title', { title: props.caseTitle ?? '' })}
      header={
        <DocumentHeader
          logo={props.logo !== '' ? <Logo src={props.logo} /> : undefined}
          clinic={{ name: or(props.therapist.name), lines: props.therapist.clinicAddress !== null ? [props.therapist.clinicAddress] : [] }}
          title={t('print.patient_case_report.label')}
          meta={[t('print.patient_case_report.available', { date: or(generatedAt) })]}
        />
      }
      footer={
        <FooterConfidential
          start={t('print.patient_case_report.footer')}
          end={
            <PrintLines
              lines={[
                or(props.therapist.name),
                ...(props.therapist.license !== null ? [t('print.common.license', { number: props.therapist.license })] : []),
                ...(props.therapist.email !== null ? [props.therapist.email] : []),
              ]}
            />
          }
        />
      }
    >
      <CaseHeading
        title={props.caseTitle ?? t('print.common.untitled_case')}
        meta={[
          props.patientName !== '' ? patientName : dash,
          dateOfBirth !== null ? t('print.common.dob', { date: dateOfBirth }) : null,
          props.casePeriod !== null ? t('print.patient_case_report.case_period', { start: or(day(props.casePeriod.start)), end: or(day(props.casePeriod.end)) }) : null,
        ]}
      />

      <PrintSection title={t('print.patient_case_report.key_facts')}>
        <PrintFactGrid
          facts={[
            { key: 'diagnosis', label: t('print.patient_case_report.diagnosis'), value: or(props.facts.diagnosis) },
            { key: 'severity', label: t('print.patient_case_report.severity'), value: or(coded('print.patient_case_report.severity_', props.facts.severity)) },
            { key: 'status', label: t('print.patient_case_report.status'), value: status },
            { key: 'referred', label: t('print.patient_case_report.referred_by'), value: or(props.facts.referredBy) },
          ]}
        />
      </PrintSection>

      <PrintSection title={t('print.patient_case_report.referral')}>
        {referralDate !== null ? (
          <PrintNote>
            <strong className="font-bold">{t('print.patient_case_report.referral_date')}</strong> {referralDate}
          </PrintNote>
        ) : null}
        {boxes.map((box) => (
          <PrintNote key={box.key} title={box.title}>
            {box.text}
          </PrintNote>
        ))}
        {activities.length > 0 ? <PrintNote title={t('print.patient_case_report.activities')}>{activities.join('\n')}</PrintNote> : null}
        {!hasBackground ? <PrintEmpty>{t('print.patient_case_report.no_background')}</PrintEmpty> : null}
      </PrintSection>

      <PrintSection title={t('print.patient_case_report.clinical_summary')}>
        {props.notes !== null ? <PrintNote>{props.notes}</PrintNote> : <PrintEmpty>{t('print.patient_case_report.no_notes')}</PrintEmpty>}
      </PrintSection>

      <PrintSection title={t('print.patient_case_report.session_history')}>
        {props.sessions.length > 0 ? (
          <PrintTable
            columns={[
              { key: 'number', header: t('print.patient_case_report.number') },
              { key: 'date', header: t('print.patient_case_report.date') },
              { key: 'duration', header: t('print.patient_case_report.duration') },
              { key: 'exercises', header: t('print.patient_case_report.exercises'), auto: true },
            ]}
            rows={props.sessions.map((session, index) => ({
              number: digits(locale, index + 1),
              date: or(day(session.date)),
              duration: session.durationMinutes !== null ? t('print.common.minutes', { count: session.durationMinutes }) : dash,
              exercises: or(session.exercises),
            }))}
          />
        ) : (
          <PrintEmpty>{t('print.patient_case_report.no_sessions')}</PrintEmpty>
        )}
      </PrintSection>
    </PrintLayout>
  );
}
