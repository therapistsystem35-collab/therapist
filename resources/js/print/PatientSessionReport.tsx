import { z } from 'zod';
import { formatDay } from '@/lib/dates/format';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import { DocumentHeader, FooterConfidential, Logo, PrintLayout, PrintSection } from './PrintLayout';
import { PrintTable } from './components/PrintTable';
import { CaseHeading, digits, formatPain, formatSeconds, PrintEmpty, PrintLines, PrintNote, PrintStatCards } from './parts';

/**
 * The patient portal's single-session report (App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction).
 * Dates come as Y-m-d and are written here in the report's locale; numbers come raw and are written here. Never a session's private notes beyond
 * the therapist note the patient may see.
 */
const nullableText = z.string().nullable();

export const patientSessionReportSchema = z.object({
  logo: z.string(),
  therapist: z.object({ name: z.string(), clinicAddress: nullableText, license: nullableText, email: nullableText }),
  sessionNumber: z.number().int(),
  totalSessions: z.number().int(),
  caseTitle: nullableText,
  patientName: z.string(),
  dateOfBirth: nullableText,
  date: nullableText,
  durationMinutes: z.number().int().nullable(),
  painBefore: z.number().int().nullable(),
  painAfter: z.number().int().nullable(),
  exercises: z.array(
    z.object({
      name: nullableText,
      sets: z.number().int().nullable(),
      reps: z.number().int().nullable(),
      durationSeconds: z.number().int().nullable(),
      equipment: nullableText,
      notes: nullableText,
    }),
  ),
  note: nullableText,
});

export type PatientSessionReportProps = z.infer<typeof patientSessionReportSchema>;

export const patientSessionReportFixture: PatientSessionReportProps = {
  logo: '',
  therapist: { name: 'Maya Haddad', clinicAddress: 'Hamra Street, Beirut', license: 'PT-9988', email: 'maya@example.test' },
  sessionNumber: 2,
  totalSessions: 3,
  caseTitle: 'Left knee rehabilitation',
  patientName: 'Rana علي Saleh',
  dateOfBirth: '1990-03-04',
  date: '2026-07-20',
  durationMinutes: 45,
  painBefore: 6,
  painAfter: 3,
  exercises: [{ name: 'Wall squat hold', sets: 3, reps: 12, durationSeconds: 90, equipment: 'Resistance band', notes: 'Slow tempo' }],
  note: 'Tolerated the loading well',
};

export function PatientSessionReport(props: PatientSessionReportProps) {
  const { t } = useT();
  const { locale } = useLocale();
  const dash = t('print.common.dash');
  const patientName = locale === 'ar' ? <bdi dir="auto">{props.patientName}</bdi> : props.patientName;
  const day = (value: string | null): string | null => (value === null ? null : (formatDay(value, locale) ?? value));
  const date = day(props.date) ?? dash;
  const dateOfBirth = day(props.dateOfBirth);
  const or = (value: string | null): string => (value === null || value === '' ? dash : value);
  const num = (value: number | null): string => (value === null ? dash : digits(locale, value));

  return (
    <PrintLayout
      title={t('print.session_report.document_title', { date })}
      header={
        <DocumentHeader
          logo={props.logo !== '' ? <Logo src={props.logo} /> : undefined}
          clinic={{ name: or(props.therapist.name), lines: props.therapist.clinicAddress !== null ? [props.therapist.clinicAddress] : [] }}
          title={t('print.session_report.label')}
          meta={[t('print.session_report.position', { number: props.sessionNumber, total: props.totalSessions })]}
        />
      }
      footer={
        <FooterConfidential
          start={t('print.session_report.footer')}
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
        meta={[props.patientName !== '' ? patientName : dash, dateOfBirth !== null ? t('print.common.dob', { date: dateOfBirth }) : null]}
      />

      <PrintSection title={t('print.session_report.overview')}>
        <PrintStatCards
          cards={[
            { key: 'date', label: t('print.session_report.date'), value: date },
            { key: 'duration', label: t('print.session_report.duration'), value: props.durationMinutes !== null ? t('print.common.minutes', { count: props.durationMinutes }) : dash },
            { key: 'before', label: t('print.session_report.pain_before'), value: formatPain(t, props.painBefore) },
            { key: 'after', label: t('print.session_report.pain_after'), value: formatPain(t, props.painAfter) },
            { key: 'status', label: t('print.session_report.status'), value: t('print.session_report.completed') },
          ]}
        />
      </PrintSection>

      <PrintSection title={t('print.session_report.exercises')}>
        {props.exercises.length > 0 ? (
          <PrintTable
            columns={[
              { key: 'name', header: t('print.session_report.exercise'), auto: true },
              { key: 'sets', header: t('print.session_report.sets') },
              { key: 'reps', header: t('print.session_report.reps') },
              { key: 'duration', header: t('print.session_report.duration') },
              { key: 'equipment', header: t('print.session_report.equipment'), auto: true },
              { key: 'notes', header: t('print.session_report.notes'), auto: true },
            ]}
            rows={props.exercises.map((row) => ({
              name: or(row.name),
              sets: num(row.sets),
              reps: num(row.reps),
              duration: formatSeconds(t, row.durationSeconds),
              equipment: or(row.equipment),
              notes: or(row.notes),
            }))}
          />
        ) : (
          <PrintEmpty>{t('print.session_report.no_exercises')}</PrintEmpty>
        )}
      </PrintSection>

      {props.note !== null ? (
        <PrintSection title={t('print.session_report.therapist_note')}>
          <PrintNote>{props.note}</PrintNote>
        </PrintSection>
      ) : null}
    </PrintLayout>
  );
}
