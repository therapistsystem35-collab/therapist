import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { PeriodPicker } from '@/components/common/PeriodPicker';
import { Button } from '@/components/common/Button';
import { ChartCard } from '@/components/common/ChartCard';
import { DataTable } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { queuePanelExport } from '../../lib/api/queuePanelExport';
import { incomeBreakdownChart, incomeSeriesChart } from './analysisCharts';
import { DatePicker } from '@/components/common/DatePicker';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

type Statement = {
  totalRevenue: number;
  totalExpenses: number;
  netProfit: number;
  marginPercent: number;
  expenseBreakdown: { category: string; total: number }[];
  series: { label: string; income: number; expense: number }[];
  revenue: string;
  expenses: string;
  profit: string;
};

type Transaction = { id: string; type: string; description: string; category: string | null; date: string; amount: string };
type IncomePayload = {
  period: string;
  period_label: string;
  currency: string;
  statement: Statement;
  transactions: { total: number; next_cursor: string | null; prev_cursor: string | null; rows: Transaction[] };
};

export function IncomeStatementPage() {
  usePageMeta({ title: t('physio.income_statement_page.income_statement') });
  const queryClient = useQueryClient();
  const [view, setView] = useState('sessions');
  const [period, setPeriod] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [appliedFrom, setAppliedFrom] = useState('');
  const [appliedTo, setAppliedTo] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [exporting, setExporting] = useState(false);
  const income = useQuery({
    queryKey: queryKeys.physio.income({ period, dateFrom: appliedFrom, dateTo: appliedTo, cursor: cursor ?? '' }),
    queryFn: async () => (await api.get<IncomePayload>('/physio/income-statement', {
      params: { period: period || undefined, dateFrom: appliedFrom || undefined, dateTo: appliedTo || undefined, cursor: cursor || undefined },
    })).data,
  });
  const data = income.data;
  const loadFailed = income.isError && data === undefined;
  const activePeriod = data?.period ?? 'monthly';
  const custom = appliedFrom !== '' && appliedTo !== '';
  const remember = useMutation({ mutationFn: async (next: string) => api.post('/physio/ui-prefs/period', { period: next }) });
  const saveCurrency = useMutation({
    mutationFn: async (currency: string) => api.put('/physio/income-statement/currency', { currency }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['physio', 'income'] }),
  });
  const seriesConfig = useMemo(
    () => data && data.statement.series.some((row) => row.income + row.expense > 0) ? incomeSeriesChart(data.statement.series) : null,
    [data],
  );
  const breakdownConfig = useMemo(
    () => data?.statement.expenseBreakdown.length ? incomeBreakdownChart(data.statement.expenseBreakdown) : null,
    [data],
  );

  const choosePeriod = (next: string) => {
    setPeriod(next);
    setDateFrom('');
    setDateTo('');
    setAppliedFrom('');
    setAppliedTo('');
    setCursor(null);
    remember.mutate(next);
  };

  const exportPdf = async () => {
    setExporting(true);
    try {
      await queuePanelExport('/physio-dashboard/exports/income-statement', {
        period: activePeriod,
        date_from: appliedFrom,
        date_to: appliedTo,
        currency: data?.currency ?? 'USD',
      });
    } finally {
      setExporting(false);
    }
  };

  return (
    <Page>
      <PageHeader
        title={t('physio.income_statement_page.income_statement')}
        subtitle={t('physio.income_statement_page.track_income_expenses_and_profitability_over_time')}
        actions={<Button variant="secondary" onClick={() => void exportPdf()} busy={exporting} busyLabel={t('physio.income_statement_page.queuing')}>{t('physio.income_statement_page.export_pdf')}</Button>}
      />
      <SegmentedControl
        label={t('physio.income_statement_page.income_statement_sections')}
        value={view}
        options={[{ value: 'sessions', label: t('physio.income_statement_page.sessions') }, { value: 'accounting', label: t('physio.income_statement_page.accounting') }, { value: 'analytics', label: t('physio.income_statement_page.analytics') }]}
        onChange={setView}
      />
      <PeriodPicker
        value={custom ? 'custom' : activePeriod}
        onChange={(next) => next === 'custom' ? setPeriod('custom') : choosePeriod(next)}
        custom={(
          <div className="flex flex-wrap items-center gap-2">
            <DatePicker aria-label={t('physio.income_statement_page.from_date')} value={dateFrom} onChange={(value) => setDateFrom(value)} />
            <DatePicker aria-label={t('physio.income_statement_page.to_date')} value={dateTo} onChange={(value) => setDateTo(value)} />
            <Button disabled={!dateFrom || !dateTo} busy={income.isFetching} onClick={() => { setAppliedFrom(dateFrom); setAppliedTo(dateTo); setCursor(null); }}>{t('physio.income_statement_page.apply')}</Button>
          </div>
        )}
      />
      <div className="flex flex-wrap items-center gap-2">
        <span>{t('physio.income_statement_page.currency')}</span>
        <Button variant="secondary" onClick={() => saveCurrency.mutate('USD')}>{t('physio.income_statement_page.usd')}</Button>
        <Button variant="secondary" onClick={() => saveCurrency.mutate('LBP')}>{t('physio.income_statement_page.lbp_l_l')}</Button>
      </div>
      {loadFailed && view !== 'accounting' ? <ErrorState onRetry={() => void income.refetch()} retrying={income.isFetching} /> : null}
      {view === 'analytics' && !loadFailed ? (
        <>
          <StatGrid>
            <StatCard loading={income.isPending} label={t('physio.income_statement_page.total_revenue')} value={data?.statement.revenue ?? '—'} tone="success" />
            <StatCard loading={income.isPending} label={t('physio.income_statement_page.total_expenses')} value={data?.statement.expenses ?? '—'} tone="warning" />
            <StatCard loading={income.isPending} label={t('physio.income_statement_page.net_profit')} value={data?.statement.profit ?? '—'} delta={t('physio.income_statement_page.value_margin', { value: data?.statement.marginPercent ?? 0 })} tone={(data?.statement.netProfit ?? 0) >= 0 ? 'success' : 'danger'} />
          </StatGrid>
          <div className="grid gap-4 lg:grid-cols-2">
            <ChartCard title={t('physio.income_statement_page.revenue_vs_expenses')}>
              {seriesConfig ? <ChartJs config={seriesConfig} /> : <EmptyState title={t('physio.income_statement_page.no_transactions_in_this_period')} description={t('physio.income_statement_page.add_income_or_expense_entries_to_see_the')} size="compact" />}
            </ChartCard>
            <ChartCard title={t('physio.income_statement_page.expense_breakdown')}>
              {breakdownConfig ? <ChartJs config={breakdownConfig} /> : <EmptyState title={t('physio.income_statement_page.no_expenses_in_this_period')} description={t('physio.income_statement_page.expense_categories_appear_here')} size="compact" />}
            </ChartCard>
          </div>
        </>
      ) : null}
      {view === 'sessions' && !loadFailed ? (
        <DataTable
          columns={[
            { key: 'date', header: t('physio.income_statement_page.date') },
            { key: 'description', header: t('physio.income_statement_page.description'), render: (row) => row.category ? `${row.description} · ${row.category}` : row.description },
            { key: 'credit', header: t('physio.income_statement_page.credit_income'), align: 'end', render: (row) => row.type === 'income' ? `+${row.amount}` : '—' },
            { key: 'debit', header: t('physio.income_statement_page.debit_expense'), align: 'end', render: (row) => row.type === 'expense' ? `-${row.amount}` : '—' },
          ]}
          rows={data?.transactions.rows ?? []}
          rowKey={(row) => row.id}
          loading={income.isLoading}
          empty={<EmptyState title={t('physio.income_statement_page.no_transactions_in_this_period')} description={t('physio.income_statement_page.change_the_period_filter_or_add_a')} />}
          pagination={data ? {
            page: data.transactions.prev_cursor ? 2 : 1,
            lastPage: data.transactions.next_cursor ? (data.transactions.prev_cursor ? 3 : 2) : (data.transactions.prev_cursor ? 2 : 1),
            onPage: (page) => {
              if (page === 1) setCursor(data.transactions.prev_cursor);
              else setCursor(data.transactions.next_cursor);
            },
          } : undefined}
        />
      ) : null}
      {view === 'accounting' ? <EmptyState title={t('physio.income_statement_page.transaction_entry_is_not_available_yet')} description={t('physio.income_statement_page.adding_editing_and_deleting_transactions')} /> : null}
    </Page>
  );
}
