import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { DocumentHeader, FooterConfidential, Logo, PrintLayout, PrintSection } from './PrintLayout';
import { PrintBadge } from './components/PrintBadge';
import { PrintTable } from './components/PrintTable';
import { IcfChanges, IcfDiagram, icfPrintChangeSchema, icfPrintChartSchema } from './components/IcfDiagram';
import { PrintEmpty, PrintLines, PrintNote } from './parts';

/**
 * The physio case report (App\Domains\Patients\Actions\ExportCaseReportAction): case info, sessions and
 * assigned templates, as on the therapist's case page, then the latest ICF chart (null without one) with the
 * qualifier changes since the first chart. Dates, the phone and labels come formatted;
 * empty text comes as null. Physical exam answers are not part of it.
 */
const text = z.string().nullable();

export const caseReportSchema = z.object({
  logo: z.string(),
  generatedAt: z.string(),
  generatedBy: z.string(),
  footerGeneratedAt: z.string(),
  therapistEmail: text,
  patient: z.object({
    name: z.string(),
    fileNo: text,
    age: z.number().int().nullable(),
    gender: z.enum(['male', 'female']).nullable(),
    phone: text,
  }),
  case: z.object({
    title: text,
    status: z.string(),
    statusTone: z.enum(['success', 'warning', 'neutral']),
    start: text,
    end: text,
  }),
  info: z.object({
    bodyArea: text,
    severity: z.enum(['severe', 'moderate', 'mild']).nullable(),
    type: text,
    cause: text,
    diagnosis: text,
    referredBy: text,
    referralDate: text,
    complaint: text,
    medicalHistory: text,
    healthStatus: text,
    activities: z.object({ personal: text, work: text, devices: text }),
    notes: text,
    discharge: text,
  }),
  sessions: z.array(
    z.object({
      number: z.number().int(),
      date: text,
      durationMinutes: z.number().int().nullable(),
      painBefore: z.number().int().nullable(),
      painAfter: z.number().int().nullable(),
      progression: text,
      notes: text,
    }),
  ),
  templates: z.array(z.object({ name: text, filledAt: text })),
  icf: z
    .object({
      chart: icfPrintChartSchema,
      comparedWith: text,
      changes: z.array(icfPrintChangeSchema),
    })
    .nullable(),
});

export type CaseReportProps = z.infer<typeof caseReportSchema>;

export const caseReportFixture: CaseReportProps = {
  logo: '',
  generatedAt: 'Oct 15, 2026',
  generatedBy: 'Maya Haddad',
  footerGeneratedAt: 'Oct 15, 2026 at 09:00',
  therapistEmail: 'maya@example.test',
  patient: { name: 'Rana علي Saleh', fileNo: 'P-0042', age: 36, gender: 'female', phone: '+961 71 123 456' },
  case: { title: 'Left knee rehabilitation', status: 'Active', statusTone: 'success', start: 'Jul 01, 2026', end: null },
  info: {
    bodyArea: 'Knee',
    severity: 'moderate',
    type: 'Acute',
    cause: 'Football tackle',
    diagnosis: 'التواء في الركبة اليسرى',
    referredBy: 'Khoury',
    referralDate: 'Jun 28, 2026',
    complaint: 'Knee pain on stairs',
    medicalHistory: null,
    healthStatus: null,
    activities: { personal: 'Running', work: null, devices: null },
    notes: 'Quadriceps weakness after the sprain',
    discharge: null,
  },
  sessions: [{ number: 1, date: 'Jul 20, 2026', durationMinutes: 45, painBefore: 6, painAfter: 3, progression: 'Improving steadily', notes: 'Tolerated the loading well' }],
  templates: [{ name: 'Pain assessment', filledAt: 'Jul 20, 2026 10:15 AM' }],
  icf: {
    chart: {
      date: 'Jul 20, 2026',
      title: 'Week 3',
      notes: 'Return to training in 4 weeks',
      items: [
        { box: 'health_condition', text: 'Left knee sprain', qualifier: null, polarity: null, code: null },
        { box: 'activities', text: 'Climbing stairs', qualifier: 1, polarity: null, code: 'd4551' },
        { box: 'environmental', text: 'دعم العائلة', qualifier: 3, polarity: 'facilitator', code: 'e310' },
      ],
    },
    comparedWith: 'Jul 02, 2026',
    changes: [{ box: 'activities', text: 'Climbing stairs', from: 3, fromPolarity: null, to: 1, toPolarity: null }],
  },
};

function Field({ label, value, wide = false }: { label: string; value: string; wide?: boolean }) {
  return (
    <div className={wide ? 'col-span-2 mt-2' : ''}>
      <div className="mb-0.5 text-print-label text-muted-foreground">{label}</div>
      <div className="whitespace-pre-line font-medium text-foreground">{value}</div>
    </div>
  );
}

export function CaseReport(props: CaseReportProps) {
  const { t } = useT();
  const dash = t('print.common.dash');
  const or = (value: string | null): string => (value === null || value === '' ? dash : value);
  const info = props.info;
  const activities = [
    info.activities.personal !== null ? t('print.patient_case_report.activities_personal', { text: info.activities.personal }) : null,
    info.activities.work !== null ? t('print.patient_case_report.activities_work', { text: info.activities.work }) : null,
    info.activities.devices !== null ? t('print.patient_case_report.activities_devices', { text: info.activities.devices }) : null,
  ].filter((line): line is string => line !== null);
  const meta = [
    t('print.case_report.file_no', { number: or(props.patient.fileNo) }),
    props.patient.age !== null ? t('print.case_report.age', { age: props.patient.age }) : null,
    props.patient.gender !== null ? t(`print.case_report.${props.patient.gender}`) : dash,
    props.patient.phone,
  ].filter((part): part is string => part !== null);

  return (
    <PrintLayout
      title={t('print.case_report.document_title', { title: props.case.title ?? '' })}
      header={
        <DocumentHeader
          logo={props.logo !== '' ? <Logo src={props.logo} /> : undefined}
          clinic={{ name: t('print.case_report.team'), lines: [t('print.case_report.department')] }}
          title={t('print.case_report.title')}
          meta={[t('print.case_report.generated', { date: props.generatedAt }), t('print.case_report.by', { name: props.generatedBy })]}
        />
      }
      footer={
        <FooterConfidential
          start={t('print.case_report.footer')}
          end={
            <PrintLines
              lines={[t('print.case_report.footer_generated', { date: props.footerGeneratedAt }), ...(props.therapistEmail !== null ? [props.therapistEmail] : [])]}
            />
          }
        />
      }
    >
      <div className="mb-print-section">
        <h2 className="mb-1 text-[22px] font-bold text-foreground">{props.patient.name !== '' ? props.patient.name : dash}</h2>
        <p className="text-print-table text-muted-foreground">{meta.join(' · ')}</p>
      </div>

      <PrintSection>
        <div className="mb-print-section rounded-sm border border-border p-3">
          <div className="flex items-start justify-between gap-4">
            <span className="text-[15px] font-bold">{props.case.title ?? t('print.case_report.case')}</span>
            <PrintBadge tone={props.case.statusTone}>{props.case.status}</PrintBadge>
          </div>
          <div className="mt-1 text-print-table text-muted-foreground">
            {t('print.case_report.timeline')} {or(props.case.start)} {props.case.end !== null ? `→ ${props.case.end}` : `· ${t('print.case_report.ongoing')}`}
          </div>
        </div>
      </PrintSection>

      <PrintSection title={t('print.case_report.case_info')}>
        <div className="grid grid-cols-2 gap-x-3 gap-y-2">
          <Field label={t('print.case_report.body_area')} value={or(info.bodyArea)} />
          <Field label={t('print.case_report.severity')} value={info.severity !== null ? t(`print.case_report.severity_${info.severity}`) : dash} />
          <Field label={t('print.case_report.case_type')} value={or(info.type)} />
          <Field label={t('print.case_report.cause')} value={or(info.cause)} />
          <Field wide label={t('print.case_report.diagnosis')} value={or(info.diagnosis)} />
          <Field wide label={t('print.case_report.referred_by')} value={or(info.referredBy)} />
          <Field wide label={t('print.case_report.referral_date')} value={or(info.referralDate)} />
          {info.complaint !== null ? <Field wide label={t('print.case_report.chief_complaint')} value={info.complaint} /> : null}
          {info.medicalHistory !== null ? <Field wide label={t('print.case_report.medical_history')} value={info.medicalHistory} /> : null}
          {info.healthStatus !== null ? <Field wide label={t('print.case_report.health_status')} value={info.healthStatus} /> : null}
          {activities.length > 0 ? <Field wide label={t('print.case_report.activities')} value={activities.join('\n')} /> : null}
          <Field wide label={t('print.case_report.notes')} value={or(info.notes)} />
          <Field wide label={t('print.case_report.discharge_summary')} value={or(info.discharge)} />
        </div>
      </PrintSection>

      <PrintSection title={t('print.case_report.sessions')}>
        {props.sessions.length > 0 ? (
          <PrintTable
            columns={[
              { key: 'number', header: t('print.case_report.number') },
              { key: 'date', header: t('print.case_report.date') },
              { key: 'duration', header: t('print.case_report.duration') },
              { key: 'pain', header: t('print.case_report.pain') },
              { key: 'progression', header: t('print.case_report.progression') },
              { key: 'notes', header: t('print.case_report.notes') },
            ]}
            rows={props.sessions.map((session) => ({
              number: String(session.number),
              date: or(session.date),
              duration: session.durationMinutes !== null ? t('print.common.minutes', { count: session.durationMinutes }) : dash,
              pain: session.painBefore !== null || session.painAfter !== null ? `${session.painBefore ?? dash} → ${session.painAfter ?? dash}` : dash,
              progression: or(session.progression),
              notes: or(session.notes),
            }))}
          />
        ) : (
          <PrintEmpty>{t('print.case_report.no_sessions')}</PrintEmpty>
        )}
      </PrintSection>

      <PrintSection title={t('print.case_report.assigned_templates')}>
        {props.templates.length > 0 ? (
          <PrintTable
            columns={[
              { key: 'name', header: t('print.case_report.template_name') },
              { key: 'filled', header: t('print.case_report.last_filled') },
            ]}
            rows={props.templates.map((template) => ({
              name: template.name ?? t('print.case_report.deleted_template'),
              filled: template.filledAt ?? t('print.case_report.not_filled'),
            }))}
          />
        ) : (
          <PrintEmpty>{t('print.case_report.no_templates')}</PrintEmpty>
        )}
      </PrintSection>

      {props.icf !== null ? (
        <>
          <PrintSection
            title={
              props.icf.chart.title !== null
                ? t('print.icf.chart_titled', { title: props.icf.chart.title, date: props.icf.chart.date })
                : t('print.icf.chart_of', { date: props.icf.chart.date })
            }
          >
            <IcfDiagram chart={props.icf.chart} />
            {props.icf.chart.notes !== null ? <div className="mt-2"><PrintNote title={t('print.icf.notes')}>{props.icf.chart.notes}</PrintNote></div> : null}
          </PrintSection>
          {props.icf.comparedWith !== null ? (
            <PrintSection title={t('print.icf.changes_since', { date: props.icf.comparedWith })}>
              <IcfChanges changes={props.icf.changes} />
            </PrintSection>
          ) : null}
        </>
      ) : null}
    </PrintLayout>
  );
}
