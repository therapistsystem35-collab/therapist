import { Fragment, type ReactNode } from 'react';
import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { DocumentHeader, FooterConfidential, Logo, PrintLayout, PrintSection } from './PrintLayout';
import { PrintBadge } from './components/PrintBadge';
import { PrintTable } from './components/PrintTable';
import { PrintEmpty } from './parts';

/**
 * One case of the therapist bulk export (App\Domains\Exports\Actions\RenderTherapistExportCaseReportAction):
 * the case, every session with its exercises, the pain map points, the physical assessment, lifestyle and
 * psychological records. Rendered in a queued job, so who generated it comes in the props. Values come
 * formatted; empty ones as null.
 */
const text = z.string().nullable();

export const therapistExportCaseReportSchema = z.object({
  logo: z.string(),
  generatedAt: z.string(),
  generatedBy: z.string(),
  footerGeneratedAt: z.string(),
  patient: z.object({ name: z.string(), fileNo: text, age: z.number().int().nullable(), gender: z.enum(['male', 'female']).nullable(), phone: text }),
  case: z.object({
    title: text,
    status: z.string(),
    statusTone: z.enum(['success', 'warning', 'neutral']),
    bodyArea: text,
    severity: text,
    start: text,
    closed: text,
    type: text,
    cause: text,
    diagnosis: text,
    referral: z.object({ by: text, date: text, complaint: text, medicalHistory: text, healthStatus: text, medication: text }),
    activities: z.object({ personal: text, work: text, devices: text }),
    notes: text,
    discharge: text,
  }),
  sessions: z.array(
    z.object({
      date: text,
      durationMinutes: z.number().int().nullable(),
      progression: text,
      notes: text,
      exercises: z.array(z.object({ name: text, sets: text, reps: text, notes: text })),
    }),
  ),
  painPoints: z.array(z.object({ x: z.string(), y: z.string(), severity: z.string() })),
  physical: z.object({ painLevel: text, inspection: text, palpation: text, medications: text, functionalLimits: text }).nullable(),
  lifestyle: z.array(z.object({ activity: text, work: text, sleep: text, diet: text, smoking: text, alcohol: text, notes: text })),
  psychological: z.array(z.object({ stress: text, motivation: text, barriers: text, compliance: text, notes: text })),
});

export type TherapistExportCaseReportProps = z.infer<typeof therapistExportCaseReportSchema>;

export const therapistExportCaseReportFixture: TherapistExportCaseReportProps = {
  logo: '',
  generatedAt: 'Oct 15, 2026',
  generatedBy: 'Maya Haddad',
  footerGeneratedAt: 'Oct 15, 2026 at 09:00',
  patient: { name: 'Rana علي Saleh', fileNo: 'P-0042', age: 36, gender: 'female', phone: '+961 71 123 456' },
  case: {
    title: 'Left knee rehabilitation',
    status: 'Closed',
    statusTone: 'neutral',
    bodyArea: 'Knee',
    severity: 'Moderate',
    start: 'Jul 01, 2026',
    closed: 'Oct 01, 2026',
    type: 'Acute',
    cause: 'Football tackle',
    diagnosis: 'التواء في الركبة اليسرى',
    referral: { by: 'Khoury', date: 'Jun 28, 2026', complaint: 'Knee pain on stairs', medicalHistory: null, healthStatus: null, medication: 'Ibuprofen' },
    activities: { personal: 'Running', work: null, devices: null },
    notes: 'Quadriceps weakness after the sprain',
    discharge: 'Back to running',
  },
  sessions: [
    {
      date: 'Jul 20, 2026',
      durationMinutes: 45,
      progression: 'Improving steadily',
      notes: 'Tolerated the loading well',
      exercises: [{ name: 'Wall squat hold', sets: '3', reps: '12', notes: null }],
    },
  ],
  painPoints: [{ x: '42.0%', y: '61.5%', severity: 'Moderate' }],
  physical: { painLevel: '6', inspection: 'Visible swelling over lateral malleolus', palpation: null, medications: 'Ibuprofen PRN', functionalLimits: null },
  lifestyle: [{ activity: 'Moderate', work: 'Desk work', sleep: 'Good', diet: null, smoking: 'No', alcohol: null, notes: null }],
  psychological: [{ stress: '4', motivation: '8', barriers: null, compliance: 'High', notes: null }],
};

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="mt-1.5">
      <div className="mb-0.5 text-print-label text-muted-foreground">{label}</div>
      <div className="grid font-medium text-foreground">{children}</div>
    </div>
  );
}

function SubTitle({ children }: { children: ReactNode }) {
  return <h3 className="mt-3 mb-2 border-b border-border pb-1 text-print-label font-bold uppercase tracking-wider text-muted-foreground">{children}</h3>;
}

export function TherapistExportCaseReport(props: TherapistExportCaseReportProps) {
  const { t } = useT();
  const dash = t('print.common.dash');
  const or = (value: string | null): string => (value === null || value === '' ? dash : value);
  const kase = props.case;
  const referral = kase.referral;
  const referralLines = [
    referral.by !== null ? t('print.export_case_report.referred_by', { name: referral.by }) : null,
    referral.date !== null ? t('print.export_case_report.referral_date', { date: referral.date }) : null,
    referral.complaint,
    referral.medicalHistory,
    referral.healthStatus,
    referral.medication !== null ? t('print.export_case_report.medication', { text: referral.medication }) : null,
  ].filter((line): line is string => line !== null);
  const activities = [
    kase.activities.personal !== null ? t('print.patient_case_report.activities_personal', { text: kase.activities.personal }) : null,
    kase.activities.work !== null ? t('print.patient_case_report.activities_work', { text: kase.activities.work }) : null,
    kase.activities.devices !== null ? t('print.patient_case_report.activities_devices', { text: kase.activities.devices }) : null,
  ].filter((line): line is string => line !== null);
  const headMeta = [kase.bodyArea, kase.severity, t('print.export_case_report.started', { date: or(kase.start) }), kase.closed !== null ? t('print.export_case_report.closed', { date: kase.closed }) : null].filter(
    (part): part is string => part !== null,
  );
  const patientMeta = [
    t('print.case_report.file_no', { number: or(props.patient.fileNo) }),
    props.patient.age !== null ? t('print.case_report.age', { age: props.patient.age }) : null,
    props.patient.gender !== null ? t(`print.case_report.${props.patient.gender}`) : dash,
    props.patient.phone,
  ].filter((part): part is string => part !== null);

  return (
    <PrintLayout
      title={t('print.case_report.document_title', { title: kase.title ?? '' })}
      header={
        <DocumentHeader
          logo={props.logo !== '' ? <Logo src={props.logo} /> : undefined}
          clinic={{ name: t('print.case_report.team'), lines: [t('print.case_report.department')] }}
          title={t('print.case_report.title')}
          meta={[t('print.case_report.generated', { date: props.generatedAt }), t('print.case_report.by', { name: props.generatedBy })]}
        />
      }
      footer={<FooterConfidential start={t('print.case_report.footer')} end={t('print.case_report.footer_generated', { date: props.footerGeneratedAt })} />}
    >
      <div className="mb-print-section">
        <h2 className="mb-1 text-[22px] font-bold text-foreground">{props.patient.name !== '' ? props.patient.name : dash}</h2>
        <p className="text-print-table text-muted-foreground">{patientMeta.join(' · ')}</p>
      </div>

      <PrintSection>
        <div className="mb-print-section rounded-sm border border-border p-3">
          <div className="flex items-start justify-between gap-4">
            <span className="text-[15px] font-bold">{kase.title ?? t('print.case_report.case')}</span>
            <PrintBadge tone={kase.statusTone}>{kase.status}</PrintBadge>
          </div>
          <div className="mt-1 text-print-table text-muted-foreground">{headMeta.join(' · ')}</div>
          <div className="mt-2 grid grid-cols-2 gap-x-3">
            <Field label={t('print.export_case_report.injury_type')}>{or(kase.type)}</Field>
            <Field label={t('print.case_report.cause')}>{or(kase.cause)}</Field>
          </div>
          {kase.diagnosis !== null ? <Field label={t('print.case_report.diagnosis')}>{kase.diagnosis}</Field> : null}
          {referralLines.length > 0 ? (
            <Field label={t('print.export_case_report.referral')}>
              {referralLines.map((line, index) => (
                <span key={index}>{line}</span>
              ))}
            </Field>
          ) : null}
          {activities.length > 0 ? (
            <Field label={t('print.case_report.activities')}>
              {activities.map((line, index) => (
                <span key={index}>{line}</span>
              ))}
            </Field>
          ) : null}
          {kase.notes !== null ? <Field label={t('print.export_case_report.case_notes')}>{kase.notes}</Field> : null}
          {kase.discharge !== null ? <Field label={t('print.export_case_report.discharge_summary')}>{kase.discharge}</Field> : null}
        </div>

        <SubTitle>{t('print.case_report.sessions')}</SubTitle>
        {props.sessions.length > 0 ? (
          <>
            <PrintTable
              columns={[
                { key: 'number', header: t('print.case_report.number') },
                { key: 'date', header: t('print.case_report.date') },
                { key: 'duration', header: t('print.case_report.duration') },
                { key: 'progression', header: t('print.case_report.progression') },
                { key: 'notes', header: t('print.case_report.notes') },
              ]}
              rows={props.sessions.map((session, index) => ({
                number: String(index + 1),
                date: or(session.date),
                duration: session.durationMinutes !== null ? t('print.common.minutes', { count: session.durationMinutes }) : dash,
                progression: or(session.progression),
                notes: or(session.notes),
              }))}
            />
            {props.sessions.map((session, index) =>
              session.exercises.length > 0 ? (
                <Fragment key={index}>
                  <SubTitle>{t('print.export_case_report.session_exercises', { number: index + 1, date: or(session.date) })}</SubTitle>
                  <PrintTable
                    columns={[
                      { key: 'name', header: t('print.export_case_report.exercise') },
                      { key: 'sets', header: t('print.export_case_report.sets') },
                      { key: 'reps', header: t('print.export_case_report.reps') },
                      { key: 'notes', header: t('print.case_report.notes') },
                    ]}
                    rows={session.exercises.map((row) => ({ name: or(row.name), sets: or(row.sets), reps: or(row.reps), notes: or(row.notes) }))}
                  />
                </Fragment>
              ) : null,
            )}
          </>
        ) : (
          <PrintEmpty>{t('print.export_case_report.no_sessions')}</PrintEmpty>
        )}

        <SubTitle>{t('print.export_case_report.pain_map')}</SubTitle>
        {props.painPoints.length > 0 ? (
          <PrintTable
            columns={[
              { key: 'number', header: t('print.case_report.number') },
              { key: 'x', header: t('print.export_case_report.from_left') },
              { key: 'y', header: t('print.export_case_report.from_top') },
              { key: 'severity', header: t('print.case_report.severity') },
            ]}
            rows={props.painPoints.map((point, index) => ({ number: String(index + 1), x: point.x, y: point.y, severity: point.severity }))}
          />
        ) : (
          <PrintEmpty>{t('print.export_case_report.no_pain_map')}</PrintEmpty>
        )}
      </PrintSection>

      {props.physical !== null ? (
        <PrintSection title={t('print.export_case_report.physical')}>
          <PrintTable
            columns={[
              { key: 'pain', header: t('print.export_case_report.pain_level') },
              { key: 'inspection', header: t('print.export_case_report.inspection') },
              { key: 'palpation', header: t('print.export_case_report.palpation') },
              { key: 'medications', header: t('print.export_case_report.medications') },
              { key: 'limits', header: t('print.export_case_report.functional_limits') },
            ]}
            rows={[
              {
                pain: or(props.physical.painLevel),
                inspection: or(props.physical.inspection),
                palpation: or(props.physical.palpation),
                medications: or(props.physical.medications),
                limits: or(props.physical.functionalLimits),
              },
            ]}
          />
        </PrintSection>
      ) : null}

      {props.lifestyle.length > 0 ? (
        <PrintSection title={t('print.export_case_report.lifestyle')}>
          <PrintTable
            columns={[
              { key: 'activity', header: t('print.export_case_report.activity') },
              { key: 'work', header: t('print.export_case_report.work') },
              { key: 'sleep', header: t('print.export_case_report.sleep') },
              { key: 'diet', header: t('print.export_case_report.diet') },
              { key: 'smoking', header: t('print.export_case_report.smoking') },
              { key: 'alcohol', header: t('print.export_case_report.alcohol') },
              { key: 'notes', header: t('print.case_report.notes') },
            ]}
            rows={props.lifestyle.map((row) => ({
              activity: or(row.activity),
              work: or(row.work),
              sleep: or(row.sleep),
              diet: or(row.diet),
              smoking: or(row.smoking),
              alcohol: or(row.alcohol),
              notes: or(row.notes),
            }))}
          />
        </PrintSection>
      ) : null}

      {props.psychological.length > 0 ? (
        <PrintSection title={t('print.export_case_report.psychological')}>
          <PrintTable
            columns={[
              { key: 'stress', header: t('print.export_case_report.stress') },
              { key: 'motivation', header: t('print.export_case_report.motivation') },
              { key: 'barriers', header: t('print.export_case_report.barriers') },
              { key: 'compliance', header: t('print.export_case_report.compliance') },
              { key: 'notes', header: t('print.case_report.notes') },
            ]}
            rows={props.psychological.map((row) => ({
              stress: or(row.stress),
              motivation: or(row.motivation),
              barriers: or(row.barriers),
              compliance: or(row.compliance),
              notes: or(row.notes),
            }))}
          />
        </PrintSection>
      ) : null}
    </PrintLayout>
  );
}
