import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { DocumentHeader, FooterConfidential, Logo, PrintLayout, PrintSection } from './PrintLayout';
import { IcfChanges, IcfDiagram, icfPrintChangeSchema, icfPrintChartSchema } from './components/IcfDiagram';
import { PrintNote } from './parts';

/**
 * One ICF chart of a case (App\Domains\Injuries\Actions\ExportIcfChartAction): the patient and case, the chart as
 * the WHO diagram, its notes and, when the case has an earlier chart, the qualifier changes since the first one.
 */
const text = z.string().nullable();

export const icfChartReportSchema = z.object({
  logo: z.string(),
  generatedAt: z.string(),
  generatedBy: z.string(),
  footerGeneratedAt: z.string(),
  patient: z.object({
    name: z.string(),
    fileNo: text,
    age: z.number().int().nullable(),
    gender: z.enum(['male', 'female']).nullable(),
  }),
  caseTitle: text,
  chart: icfPrintChartSchema,
  comparedWith: text,
  changes: z.array(icfPrintChangeSchema),
});

export type IcfChartReportProps = z.infer<typeof icfChartReportSchema>;

export const icfChartReportFixture: IcfChartReportProps = {
  logo: '',
  generatedAt: 'Oct 15, 2026',
  generatedBy: 'Maya Haddad',
  footerGeneratedAt: 'Oct 15, 2026 at 09:00',
  patient: { name: 'Rana علي Saleh', fileNo: 'P-0042', age: 36, gender: 'female' },
  caseTitle: 'Left knee rehabilitation',
  chart: {
    date: 'Jul 20, 2026',
    title: 'Week 3',
    notes: 'Return to training in 4 weeks',
    items: [
      { box: 'health_condition', text: 'Left knee sprain', qualifier: null, polarity: null, code: null },
      { box: 'body', text: 'Knee pain', qualifier: 2, polarity: null, code: 'b280' },
      { box: 'activities', text: 'Climbing stairs', qualifier: 1, polarity: null, code: 'd4551' },
      { box: 'participation', text: 'Football training', qualifier: 3, polarity: null, code: 'd920' },
      { box: 'environmental', text: 'دعم العائلة', qualifier: 3, polarity: 'facilitator', code: 'e310' },
      { box: 'environmental', text: 'Stairs at home', qualifier: 2, polarity: 'barrier', code: 'e155' },
      { box: 'personal', text: 'Highly motivated', qualifier: null, polarity: null, code: null },
    ],
  },
  comparedWith: 'Jul 02, 2026',
  changes: [
    { box: 'activities', text: 'Climbing stairs', from: 3, fromPolarity: null, to: 1, toPolarity: null },
    { box: 'environmental', text: 'Stairs at home', from: 2, fromPolarity: 'barrier', to: 2, toPolarity: 'barrier' },
  ],
};

export function IcfChartReport(props: IcfChartReportProps) {
  const { t } = useT();
  const dash = t('print.common.dash');
  const chart = props.chart;
  const meta = [
    t('print.case_report.file_no', { number: props.patient.fileNo ?? dash }),
    props.patient.age !== null ? t('print.case_report.age', { age: props.patient.age }) : null,
    props.patient.gender !== null ? t(`print.case_report.${props.patient.gender}`) : null,
  ].filter((part): part is string => part !== null);
  const heading = chart.title !== null ? t('print.icf.chart_titled', { title: chart.title, date: chart.date }) : t('print.icf.chart_of', { date: chart.date });

  return (
    <PrintLayout
      title={t('print.icf.document_title', { title: props.caseTitle ?? '' })}
      header={
        <DocumentHeader
          logo={props.logo !== '' ? <Logo src={props.logo} /> : undefined}
          clinic={{ name: t('print.case_report.team'), lines: [t('print.case_report.department')] }}
          title={t('print.icf.title')}
          meta={[t('print.case_report.generated', { date: props.generatedAt }), t('print.case_report.by', { name: props.generatedBy })]}
        />
      }
      footer={<FooterConfidential start={t('print.icf.footer')} end={t('print.case_report.footer_generated', { date: props.footerGeneratedAt })} />}
    >
      <div className="mb-print-section">
        <h2 dir="auto" className="mb-1 text-start text-[22px] font-bold text-foreground">{props.patient.name !== '' ? props.patient.name : dash}</h2>
        <p className="text-print-table text-muted-foreground">{meta.join(' · ')}</p>
        <p dir="auto" className="mt-1 text-start text-[15px] font-bold">{props.caseTitle ?? t('print.case_report.case')}</p>
      </div>

      <PrintSection title={heading}>
        <IcfDiagram chart={chart} />
      </PrintSection>

      {chart.notes !== null ? (
        <PrintSection title={t('print.icf.notes')}>
          <PrintNote>{chart.notes}</PrintNote>
        </PrintSection>
      ) : null}

      {props.comparedWith !== null ? (
        <PrintSection title={t('print.icf.changes_since', { date: props.comparedWith })}>
          <IcfChanges changes={props.changes} />
        </PrintSection>
      ) : null}
    </PrintLayout>
  );
}
