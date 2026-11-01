import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { FunnelIcon } from '@heroicons/react/24/outline';
import { ChartJs } from '../../components/charts/ChartJs';
import { BusyButton } from '../../components/loading/BusyButton';
import { EmptyState } from '../../components/ui/EmptyState';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { physioBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import { incomeBreakdownChart, incomeSeriesChart } from './analysisCharts';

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

type IncomePayload = {
  period: string;
  date_from: string;
  date_to: string;
  period_label: string;
  currency: string;
  symbol: string;
  statement: Statement;
  transactions: {
    total: number;
    next_cursor: string | null;
    prev_cursor: string | null;
    rows: { id: string; type: string; description: string; category: string | null; date: string; amount: string }[];
  };
};

const PERIODS = [
  ['weekly', 'Weekly'],
  ['monthly', 'Monthly'],
  ['yearly', 'This year'],
] as const;

const PALETTE = ['#1a6b9e', '#155a7f', '#f59e0b', '#e07b54', '#8b5cf6', '#ec4899', '#14b8a6', '#6366f1', '#f97316', '#84cc16'];

export function IncomeStatementPage() {
  usePageStyles({
    page: ['css/filament/Physio/Pages/income-statement.css'],
    bundles: physioBundleStyles('IncomeStatement'),
  });
  const queryClient = useQueryClient();
  const [view, setView] = useState<'sessions' | 'accounting' | 'analytics'>('sessions');
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [period, setPeriod] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [appliedFrom, setAppliedFrom] = useState('');
  const [appliedTo, setAppliedTo] = useState('');
  const [cursor, setCursor] = useState<string | null>(null);
  const [exporting, setExporting] = useState(false);

  const filters = { period, dateFrom: appliedFrom, dateTo: appliedTo, cursor: cursor ?? '' };
  const income = useQuery({
    queryKey: queryKeys.physio.income(filters),
    queryFn: async () => (await api.get<IncomePayload>('/physio/income-statement', {
      params: {
        period: period || undefined,
        dateFrom: appliedFrom || undefined,
        dateTo: appliedTo || undefined,
        cursor: cursor || undefined,
      },
    })).data,
  });
  const data = income.data;
  const activePeriod = data?.period ?? 'monthly';
  const custom = appliedFrom !== '' && appliedTo !== '';
  const summary = custom ? 'Custom range' : (PERIODS.find(([key]) => key === activePeriod)?.[1] ?? 'Monthly');
  const profitable = (data?.statement.netProfit ?? 0) >= 0;
  const hasSeries = (data?.statement.series ?? []).some((row) => row.income + row.expense > 0);
  const seriesConfig = useMemo(
    () => (data && hasSeries ? incomeSeriesChart(data.statement.series) : null),
    [data, hasSeries],
  );
  const breakdown = data?.statement.expenseBreakdown ?? [];
  const donutConfig = useMemo(
    () => (breakdown.length > 0 ? incomeBreakdownChart(breakdown) : null),
    [breakdown],
  );

  const remember = useMutation({
    mutationFn: async (next: string) => api.post('/physio/ui-prefs/period', { period: next }),
  });
  const saveCurrency = useMutation({
    mutationFn: async (currency: string) => api.put('/physio/income-statement/currency', { currency }),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['physio', 'income'] }),
  });

  const choosePeriod = (next: string) => {
    setPeriod(next);
    setDateFrom('');
    setDateTo('');
    setAppliedFrom('');
    setAppliedTo('');
    setCursor(null);
    remember.mutate(next);
  };

  const applyDates = () => {
    setAppliedFrom(dateFrom);
    setAppliedTo(dateTo);
    setCursor(null);
    setFiltersOpen(false);
  };

  const exportPdf = async () => {
    setExporting(true);
    try {
      const response = await axios.post('/physio-dashboard/exports/income-statement', {
        period: activePeriod,
        date_from: appliedFrom,
        date_to: appliedTo,
        currency: data?.currency ?? 'USD',
      }, {
        withCredentials: true,
        withXSRFToken: true,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      toast({ title: response.data.title ?? 'Export queued', body: response.data.body, status: 'info' });
    } catch {
      toast({ title: 'Export failed', body: 'The income statement could not be queued.', status: 'danger' });
    } finally {
      setExporting(false);
    }
  };

  return (
    <div className="is-page">
      <header className="is-page__header">
        <div>
          <h1 className="is-page__title">Income Statement</h1>
          <p className="is-page__subtitle">Track income, expenses, and profitability over time.</p>
        </div>
        <div className="is-page__header-actions">
          <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-sky pcd-btn--section-edit" onClick={() => void exportPdf()} disabled={exporting}>
            <BusyButton idleLabel="Export PDF" busyLabel="Queuing…" busy={exporting} />
          </button>
        </div>
      </header>

      <div className="is-view-bar">
        <nav className="is-view-tabs" role="tablist" aria-label="Income statement sections">
          {(['sessions', 'accounting', 'analytics'] as const).map((tab) => (
            <button
              key={tab}
              type="button"
              role="tab"
              className={`is-view-tab${view === tab ? ' is-active' : ''}`}
              aria-selected={view === tab}
              onClick={() => setView(tab)}
            >
              {tab === 'sessions' ? 'Sessions' : tab === 'accounting' ? 'Accounting' : 'Analytics'}
            </button>
          ))}
        </nav>
        <div className="is-view-bar__filters" role="group" aria-label="Statement filters">
          <div className="is-filter-dropdown">
            <button
              type="button"
              className={`is-filter-btn${custom ? ' is-filter-btn--active' : ''}`}
              aria-label="Period, date range, and currency"
              aria-expanded={filtersOpen}
              onClick={() => setFiltersOpen((open) => !open)}
            >
              <FunnelIcon className="is-filter-btn__icon" aria-hidden="true" />
              <span className="is-filter-btn__label">{summary}</span>
            </button>
            {filtersOpen && (
              <div className="is-filters-popover">
                <label className="is-filters-popover__label" htmlFor="is-period-filter">Period</label>
                <select
                  id="is-period-filter"
                  className="is-filters-popover__select"
                  aria-label="Filter by period"
                  value={custom ? '' : activePeriod}
                  onChange={(event) => choosePeriod(event.target.value)}
                >
                  {PERIODS.map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                </select>
                <label className="is-filters-popover__label" htmlFor="is-date-from">Date range</label>
                <div className="is-filters-popover__dates">
                  <input id="is-date-from" type="date" aria-label="From date" value={dateFrom} onChange={(event) => setDateFrom(event.target.value)} />
                  <span className="is-filters-popover__sep">to</span>
                  <input id="is-date-to" type="date" aria-label="To date" value={dateTo} onChange={(event) => setDateTo(event.target.value)} />
                </div>
                <span className="is-filters-popover__label" id="is-currency-label">Currency</span>
                <div className="is-currency-pills is-currency-pills--popover" role="group" aria-labelledby="is-currency-label">
                  <button type="button" className={data?.currency === 'USD' ? 'is-active' : ''} onClick={() => saveCurrency.mutate('USD')}>USD ($)</button>
                  <button type="button" className={data?.currency === 'LBP' ? 'is-active' : ''} onClick={() => saveCurrency.mutate('LBP')}>LBP (L.L.)</button>
                </div>
                <div className="is-filters-popover__actions">
                  <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit pcd-btn--compact" disabled={dateFrom === '' || dateTo === ''} onClick={applyDates}>
                    <BusyButton idleLabel="Apply" busyLabel="Applying…" busy={income.isFetching} />
                  </button>
                  {custom && (
                    <button type="button" className="pcd-btn pcd-btn--ghost pcd-btn--section-edit pcd-btn--compact" aria-label="Clear date range" onClick={() => { setDateFrom(''); setDateTo(''); setAppliedFrom(''); setAppliedTo(''); setCursor(null); }}>
                      <span className="pcd-btn__label">Clear</span>
                    </button>
                  )}
                </div>
              </div>
            )}
          </div>
        </div>
      </div>

      {view === 'analytics' && (
        <section className="is-view-panel" role="tabpanel" aria-label="Analytics">
          <div className="is-stat-grid">
            <div className="is-stat-card is-stat-card--revenue">
              <div><p className="is-stat-label">Total Revenue</p><p className="is-stat-value">{data?.statement.revenue ?? '—'}</p></div>
            </div>
            <div className="is-stat-card is-stat-card--expense">
              <div><p className="is-stat-label">Total Expenses</p><p className="is-stat-value">{data?.statement.expenses ?? '—'}</p></div>
            </div>
            <div className={`is-stat-card ${profitable ? 'is-stat-card--profit' : 'is-stat-card--loss'}`}>
              <div>
                <p className="is-stat-label">Net Profit</p>
                <p className={`is-stat-value ${profitable ? 'is-stat-value--positive' : 'is-stat-value--negative'}`}>{data?.statement.profit ?? '—'}</p>
              </div>
            </div>
          </div>
          <div className="is-two-col">
            <div className="is-card">
              <span className="is-card-eyebrow">Trend</span>
              <h2 className="is-card-title">Revenue vs Expenses</h2>
              <div className="is-legend">
                <span className="is-legend-swatch bg-[#155a7f]" /> Revenue
                &nbsp;·&nbsp;
                <span className="is-legend-swatch bg-[#e07b54]" /> Expenses
              </div>
              {seriesConfig ? (
                <div className="is-chart-series-wrap"><ChartJs config={seriesConfig} /></div>
              ) : (
                <div className="is-chart-empty is-chart-series-wrap">
                  <EmptyState title="No transactions in this period" description="Add income or expense entries to see the trend." size="compact" />
                </div>
              )}
            </div>
            <div className="is-card">
              <h2 className="is-card-title">Expense breakdown</h2>
              {donutConfig ? (
                <div className="is-chart-donut-wrap">
                  <div className="is-chart-donut-canvas"><ChartJs config={donutConfig} /></div>
                  <div className="is-donut-legend">
                    {breakdown.map((row, index) => (
                      <div className="is-donut-legend-item" key={row.category}>
                        <span className="is-donut-legend-swatch" style={{ background: PALETTE[index % PALETTE.length] }} />
                        <span className="is-donut-legend-name">{row.category}</span>
                      </div>
                    ))}
                  </div>
                </div>
              ) : (
                <EmptyState title="No expenses in this period" description="Expense categories appear here." size="compact" />
              )}
            </div>
          </div>
        </section>
      )}

      {view === 'sessions' && (
        <section className="is-view-panel" role="tabpanel" aria-label="Sessions">
          <div className="is-card is-table-card">
            <div className="is-table-header">
              <div>
                <h2 className="is-card-title">Transactions</h2>
                <p className="sub mt-1">{data?.period_label}</p>
              </div>
            </div>
            {data && data.transactions.rows.length === 0 ? (
              <EmptyState title="No transactions in this period." description="Add a transaction from the Manage tab or change the period filter." />
            ) : (
              <>
                <p className="is-table-scroll-hint">Swipe horizontally to see all columns</p>
                <div className="is-table-scroll">
                  <table className="is-table" aria-label="Transactions">
                    <thead>
                      <tr>
                        <th>Date</th>
                        <th>Description</th>
                        <th>Credit (Income)</th>
                        <th>Debit (Expense)</th>
                      </tr>
                    </thead>
                    <tbody>
                      {data?.transactions.rows.map((row) => (
                        <tr key={row.id}>
                          <td data-label="Date">{row.date}</td>
                          <td data-label="Description">
                            <span>{row.description}</span>
                            {row.category && <><br /><span className="is-table-category-sub">{row.category}</span></>}
                          </td>
                          <td data-label="Credit">{row.type === 'income' ? <span className="is-amount-credit">+{row.amount}</span> : <span className="is-amount-null">—</span>}</td>
                          <td data-label="Debit">{row.type === 'expense' ? <span className="is-amount-debit">-{row.amount}</span> : <span className="is-amount-null">—</span>}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                <div className="is-pagination-wrap">
                  <button type="button" className="pcd-btn pcd-btn--ghost pcd-btn--compact" disabled={!data?.transactions.prev_cursor} onClick={() => setCursor(data?.transactions.prev_cursor ?? null)}>Previous</button>
                  <button type="button" className="pcd-btn pcd-btn--ghost pcd-btn--compact" disabled={!data?.transactions.next_cursor} onClick={() => setCursor(data?.transactions.next_cursor ?? null)}>Next</button>
                </div>
              </>
            )}
          </div>
        </section>
      )}

      {view === 'accounting' && (
        <section className="is-view-panel" role="tabpanel" aria-label="Accounting">
          <EmptyState
            title="Quick entry stays on the current income page"
            description="Create, edit, and delete transactions from the Filament income statement while this preview is in use."
          />
        </section>
      )}
    </div>
  );
}
