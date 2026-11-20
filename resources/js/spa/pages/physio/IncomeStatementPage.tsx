import { useMemo, useState } from 'react';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { DonutPanel } from '@/components/common/canvas/charts/DonutPanel';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { BanknoteIcon, ChartLineIcon, ChartPieIcon, FileTextIcon, Icon, TrendingDownIcon, TrendingUpIcon } from '@/components/common/icons';
import { FinanceStatGrid } from '@/components/common/insights/FinanceStatGrid';
import { InsightCard } from '@/components/common/insights/InsightCard';
import { ChartSlot, InsightRegion, InsightRow } from '@/components/common/insights/InsightLayout';
import { InsightLegend } from '@/components/common/insights/InsightLegend';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { SoftButton } from '@/components/common/SoftButton';
import { TabPanelFade } from '@/components/common/TabPanelFade';
import { StatCard } from '@/components/common/StatCard';
import { useIncomeStatement, useRememberPeriod, useUpdateIncomeCurrency } from '@/lib/api/physio/income';
import { formatStatementAmount } from '@/lib/format/statementAmount';
import { readSessionPref, writeSessionPref } from '@/lib/uiPrefs/sessionStore';
import { useQueuePanelExport } from '../../lib/api/queuePanelExport';
import { IncomeFilterMenu } from './income/IncomeFilterMenu';
import { incomeBreakdownChart, incomeSeriesChart } from './income/incomeCharts';
import { IncomeQuickEntry } from './income/IncomeQuickEntry';
import { IncomeTransactionsPanel } from './income/IncomeTransactionsPanel';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

const INCOME_VIEWS = ['sessions', 'accounting'] as const;
type IncomeView = (typeof INCOME_VIEWS)[number];
const INCOME_VIEW_KEY = 'income-statement.view';

function initialIncomeView(): IncomeView {
  const stored = readSessionPref(INCOME_VIEW_KEY);
  if (stored === 'analytics') {
    return 'accounting';
  }
  return (INCOME_VIEWS as readonly string[]).includes(stored ?? '') ? (stored as IncomeView) : 'sessions';
}

export function IncomeStatementPage() {
  usePageMeta({ title: t('physio.income_statement_page.income_statement') });
  const [view, setView] = useState<IncomeView>(initialIncomeView);
  const [period, setPeriod] = useState('');
  const [appliedFrom, setAppliedFrom] = useState('');
  const [appliedTo, setAppliedTo] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [pageNumber, setPageNumber] = useState(1);
  const exporter = useQueuePanelExport('/physio-dashboard/exports/income-statement');
  const income = useIncomeStatement({ period, dateFrom: appliedFrom, dateTo: appliedTo }, cursor);
  const data = income.data;
  const statement = data?.statement;
  const loadFailed = income.isError && data === undefined;
  const activePeriod = data?.period ?? 'monthly';
  const currency = data?.currency ?? 'USD';
  const lbpRate = data?.lbp_rate ?? 1;
  const custom = appliedFrom !== '' && appliedTo !== '';
  const refreshing = income.isFetching && data !== undefined;
  const remember = useRememberPeriod();
  const saveCurrency = useUpdateIncomeCurrency();
  const money = useMemo(() => ({ currency, lbpRate }), [currency, lbpRate]);
  const seriesConfig = useMemo(
    () => data && data.statement.series.some((row) => row.income + row.expense > 0) ? incomeSeriesChart(data.statement.series, money) : null,
    [data, money],
  );
  const breakdownConfig = useMemo(
    () => data?.statement.expenseBreakdown.length ? incomeBreakdownChart(data.statement.expenseBreakdown, money) : null,
    [data, money],
  );

  const backToFirstPage = () => {
    setCursor(null);
    setPageNumber(1);
  };

  const chooseView = (next: string) => {
    const value = (INCOME_VIEWS as readonly string[]).includes(next) ? (next as IncomeView) : 'sessions';
    setView(value);
    writeSessionPref(INCOME_VIEW_KEY, value);
  };

  const choosePeriod = (next: string) => {
    setPeriod(next);
    setAppliedFrom('');
    setAppliedTo('');
    backToFirstPage();
    remember.mutate(next);
  };

  const chooseCurrency = (next: 'USD' | 'LBP') => {
    backToFirstPage();
    saveCurrency.mutate(next);
  };

  const exportPdf = () => exporter.mutate({
    period: activePeriod,
    date_from: appliedFrom,
    date_to: appliedTo,
    currency,
  });

  const margin = statement && (statement.marginPercent !== 0 || statement.totalRevenue > 0)
    ? t('physio.income_statement_page.value_margin', { value: statement.marginPercent.toFixed(1) })
    : undefined;
  const profitable = (statement?.netProfit ?? 0) >= 0;

  return (
    <Page>
      <PageHeader
        title={t('physio.income_statement_page.income_statement')}
        subtitle={t('physio.income_statement_page.track_income_expenses_and_profitability_over_time')}
        actions={(
          <SoftButton tone="info" touch icon={<Icon icon={FileTextIcon} />} onClick={exportPdf} busy={exporter.isPending} busyLabel={t('physio.income_statement_page.queuing')}>
            {t('physio.income_statement_page.export_pdf')}
          </SoftButton>
        )}
      />
      <div className="flex flex-wrap items-center justify-between gap-3">
        <SegmentedControl
          variant="tint"
          size="md"
          fillBelow
          label={t('physio.income_statement_page.income_statement_sections')}
          value={view}
          options={[{ value: 'sessions', label: t('physio.income_statement_page.sessions') }, { value: 'accounting', label: t('physio.income_statement_page.accounting') }]}
          onChange={chooseView}
        />
        <IncomeFilterMenu
          period={activePeriod}
          custom={custom}
          range={{ from: appliedFrom, to: appliedTo }}
          currency={currency}
          onPeriod={choosePeriod}
          onRange={(range) => { setAppliedFrom(range.from); setAppliedTo(range.to); backToFirstPage(); }}
          onClear={() => choosePeriod('')}
          onCurrency={chooseCurrency}
        />
      </div>
      <TabPanelFade viewKey={view}>
      {loadFailed ? <ErrorState onRetry={() => void income.refetch()} retrying={income.isFetching} /> : null}
      {view === 'sessions' && !loadFailed ? (
        <IncomeTransactionsPanel
          statement={data}
          loading={income.isLoading}
          refetching={income.isFetching && !income.isLoading}
          pageNumber={pageNumber}
          onNext={() => {
            setCursor(data?.transactions.meta.next_cursor ?? null);
            setPageNumber((page) => page + 1);
          }}
          onPrev={() => {
            setCursor(data?.transactions.meta.prev_cursor ?? null);
            setPageNumber((page) => Math.max(1, page - 1));
          }}
          onChanged={backToFirstPage}
        />
      ) : null}
      {view === 'accounting' && !loadFailed ? (
        <div className="flex flex-col gap-6">
          <IncomeQuickEntry currency={currency} onSaved={backToFirstPage} />
          <InsightRegion busy={refreshing} busyLabel={t('physio.income_statement_page.applying')}>
            <FinanceStatGrid>
              <StatCard variant="finance" loading={income.isPending} icon={<Icon icon={TrendingUpIcon} />} tone="primary" label={t('physio.income_statement_page.total_revenue')} value={data?.statement.revenue ?? '—'} />
              <StatCard variant="finance" loading={income.isPending} icon={<Icon icon={TrendingDownIcon} />} tone="danger" label={t('physio.income_statement_page.total_expenses')} value={data?.statement.expenses ?? '—'} />
              <StatCard
                variant="finance"
                loading={income.isPending}
                icon={<Icon icon={BanknoteIcon} />}
                tone={profitable ? 'success' : 'danger'}
                valueTone={profitable ? 'success' : 'danger'}
                label={t('physio.income_statement_page.net_profit')}
                value={data?.statement.profit ?? '—'}
                hint={margin}
              />
            </FinanceStatGrid>
            <InsightRow layout="income">
              <InsightCard
                density="roomy"
                eyebrow={t('physio.income_statement_page.eyebrow_trend')}
                title={t('physio.income_statement_page.revenue_vs_expenses')}
                legend={<InsightLegend spacing="tight" items={[{ swatch: 'volume', label: t('physio.income_statement_page.legend_revenue') }, { swatch: 'expense', label: t('physio.income_statement_page.legend_expenses') }]} />}
              >
                <ChartSlot preset="income-series">
                  {seriesConfig ? (
                    <ChartJs config={seriesConfig} role="img" aria-label={t('physio.income_statement_page.revenue_vs_expenses')} />
                  ) : (
                    <EmptyState
                      title={t('physio.income_statement_page.no_transactions_in_this_period')}
                      description={t('physio.income_statement_page.add_income_or_expense_entries_to_see_the')}
                      icon={ChartLineIcon}
                      size="compact"
                    />
                  )}
                </ChartSlot>
              </InsightCard>
              <InsightCard
                density="roomy"
                eyebrow={t('physio.income_statement_page.eyebrow_breakdown')}
                title={t('physio.income_statement_page.expense_breakdown')}
              >
                {breakdownConfig && statement ? (
                  <DonutPanel
                    config={breakdownConfig}
                    label={t('physio.income_statement_page.expense_breakdown')}
                    centerLabel={t('physio.income_statement_page.total_expenses')}
                    centerValue={statement.expenses}
                    items={statement.expenseBreakdown.map((row) => ({ label: row.category, value: formatStatementAmount(row.total, currency, lbpRate) }))}
                  />
                ) : (
                  <EmptyState
                    title={t('physio.income_statement_page.no_expense_data_yet')}
                    description={t('physio.income_statement_page.add_expense_transactions_to_see_the_breakdown')}
                    icon={ChartPieIcon}
                    size="compact"
                  />
                )}
              </InsightCard>
            </InsightRow>
          </InsightRegion>
        </div>
      ) : null}
      </TabPanelFade>
    </Page>
  );
}
