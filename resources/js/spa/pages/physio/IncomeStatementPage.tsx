import { useMemo, useState } from 'react';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { ChartFrame } from '@/components/common/canvas/charts/parts';
import { DateRangeFilter } from '@/components/common/DateRangeFilter';
import { FunnelIcon, Icon } from '@/components/common/icons';
import { ListRow } from '@/components/common/List';
import { Button } from '@/components/common/Button';
import { ChartCard } from '@/components/common/ChartCard';
import { DataTable } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Stack } from '@/components/common/layout/layout';
import { Popover } from '@/components/common/Popover';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { useIncomeStatement, useRememberPeriod, useUpdateIncomeCurrency } from '@/lib/api/physio/income';
import { readSessionPref, writeSessionPref } from '@/lib/uiPrefs/sessionStore';
import { useQueuePanelExport } from '../../lib/api/queuePanelExport';
import { incomeBreakdownChart, incomeSeriesChart } from './analysisCharts';
import { IncomeAccountingTab } from './IncomeAccountingTab';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

const INCOME_VIEWS = ['sessions', 'accounting', 'analytics'] as const;
type IncomeView = (typeof INCOME_VIEWS)[number];
const INCOME_VIEW_KEY = 'income-statement.view';

function initialIncomeView(): IncomeView {
  const stored = readSessionPref(INCOME_VIEW_KEY, INCOME_VIEWS);
  return stored === null ? 'sessions' : (stored as IncomeView);
}

export function IncomeStatementPage() {
  usePageMeta({ title: t('physio.income_statement_page.income_statement') });
  const [view, setView] = useState<IncomeView>(initialIncomeView);
  const [period, setPeriod] = useState('');
  const [customOpen, setCustomOpen] = useState(false);
  const [appliedFrom, setAppliedFrom] = useState('');
  const [appliedTo, setAppliedTo] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const exporter = useQueuePanelExport('/physio-dashboard/exports/income-statement');
  const income = useIncomeStatement({ period, dateFrom: appliedFrom, dateTo: appliedTo }, cursor);
  const data = income.data;
  const loadFailed = income.isError && data === undefined;
  const activePeriod = data?.period ?? 'monthly';
  const custom = appliedFrom !== '' && appliedTo !== '';
  const remember = useRememberPeriod();
  const saveCurrency = useUpdateIncomeCurrency();
  const seriesConfig = useMemo(
    () => data && data.statement.series.some((row) => row.income + row.expense > 0) ? incomeSeriesChart(data.statement.series) : null,
    [data],
  );
  const breakdownConfig = useMemo(
    () => data?.statement.expenseBreakdown.length ? incomeBreakdownChart(data.statement.expenseBreakdown) : null,
    [data],
  );

  const chooseView = (next: string) => {
    const value = (INCOME_VIEWS as readonly string[]).includes(next) ? (next as IncomeView) : 'sessions';
    setView(value);
    writeSessionPref(INCOME_VIEW_KEY, value);
  };

  const choosePeriod = (next: string) => {
    setPeriod(next);
    setCustomOpen(false);
    setAppliedFrom('');
    setAppliedTo('');
    setCursor(null);
    remember.mutate(next);
  };

  const exportPdf = () => exporter.mutate({
    period: activePeriod,
    date_from: appliedFrom,
    date_to: appliedTo,
    currency: data?.currency ?? 'USD',
  });

  return (
    <Page>
      <PageHeader
        title={t('physio.income_statement_page.income_statement')}
        subtitle={t('physio.income_statement_page.track_income_expenses_and_profitability_over_time')}
        actions={<Button variant="secondary" onClick={exportPdf} busy={exporter.isPending} busyLabel={t('physio.income_statement_page.queuing')}>{t('physio.income_statement_page.export_pdf')}</Button>}
      />
      <div className="flex flex-wrap items-center gap-3">
        <SegmentedControl
          label={t('physio.income_statement_page.income_statement_sections')}
          value={view}
          options={[{ value: 'sessions', label: t('physio.income_statement_page.sessions') }, { value: 'accounting', label: t('physio.income_statement_page.accounting') }, { value: 'analytics', label: t('physio.income_statement_page.analytics') }]}
          onChange={chooseView}
        />
        <Popover
          id="income-statement-filters"
          align="start"
          width="auto"
          label={t('kit.filter_bar.filters')}
          trigger={(
            <Button
              variant="secondary"
              type="button"
              iconOnly
              icon={<Icon icon={FunnelIcon} />}
              title={t('kit.filter_bar.filters')}
              aria-label={t('kit.filter_bar.filters')}
            >
              {t('kit.filter_bar.filters')}
            </Button>
          )}
        >
          <Stack gap="4">
            <DateRangeFilter
              value={custom || customOpen ? 'custom' : activePeriod}
              onChange={(next) => next === 'custom' ? setCustomOpen(true) : choosePeriod(next)}
              range={{ from: appliedFrom, to: appliedTo }}
              onRange={(range) => { setAppliedFrom(range.from); setAppliedTo(range.to); setCursor(null); }}
              onClear={() => choosePeriod('')}
            />
            <SegmentedControl
              label={t('physio.income_statement_page.currency')}
              value={data?.currency ?? 'USD'}
              options={[{ value: 'USD', label: t('physio.income_statement_page.usd') }, { value: 'LBP', label: t('physio.income_statement_page.lbp_l_l') }]}
              onChange={(value) => saveCurrency.mutate(value === 'LBP' ? 'LBP' : 'USD')}
            />
          </Stack>
        </Popover>
      </div>
      {loadFailed ? <ErrorState onRetry={() => void income.refetch()} retrying={income.isFetching} /> : null}
      {view === 'analytics' && !loadFailed ? (
        <>
          <StatGrid>
            <StatCard loading={income.isPending} label={t('physio.income_statement_page.total_revenue')} value={data?.statement.revenue ?? '—'} tone="success" />
            <StatCard loading={income.isPending} label={t('physio.income_statement_page.total_expenses')} value={data?.statement.expenses ?? '—'} tone="warning" />
            <StatCard loading={income.isPending} label={t('physio.income_statement_page.net_profit')} value={data?.statement.profit ?? '—'} hint={t('physio.income_statement_page.value_margin', { value: data?.statement.marginPercent ?? 0 })} tone={(data?.statement.netProfit ?? 0) >= 0 ? 'success' : 'danger'} />
          </StatGrid>
          <div className="grid items-start gap-4 lg:grid-cols-2">
            <div className="min-w-0">
              <ChartCard
                title={t('physio.income_statement_page.revenue_vs_expenses')}
                subtitle={t('physio.income_statement_page.income_and_expenses_over_the_selected_period')}
              >
                {seriesConfig ? (
                  <ChartFrame height="lg">
                    <ChartJs config={seriesConfig} role="img" aria-label={t('physio.income_statement_page.revenue_vs_expenses')} />
                  </ChartFrame>
                ) : (
                  <EmptyState title={t('physio.income_statement_page.no_transactions_in_this_period')} description={t('physio.income_statement_page.add_income_or_expense_entries_to_see_the')} size="compact" />
                )}
              </ChartCard>
            </div>
            <div className="min-w-0">
              <ChartCard
                title={t('physio.income_statement_page.expense_breakdown')}
                subtitle={t('physio.income_statement_page.share_of_expenses_by_category')}
              >
                {breakdownConfig ? (
                  <ChartFrame height="lg">
                    <ChartJs config={breakdownConfig} role="img" aria-label={t('physio.income_statement_page.expense_breakdown')} />
                  </ChartFrame>
                ) : (
                  <EmptyState title={t('physio.income_statement_page.no_expenses_in_this_period')} description={t('physio.income_statement_page.expense_categories_appear_here')} size="compact" />
                )}
              </ChartCard>
            </div>
          </div>
        </>
      ) : null}
      {view === 'sessions' && !loadFailed ? (
        <DataTable
          columns={[
            { key: 'index', header: '#', render: (row) => String((data?.transactions.rows ?? []).indexOf(row) + 1) },
            { key: 'date', header: t('physio.income_statement_page.date') },
            { key: 'description', header: t('physio.income_statement_page.description'), render: (row) => row.category ? `${row.description} · ${row.category}` : row.description },
            { key: 'credit', header: t('physio.income_statement_page.credit_income'), align: 'end', render: (row) => row.type === 'income' ? `+${row.amount}` : '—' },
            { key: 'debit', header: t('physio.income_statement_page.debit_expense'), align: 'end', render: (row) => row.type === 'expense' ? `-${row.amount}` : '—' },
          ]}
          rows={data?.transactions.rows ?? []}
          rowKey={(row) => row.id}
          loading={income.isLoading}
          refetching={income.isFetching && !income.isLoading}
          mobile={(row) => <ListRow title={row.description} meta={`${row.date} · ${row.type === 'income' ? '+' : '-'}${row.amount}`} />}
          empty={<EmptyState title={t('physio.income_statement_page.no_transactions_in_this_period')} description={t('physio.income_statement_page.change_the_period_filter_or_add_a')} />}
          pagination={data ? {
            page: data.transactions.meta.prev_cursor ? 2 : 1,
            lastPage: data.transactions.meta.next_cursor ? (data.transactions.meta.prev_cursor ? 3 : 2) : (data.transactions.meta.prev_cursor ? 2 : 1),
            onPage: (page) => {
              if (page === 1) setCursor(data.transactions.meta.prev_cursor);
              else setCursor(data.transactions.meta.next_cursor);
            },
          } : undefined}
        />
      ) : null}
      {view === 'accounting' && !loadFailed ? (
        <IncomeAccountingTab
          rows={data?.transactions.rows ?? []}
          currency={data?.currency ?? 'USD'}
          loading={income.isLoading}
          refetching={income.isFetching && !income.isLoading}
          error={income.isError && data === undefined}
          onRetry={() => void income.refetch()}
          onSaved={() => setCursor(null)}
          pagination={data ? {
            page: data.transactions.meta.prev_cursor ? 2 : 1,
            lastPage: data.transactions.meta.next_cursor ? (data.transactions.meta.prev_cursor ? 3 : 2) : (data.transactions.meta.prev_cursor ? 2 : 1),
            onPage: (page) => {
              if (page === 1) setCursor(data.transactions.meta.prev_cursor);
              else setCursor(data.transactions.meta.next_cursor);
            },
          } : undefined}
        />
      ) : null}
    </Page>
  );
}
