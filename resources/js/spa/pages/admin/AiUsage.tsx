import { useMemo, useState } from 'react';
import { ChartBarIcon, ChartPieIcon, CpuChipIcon } from '@heroicons/react/24/outline';
import { useQuery } from '@tanstack/react-query';
import type { ChartConfiguration } from 'chart.js';
import { ChartJs } from '../../components/charts/ChartJs';
import { Field } from '../../components/form/Field';
import { FilterSelect } from '../../components/form/FilterSelect';
import { Input } from '../../components/form/Input';
import { PeriodPicker } from '../../components/form/PeriodPicker';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { Card } from '../../components/ui/Card';
import { ChartCard } from '../../components/ui/ChartCard';
import { DataTable, type DataTableColumn } from '../../components/ui/DataTable';
import { EmptyState } from '../../components/ui/EmptyState';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { Pagination } from '../../components/ui/Pagination';
import { StatCard, StatGrid } from '../../components/ui/StatCard';
import { Toolbar } from '../../components/ui/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { customDateRangeCopy, customDateRangeIssue } from '../../lib/dates/customDateRange';
import { usePageMeta } from '../../lib/shell/pageMeta';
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

function trendTone(up: boolean, label: string): 'success' | 'danger' | 'neutral' {
  if (up) return 'success';
  if (label.startsWith('-')) return 'danger';
  return 'neutral';
}

function withAlpha(color: string, alpha: number): string {
  const match = /^#([0-9a-f]{6})$/i.exec(color);
  if (!match) return color;
  const value = Number.parseInt(match[1], 16);
  return `rgba(${(value >> 16) & 255}, ${(value >> 8) & 255}, ${value & 255}, ${alpha})`;
}

const THEME = {
  primary: '#3e6ab3',
  success: '#4caf93',
  border: '#e5e7eb',
};

export function AiUsagePage() {
  usePageMeta({ title: 'AI Usage', breadcrumbs: [{ url: null, label: 'AI Usage' }] });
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
  const periodValue = dateFrom !== '' && dateTo !== '' ? 'custom' : period;
  const reducedMotion = typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const tokenChart = useMemo((): ChartConfiguration | null => {
    if (!charts?.daily_tokens.has_data) return null;
    return {
      type: 'line',
      data: {
        labels: charts.daily_tokens.labels,
        datasets: [
          { label: 'Input tokens', data: charts.daily_tokens.prompt, borderColor: THEME.primary, backgroundColor: withAlpha(THEME.primary, 0.12), fill: true, tension: 0.3, pointRadius: 3 },
          { label: 'Output tokens', data: charts.daily_tokens.completion, borderColor: THEME.success, backgroundColor: withAlpha(THEME.success, 0.1), fill: true, tension: 0.3, pointRadius: 3 },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: reducedMotion ? false : undefined,
        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 10, font: { size: 11 } } } },
        scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: THEME.border } } },
      },
    };
  }, [charts, reducedMotion]);

  const requestChart = useMemo((): ChartConfiguration | null => {
    if (!charts?.daily_tokens.has_data) return null;
    return {
      type: 'bar',
      data: {
        labels: charts.daily_tokens.labels,
        datasets: [{ label: 'Requests', data: charts.daily_tokens.requests, backgroundColor: withAlpha(THEME.primary, 0.72), hoverBackgroundColor: THEME.primary, borderRadius: 6, maxBarThickness: 36 }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: reducedMotion ? false : undefined,
        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 10, font: { size: 11 } } } },
        scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: THEME.border } } },
      },
    };
  }, [charts, reducedMotion]);

  const donutChart = useMemo((): ChartConfiguration | null => {
    if (!charts?.label_split.has_data) return null;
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
  }, [charts, reducedMotion]);

  const choosePeriod = (next: string) => {
    if (next === 'custom') {
      setPeriod('custom');
      return;
    }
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

  const columns: DataTableColumn<RequestRow>[] = [
    {
      key: 'when',
      header: 'When',
      render: (row) => <time dateTime={row.created_at_full} title={row.created_at_full}>{row.created_at}</time>,
    },
    { key: 'therapist', header: 'Therapist', render: (row) => row.therapist_name },
    { key: 'request', header: 'Request', render: (row) => row.label_display },
    {
      key: 'status',
      header: 'Status',
      render: (row) => <Badge tone={row.status === 'success' ? 'success' : 'danger'}>{row.status_display}</Badge>,
    },
    { key: 'model', header: 'Model' },
    { key: 'input', header: 'Input', render: (row) => count(row.prompt_tokens) },
    { key: 'output', header: 'Output', render: (row) => count(row.completion_tokens) },
    { key: 'total', header: 'Total', render: (row) => count(row.total_tokens) },
    { key: 'duration', header: 'Duration', render: (row) => row.duration_label },
  ];

  return (
    <Page>
      <PageHeader title="AI Usage" subtitle="OpenAI case-brief requests across all therapists — tokens, status, and spend over time." />

      <p className="sr-only" role="status" aria-live="polite" aria-atomic="true">
        {summary ? `AI usage updated for ${query.data?.data.period_label} period.` : ''}
      </p>

      <Card title="Filters" subtitle={query.data?.data.cache.label}>
        <div className="flex flex-col gap-4">
          <PeriodPicker
            value={periodValue}
            onChange={choosePeriod}
            custom={(
              <div className="flex flex-wrap items-end gap-3">
                <Field id="aiu-from" label="From">
                  <Input id="aiu-from" type="date" aria-label="From date" value={draftFrom} onChange={(event) => setDraftFrom(event.target.value)} />
                </Field>
                <Field id="aiu-to" label="To">
                  <Input id="aiu-to" type="date" aria-label="To date" value={draftTo} onChange={(event) => setDraftTo(event.target.value)} />
                </Field>
                <Button type="button" variant="secondary" disabled={draftFrom === '' || draftTo === ''} onClick={applyDates}>Apply</Button>
                {dateFrom !== '' && dateTo !== '' ? (
                  <Button type="button" variant="secondary" aria-label="Clear date range" onClick={() => { setDraftFrom(''); setDraftTo(''); setDateFrom(''); setDateTo(''); setPage(1); choosePeriod('monthly'); }}>Clear</Button>
                ) : null}
              </div>
            )}
          />
          <Toolbar
            filters={
              <>
                <FilterSelect
                  label="Request"
                  value={label}
                  options={[
                    { value: 'all', label: 'All' },
                    { value: 'request_1', label: 'Clinical tools' },
                    { value: 'request_2', label: 'Clinic card' },
                  ]}
                  onChange={(value) => { setLabel(value); setPage(1); }}
                />
                <FilterSelect
                  label="Status"
                  value={status}
                  options={[
                    { value: 'all', label: 'All' },
                    { value: 'success', label: 'Success' },
                    { value: 'failed', label: 'Failed' },
                  ]}
                  onChange={(value) => { setStatus(value); setPage(1); }}
                />
              </>
            }
          />
        </div>
      </Card>

      <div className="flex flex-col gap-2">
        <h2>Usage summary</h2>
        <StatGrid>
          <StatCard label="Requests" value={count(summary?.request_count ?? 0)} delta={summary?.request_trend ?? ''} tone={trendTone(Boolean(summary?.request_trend_up), summary?.request_trend ?? '')} loading={query.isFetching && !summary} />
          <StatCard label="Total tokens" value={count(summary?.total_tokens ?? 0)} delta={summary?.token_trend ?? ''} tone={trendTone(Boolean(summary?.token_trend_up), summary?.token_trend ?? '')} loading={query.isFetching && !summary} />
          <StatCard label="Input tokens" value={count(summary?.prompt_tokens ?? 0)} delta="Prompt / input" loading={query.isFetching && !summary} />
          <StatCard label="Output tokens" value={count(summary?.completion_tokens ?? 0)} delta="Completion / output" loading={query.isFetching && !summary} />
          <StatCard label="Successful" value={count(summary?.success_count ?? 0)} delta={`${count(summary?.failed_count ?? 0)} failed`} loading={query.isFetching && !summary} />
          <StatCard label="Therapists" value={count(summary?.therapist_count ?? 0)} delta="With at least one request" loading={query.isFetching && !summary} />
        </StatGrid>
      </div>

      <div className="flex flex-col gap-3">
        <h2>Token trends</h2>
        <div className="grid gap-4 lg:grid-cols-3">
          <ChartCard title="Tokens over time">
            {!query.isSuccess ? <p>Loading chart…</p> : tokenChart ? <ChartJs id="aiu-daily-tokens" config={tokenChart} role="img" aria-label="Line chart of input and output tokens" /> : (
              <EmptyState title={filtered ? 'No tokens in this period' : 'No token history yet'} description={filtered ? 'Try a wider date range or clear the request filters.' : 'Charts appear after the first case brief generate.'} icon={ChartBarIcon} />
            )}
          </ChartCard>
          <ChartCard title="By request">
            {!query.isSuccess ? <p>Loading chart…</p> : donutChart ? <ChartJs id="aiu-label-split" config={donutChart} role="img" aria-label="Donut chart of tokens by request type" /> : (
              <EmptyState title={filtered ? 'No requests in this period' : 'No request split yet'} description={filtered ? 'Clear filters to see the clinical tools vs clinic card split.' : 'Each generate stores two OpenAI requests.'} icon={ChartPieIcon} />
            )}
          </ChartCard>
          <ChartCard title="Requests over time">
            {!query.isSuccess ? <p>Loading chart…</p> : requestChart ? <ChartJs id="aiu-daily-requests" config={requestChart} role="img" aria-label="Bar chart of request counts" /> : (
              <EmptyState title={filtered ? 'No requests in this period' : 'No request history yet'} description={filtered ? 'Try a wider date range or clear the request filters.' : 'Bars appear after the first case brief generate.'} icon={ChartBarIcon} />
            )}
          </ChartCard>
        </div>
      </div>

      <div className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2>Requests</h2>
          <p>{meta ? `${count(meta.total)} ${meta.total === 1 ? 'request' : 'requests'}` : ''}</p>
        </div>
        <DataTable
          columns={columns}
          rows={requests}
          rowKey={(row) => row.id}
          loading={query.isFetching}
          empty={
            <EmptyState
              title={query.data?.data.has_any_requests ? 'No requests in this period' : 'No AI requests yet'}
              description={query.data?.data.has_any_requests ? 'Try a wider date range or clear the request filters.' : 'Case brief OpenAI calls will appear here after a generate.'}
              icon={CpuChipIcon}
            />
          }
        />
        {meta ? (
          <Pagination
            variant="footer"
            total={meta.total}
            perPage={meta.per_page}
            currentPage={meta.current_page}
            hasPrev={meta.current_page > 1}
            hasMore={meta.current_page < meta.last_page}
            onPrev={() => setPage((current) => Math.max(1, current - 1))}
            onNext={() => setPage((current) => current + 1)}
            label="requests"
            busy={query.isFetching}
          />
        ) : null}
      </div>
    </Page>
  );
}
