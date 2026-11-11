import { useMemo, useState } from 'react';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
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
import { useQueuePanelExport } from '../../lib/api/queuePanelExport';
import { incomeBreakdownChart, incomeSeriesChart } from './analysisCharts';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { t } from '@/lib/i18n/t';

export function IncomeStatementPage() {
  usePageMeta({ title: t('physio.income_statement_page.income_statement') });
  const [view, setView] = useState('sessions');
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
          onChange={setView}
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
      {loadFailed && view !== 'accounting' ? <ErrorState onRetry={() => void income.refetch()} retrying={income.isFetching} /> : null}
      {view === 'analytics' && !loadFailed ? (
        <>
          <StatGrid>
            <StatCard loading={income.isPending} label={t('physio.income_statement_page.total_revenue')} value={data?.statement.revenue ?? '—'} tone="success" />
            <StatCard loading={income.isPending} label={t('physio.income_statement_page.total_expenses')} value={data?.statement.expenses ?? '—'} tone="warning" />
            <StatCard loading={income.isPending} label={t('physio.income_statement_page.net_profit')} value={data?.statement.profit ?? '—'} hint={t('physio.income_statement_page.value_margin', { value: data?.statement.marginPercent ?? 0 })} tone={(data?.statement.netProfit ?? 0) >= 0 ? 'success' : 'danger'} />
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
      {view === 'accounting' ? <EmptyState title={t('physio.income_statement_page.transaction_entry_is_not_available_yet')} description={t('physio.income_statement_page.adding_editing_and_deleting_transactions')} /> : null}
    </Page>
  );
}
