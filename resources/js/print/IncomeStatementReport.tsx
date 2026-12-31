import { z } from 'zod';
import { useT } from '@/lib/i18n/I18nProvider';
import { DocumentHeader, Logo, PrintLayout, PrintSection } from './PrintLayout';
import { PrintTable } from './components/PrintTable';
import { PrintMeta, PrintStatGrid, Signed } from './parts';

/**
 * The income statement PDF (App\Domains\Finance\Actions\ExportIncomeStatementAction). Every amount
 * and percentage comes formatted in the statement's currency.
 */
const signed = z.object({ value: z.string(), positive: z.boolean() });

export const incomeStatementSchema = z.object({
  logo: z.string(),
  therapistName: z.string(),
  period: z.string(),
  generatedAt: z.string(),
  footer: z.string(),
  summary: z.object({ revenue: z.string(), expenses: z.string(), net: signed, margin: signed }),
  expenses: z.array(z.object({ category: z.string(), amount: z.string(), share: z.string() })),
  periods: z.array(z.object({ label: z.string(), revenue: z.string(), expenses: z.string(), net: signed })),
});

export type IncomeStatementProps = z.infer<typeof incomeStatementSchema>;

export const incomeStatementFixture: IncomeStatementProps = {
  logo: '',
  therapistName: 'Maya Haddad',
  period: 'Jul 01, 2026 – Jul 31, 2026',
  generatedAt: 'Oct 15, 2026',
  footer: 'TheraLink · Income Statement · Generated Oct 15, 2026 · Confidential',
  summary: {
    revenue: '$4,200.00',
    expenses: '$1,500.00',
    net: { value: '$2,700.00', positive: true },
    margin: { value: '64.3%', positive: true },
  },
  expenses: [
    { category: 'Clinic rent', amount: '$1,000.00', share: '66.7%' },
    { category: 'إيجار المعدات', amount: '$500.00', share: '33.3%' },
  ],
  periods: [{ label: 'Jul 2026', revenue: '$4,200.00', expenses: '$1,500.00', net: { value: '$2,700.00', positive: true } }],
};

export function IncomeStatementReport(props: IncomeStatementProps) {
  const { t } = useT();

  return (
    <PrintLayout
      title={t('print.income_statement.document_title')}
      header={
        <DocumentHeader
          logo={props.logo !== '' ? <Logo src={props.logo} width="sm" /> : undefined}
          title={t('print.income_statement.title')}
          meta={[props.therapistName]}
        />
      }
    >
      <PrintMeta
        lines={[
          { key: 'period', label: t('print.income_statement.period'), value: props.period },
          { key: 'generated', label: t('print.income_statement.generated'), value: props.generatedAt },
        ]}
      />

      <PrintSection title={t('print.income_statement.summary')}>
        <PrintStatGrid
          stats={[
            { key: 'revenue', label: t('print.income_statement.total_revenue'), value: props.summary.revenue },
            { key: 'expenses', label: t('print.income_statement.total_expenses'), value: props.summary.expenses },
            { key: 'net', label: t('print.income_statement.net_profit'), value: props.summary.net.value, tone: props.summary.net.positive ? 'positive' : 'negative' },
            { key: 'margin', label: t('print.income_statement.profit_margin'), value: props.summary.margin.value, tone: props.summary.margin.positive ? 'positive' : 'negative' },
          ]}
        />
      </PrintSection>

      {props.expenses.length > 0 ? (
        <PrintSection title={t('print.income_statement.expense_breakdown')}>
          <PrintTable
            columns={[
              { key: 'category', header: t('print.income_statement.category') },
              { key: 'amount', header: t('print.income_statement.amount'), align: 'end' },
              { key: 'share', header: t('print.income_statement.share'), align: 'end' },
            ]}
            rows={props.expenses.map((row) => ({ category: row.category, amount: row.amount, share: row.share }))}
          />
        </PrintSection>
      ) : null}

      {props.periods.length > 0 ? (
        <PrintSection title={t('print.income_statement.period_summary')}>
          <PrintTable
            columns={[
              { key: 'label', header: t('print.income_statement.period_column') },
              { key: 'revenue', header: t('print.income_statement.revenue'), align: 'end' },
              { key: 'expenses', header: t('print.income_statement.expenses'), align: 'end' },
              { key: 'net', header: t('print.income_statement.net'), align: 'end' },
            ]}
            rows={props.periods.map((row) => ({
              label: row.label,
              revenue: row.revenue,
              expenses: row.expenses,
              net: <Signed positive={row.net.positive}>{row.net.value}</Signed>,
            }))}
          />
        </PrintSection>
      ) : null}
    </PrintLayout>
  );
}
