import { useMemo, useState, type ReactNode } from 'react';
import { ChartBarIcon, ChartPieIcon, CpuChipIcon } from '@heroicons/react/24/outline';
import { useQuery } from '@tanstack/react-query';
import type { ChartConfiguration } from 'chart.js';
import { ChartJs } from '../../components/charts/ChartJs';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { PageFrame } from '../../components/ui/PageFrame';
import { PaginationFooter } from '../../components/ui/PaginationFooter';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { customDateRangeCopy, customDateRangeIssue } from '../../lib/dates/customDateRange';
import { toast } from '../../lib/toast/toast';

type Summary = {
  request_count: number;
  success_count: number;
  failed_count: number;
  prompt_tokens: number;
  completion_tokens: number;
  total_tokens: number;
  therapist_count: number;
  request_trend: string;
  request_trend_up: boolean;
  token_trend: string;
  token_trend_up: boolean;
};
type Daily = { has_data: boolean; labels: string[]; prompt: number[]; completion: number[]; requests: number[] };
type Split = { has_data: boolean; donut_data: Array<{ label: string; value: number; color: string }> };
type RequestRow = {
  id: string;
  created_at: string;
  created_at_full: string;
  therapist_name: string;
  label_display: string;
  status: string;
  status_display: string;
  model: string;
  prompt_tokens: number;
  completion_tokens: number;
  total_tokens: number;
  duration_label: string;
};
type Payload = {
  data: {
    summary: Summary;
    charts: { daily_tokens: Daily; label_split: Split };
    requests: RequestRow[];
    has_any_requests: boolean;
    cache: { label: string };
    filters: { has_active_filters: boolean };
    period_label: string;
  };
  meta: { current_page: number; last_page: number; per_page: number; total: number };
};

const count = (value: number) => Number(value).toLocaleString('en-US');

function trendClass(up: boolean, label: string): string {
  if (up) return 'is-positive';
  if (label.startsWith('-')) return 'is-negative';
  return '';
}

function withAlpha(color: string, alpha: number): string {
  const match = /^#([0-9a-f]{6})$/i.exec(color);
  if (!match) return color;
  const value = Number.parseInt(match[1], 16);
  return `rgba(${(value >> 16) & 255}, ${(value >> 8) & 255}, ${value & 255}, ${alpha})`;
}

function themeColors() {
  const root = document.querySelector('.admin-ai-usage');
  const read = (name: string, fallback: string) => {
    const value = root ? getComputedStyle(root).getPropertyValue(name).trim() : '';
    return value || fallback;
  };
  return {
    primary: read('--admin-dash-primary', '#3e6ab3'),
    success: read('--admin-dash-success-accent', '#4caf93'),
    muted: read('--admin-dash-muted', '#6b7280'),
    border: read('--admin-dash-border', '#e5e7eb'),
  };
}

export function AiUsagePage() {
  usePageMeta({ title: 'AI Usage', breadcrumbs: [{ url: null, label: 'AI Usage' }] });
  const stylesReady = usePageStyles({ page: ['css/filament/Admin/Pages/ai-usage.css'], bundles: adminBundleStyles('AiUsage') });
  const [period, setPeriod] = useState('monthly');
  const [draftFrom, setDraftFrom] = useState('');
  const [draftTo, setDraftTo] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [label, setLabel] = useState('all');
  const [status, setStatus] = useState('all');
  const [page, setPage] = useState(1);

  const query = useQuery({
    queryKey: queryKeys.admin.aiUsage({ period, dateFrom, dateTo, label, status, page }),
    queryFn: async () => (await api.get<Payload>('/admin/ai-usage', {
      params: { period, date_from: dateFrom, date_to: dateTo, label, status, page },
    })).data,
  });

  const summary = query.data?.data.summary;
  const charts = query.data?.data.charts;
  const requests = query.data?.data.requests ?? [];
  const meta = query.data?.meta;
  const filtered = query.data?.data.filters.has_active_filters ?? (dateFrom !== '' || dateTo !== '' || label !== 'all' || status !== 'all' || period !== 'monthly');
  const datesBlank = draftFrom === '' && draftTo === '';
  const reducedMotion = typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const tokenChart = useMemo((): ChartConfiguration | null => {
    if (!stylesReady || !charts?.daily_tokens.has_data) return null;
    const theme = themeColors();
    return {
      type: 'line',
      data: {
        labels: charts.daily_tokens.labels,
        datasets: [
          { label: 'Input tokens', data: charts.daily_tokens.prompt, borderColor: theme.primary, backgroundColor: withAlpha(theme.primary, 0.12), fill: true, tension: 0.3, pointRadius: 3 },
          { label: 'Output tokens', data: charts.daily_tokens.completion, borderColor: theme.success, backgroundColor: withAlpha(theme.success, 0.1), fill: true, tension: 0.3, pointRadius: 3 },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: reducedMotion ? false : undefined,
        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 10, font: { size: 11 } } } },
        scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: theme.border } } },
      },
    };
  }, [charts, reducedMotion, stylesReady]);

  const requestChart = useMemo((): ChartConfiguration | null => {
    if (!stylesReady || !charts?.daily_tokens.has_data) return null;
    const theme = themeColors();
    return {
      type: 'bar',
      data: {
        labels: charts.daily_tokens.labels,
        datasets: [{ label: 'Requests', data: charts.daily_tokens.requests, backgroundColor: withAlpha(theme.primary, 0.72), hoverBackgroundColor: theme.primary, borderRadius: 6, maxBarThickness: 36 }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: reducedMotion ? false : undefined,
        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 10, font: { size: 11 } } } },
        scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: theme.border } } },
      },
    };
  }, [charts, reducedMotion, stylesReady]);

  const donutChart = useMemo((): ChartConfiguration | null => {
    if (!stylesReady || !charts?.label_split.has_data) return null;
    return {
      type: 'doughnut',
      data: {
        labels: charts.label_split.donut_data.map((segment) => segment.label),
        datasets: [{ data: charts.label_split.donut_data.map((segment) => segment.value), backgroundColor: charts.label_split.donut_data.map((segment) => segment.color), borderWidth: 0 }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: reducedMotion ? false : undefined,
        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 10, font: { size: 11 } } } },
      },
    };
  }, [charts, reducedMotion, stylesReady]);

  const choosePeriod = (next: string) => {
    setPeriod(next);
    setDraftFrom('');
    setDraftTo('');
    setDateFrom('');
    setDateTo('');
    setPage(1);
  };

  const applyDates = () => {
    const issue = customDateRangeIssue(draftFrom, draftTo);
    if (issue !== null) {
      toast({
        title: issue === 'incomplete' ? customDateRangeCopy.incompleteTitle : customDateRangeCopy.invertedTitle,
        body: issue === 'incomplete' ? customDateRangeCopy.incomplete : customDateRangeCopy.inverted,
        status: 'danger',
      });
      setDraftFrom('');
      setDraftTo('');
      return;
    }
    setDateFrom(draftFrom);
    setDateTo(draftTo);
    setPage(1);
  };

  return (
    <PageFrame>
      <div className="admin-ai-usage">
        <AdminPageHeader title="AI Usage - react" subtitle="OpenAI case-brief requests across all therapists — tokens, status, and spend over time." />
        <div className="admin-ai-usage__live-region" role="status" aria-live="polite" aria-atomic="true">
          {summary ? `AI usage updated for ${query.data?.data.period_label} period.` : ''}
        </div>

        <section className="admin-ai-usage__card admin-ai-usage__toolbar" aria-label="AI usage period filters">
          <div className="admin-ai-usage__toolbar-main">
            <div className="admin-ai-usage__filter-group">
              <span className="admin-ai-usage__filter-label" id="admin-ai-usage-period-label">Period</span>
              <div className="admin-ai-usage__period-pills" role="group" aria-labelledby="admin-ai-usage-period-label">
                {([['weekly', 'Weekly'], ['monthly', 'Monthly'], ['yearly', 'Yearly']] as const).map(([key, text]) => (
                  <button key={key} type="button" className={period === key && datesBlank ? 'is-active' : ''} onClick={() => choosePeriod(key)}>{text}</button>
                ))}
              </div>
            </div>
            <div className="admin-ai-usage__filter-group">
              <label className="admin-ai-usage__filter-label" htmlFor="admin-ai-usage-date-from">Custom date range</label>
              <div className="admin-ai-usage__date-range">
                <input type="date" id="admin-ai-usage-date-from" aria-label="From date" value={draftFrom} onChange={(event) => setDraftFrom(event.target.value)} />
                <span className="admin-ai-usage__date-separator" aria-hidden="true">to</span>
                <input type="date" id="admin-ai-usage-date-to" aria-label="To date" value={draftTo} onChange={(event) => setDraftTo(event.target.value)} />
                <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" disabled={draftFrom === '' || draftTo === ''} onClick={applyDates}><span className="pcd-btn__label">Apply</span></button>
                {dateFrom !== '' && dateTo !== '' && (
                  <button type="button" className="pcd-btn pcd-btn--ghost pcd-btn--section-edit" aria-label="Clear date range" onClick={() => { setDraftFrom(''); setDraftTo(''); setDateFrom(''); setDateTo(''); setPage(1); }}>
                    <span className="pcd-btn__label">Clear</span>
                  </button>
                )}
              </div>
            </div>
          </div>
          <div className="admin-ai-usage__toolbar-side">
            <PillGroup label="Request" labelId="admin-ai-usage-label-filter" value={label} options={[['all', 'All'], ['request_1', 'Clinical tools'], ['request_2', 'Clinic card']]} onChange={(value) => { setLabel(value); setPage(1); }} />
            <PillGroup label="Status" labelId="admin-ai-usage-status-filter" value={status} options={[['all', 'All'], ['success', 'Success'], ['failed', 'Failed']]} onChange={(value) => { setStatus(value); setPage(1); }} />
          </div>
        </section>

        <section aria-labelledby="admin-ai-usage-summary-heading">
          <div className="admin-ai-usage__section-head">
            <h2 id="admin-ai-usage-summary-heading" className="admin-ai-usage__section-title">Usage summary</h2>
            <p className="admin-ai-usage__cache-note">{query.data?.data.cache.label ?? ''}</p>
          </div>
          <div className={`admin-ai-usage__stats${query.isFetching ? ' admin-ai-usage__stats--loading' : ''}`}>
            <Stat label="Requests" value={summary?.request_count ?? 0} trend={summary?.request_trend ?? ''} trendClass={trendClass(Boolean(summary?.request_trend_up), summary?.request_trend ?? '')} />
            <Stat label="Total tokens" value={summary?.total_tokens ?? 0} trend={summary?.token_trend ?? ''} trendClass={trendClass(Boolean(summary?.token_trend_up), summary?.token_trend ?? '')} />
            <Stat label="Input tokens" value={summary?.prompt_tokens ?? 0} trend="Prompt / input" />
            <Stat label="Output tokens" value={summary?.completion_tokens ?? 0} trend="Completion / output" />
            <Stat label="Successful" value={summary?.success_count ?? 0} trend={`${count(summary?.failed_count ?? 0)} failed`} />
            <Stat label="Therapists" value={summary?.therapist_count ?? 0} trend="With at least one request" />
          </div>
        </section>

        <section aria-labelledby="admin-ai-usage-charts-heading">
          <h2 id="admin-ai-usage-charts-heading" className="admin-ai-usage__section-title">Token trends</h2>
          <div className="admin-ai-usage__charts">
            <ChartCard title="Tokens over time" label="Input and output tokens over selected period">
              {!query.isSuccess ? <p className="admin-ai-usage__stat-trend">Loading chart…</p> : tokenChart ? <ChartJs id="admin-ai-usage-daily-tokens" config={tokenChart} role="img" aria-label="Line chart of input and output tokens" /> : (
                <EmptyState title={filtered ? 'No tokens in this period' : 'No token history yet'} description={filtered ? 'Try a wider date range or clear the request filters.' : 'Charts appear after the first case brief generate.'} icon={ChartBarIcon} size="compact" />
              )}
            </ChartCard>
            <article className="admin-ai-usage__card admin-ai-usage__chart-card admin-ai-usage__chart-card--donut" aria-label="Token split by request type">
              <h3 className="admin-ai-usage__chart-title">By request</h3>
              <div className="admin-ai-usage__chart-canvas-wrap admin-ai-usage__chart-canvas-wrap--donut">
                {!query.isSuccess ? <p className="admin-ai-usage__stat-trend">Loading chart…</p> : donutChart ? <ChartJs id="admin-ai-usage-label-split" config={donutChart} role="img" aria-label="Donut chart of tokens by request type" /> : (
                  <EmptyState title={filtered ? 'No requests in this period' : 'No request split yet'} description={filtered ? 'Clear filters to see the clinical tools vs clinic card split.' : 'Each generate stores two OpenAI requests.'} icon={ChartPieIcon} size="compact" />
                )}
              </div>
            </article>
            <ChartCard title="Requests over time" label="Request count over selected period">
              {!query.isSuccess ? <p className="admin-ai-usage__stat-trend">Loading chart…</p> : requestChart ? <ChartJs id="admin-ai-usage-daily-requests" config={requestChart} role="img" aria-label="Bar chart of request counts" /> : (
                <EmptyState title={filtered ? 'No requests in this period' : 'No request history yet'} description={filtered ? 'Try a wider date range or clear the request filters.' : 'Bars appear after the first case brief generate.'} icon={ChartBarIcon} size="compact" />
              )}
            </ChartCard>
          </div>
        </section>

        <section className="admin-ai-usage__card admin-ai-usage__table-section tl-loading-table-anchor" aria-labelledby="admin-ai-usage-table-heading">
          <TableOverlay show={query.isFetching} />
          <div className="admin-ai-usage__section-head">
            <h2 id="admin-ai-usage-table-heading" className="admin-ai-usage__section-title">Requests</h2>
            <p className="admin-ai-usage__cache-note">{meta ? `${count(meta.total)} ${meta.total === 1 ? 'request' : 'requests'}` : ''}</p>
          </div>
          {query.isSuccess && requests.length === 0 ? (
            <EmptyState
              title={query.data.data.has_any_requests ? 'No requests in this period' : 'No AI requests yet'}
              description={query.data.data.has_any_requests ? 'Try a wider date range or clear the request filters.' : 'Case brief OpenAI calls will appear here after a generate.'}
              icon={CpuChipIcon}
              size="compact"
            />
          ) : (
            <div className="admin-ai-usage__table-wrap" role="region" aria-label="AI request log" tabIndex={0}>
              <table className="admin-ai-usage__table">
                <caption className="admin-ai-usage__sr-only">OpenAI case-brief requests, newest first. Clinical payloads are not shown.</caption>
                <thead>
                  <tr>
                    <th scope="col">When</th>
                    <th scope="col">Therapist</th>
                    <th scope="col">Request</th>
                    <th scope="col">Status</th>
                    <th scope="col">Model</th>
                    <th scope="col">Input</th>
                    <th scope="col">Output</th>
                    <th scope="col">Total</th>
                    <th scope="col">Duration</th>
                  </tr>
                </thead>
                <tbody>
                  {requests.map((row) => (
                    <tr key={row.id}>
                      <td><time dateTime={row.created_at_full} title={row.created_at_full}>{row.created_at}</time></td>
                      <td>{row.therapist_name}</td>
                      <td>{row.label_display}</td>
                      <td><span className={`admin-ai-usage__badge ${row.status === 'success' ? 'admin-ai-usage__badge--success' : 'admin-ai-usage__badge--danger'}`}>{row.status_display}</span></td>
                      <td>{row.model}</td>
                      <td>{count(row.prompt_tokens)}</td>
                      <td>{count(row.completion_tokens)}</td>
                      <td>{count(row.total_tokens)}</td>
                      <td>{row.duration_label}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          {meta && (
            <div className="admin-ai-usage__pagination">
              <PaginationFooter total={meta.total} perPage={meta.per_page} currentPage={meta.current_page} hasPrev={meta.current_page > 1} hasMore={meta.current_page < meta.last_page} onPrev={() => setPage((current) => Math.max(1, current - 1))} onNext={() => setPage((current) => current + 1)} label="requests" busy={query.isFetching} />
            </div>
          )}
        </section>
      </div>
    </PageFrame>
  );
}

function Stat({ label, value, trend, trendClass = '' }: { label: string; value: number; trend: string; trendClass?: string }) {
  return (
    <article className="admin-ai-usage__stat" aria-label={`${label} in period: ${value}`}>
      <span className="admin-ai-usage__stat-label">{label}</span>
      <span className="admin-ai-usage__stat-value">{count(value)}</span>
      <span className={`admin-ai-usage__stat-trend ${trendClass}`}>{trend}</span>
    </article>
  );
}

function PillGroup({ label, labelId, value, options, onChange }: { label: string; labelId: string; value: string; options: Array<[string, string]>; onChange: (value: string) => void }) {
  return (
    <div className="admin-ai-usage__filter-group">
      <span className="admin-ai-usage__filter-label" id={labelId}>{label}</span>
      <div className="admin-ai-usage__period-pills" role="group" aria-labelledby={labelId}>
        {options.map(([key, text]) => (
          <button key={key} type="button" className={value === key ? 'is-active' : ''} onClick={() => onChange(key)}>{text}</button>
        ))}
      </div>
    </div>
  );
}

function ChartCard({ title, label, children }: { title: string; label: string; children: ReactNode }) {
  return (
    <article className="admin-ai-usage__card admin-ai-usage__chart-card" aria-label={label}>
      <h3 className="admin-ai-usage__chart-title">{title}</h3>
      <div className="admin-ai-usage__chart-canvas-wrap">{children}</div>
    </article>
  );
}
