import { useMemo, useState } from 'react';
import { ChartColumnIcon, ChartPieIcon, CpuIcon } from '@/components/common/icons';
import { useQuery } from '@tanstack/react-query';
import type { ChartConfiguration } from 'chart.js';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { PeriodPicker } from '@/components/common/PeriodPicker';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ChartCard } from '@/components/common/ChartCard';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import type { NumberedPageMeta } from '../../lib/api/types';
import { customDateRangeCopy, customDateRangeIssue } from '../../lib/dates/customDateRange';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { cssVar, withHexAlpha } from '../../lib/theme/cssVar';
import { toast } from '../../lib/toast/toast';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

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
  meta: NumberedPageMeta;
};

const count = (value: number) => Number(value).toLocaleString('en-US');

function trendTone(up: boolean, label: string): 'success' | 'danger' | 'neutral' {
  if (up) return 'success';
  if (label.startsWith('-')) return 'danger';
  return 'neutral';
}

function chartTheme() {
  return {
    primary: cssVar('--chart-panel-primary'),
    success: cssVar('--chart-panel-success'),
    border: cssVar('--chart-border'),
  };
}

export function AiUsagePage() {
  usePageMeta({ title: t('admin.ai_usage.ai_usage'), breadcrumbs: [{ url: null, label: t('admin.ai_usage.ai_usage') }] });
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
    const theme = chartTheme();
    return {
      type: 'line',
      data: {
        labels: charts.daily_tokens.labels,
        datasets: [
          { label: t('admin.ai_usage.input_tokens'), data: charts.daily_tokens.prompt, borderColor: theme.primary, backgroundColor: withHexAlpha(theme.primary, 0.12), fill: true, tension: 0.3, pointRadius: 3 },
          { label: t('admin.ai_usage.output_tokens'), data: charts.daily_tokens.completion, borderColor: theme.success, backgroundColor: withHexAlpha(theme.success, 0.1), fill: true, tension: 0.3, pointRadius: 3 },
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
  }, [charts, reducedMotion]);

  const requestChart = useMemo((): ChartConfiguration | null => {
    if (!charts?.daily_tokens.has_data) return null;
    const theme = chartTheme();
    return {
      type: 'bar',
      data: {
        labels: charts.daily_tokens.labels,
        datasets: [{ label: t('admin.ai_usage.requests'), data: charts.daily_tokens.requests, backgroundColor: withHexAlpha(theme.primary, 0.72), hoverBackgroundColor: theme.primary, borderRadius: 6, maxBarThickness: 36 }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: reducedMotion ? false : undefined,
        plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, padding: 10, font: { size: 11 } } } },
        scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: theme.border } } },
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
      header: t('admin.ai_usage.when'),
      render: (row) => <time dateTime={row.created_at_full} title={row.created_at_full}>{row.created_at}</time>,
    },
    { key: 'therapist', header: t('admin.ai_usage.therapist'), render: (row) => row.therapist_name },
    { key: 'request', header: t('admin.ai_usage.request'), render: (row) => row.label_display },
    {
      key: 'status',
      header: t('admin.ai_usage.status'),
      render: (row) => <Badge tone={row.status === 'success' ? 'success' : 'danger'}>{row.status_display}</Badge>,
    },
    { key: 'model', header: t('admin.ai_usage.model') },
    { key: 'input', header: t('admin.ai_usage.input'), render: (row) => count(row.prompt_tokens) },
    { key: 'output', header: t('admin.ai_usage.output'), render: (row) => count(row.completion_tokens) },
    { key: 'total', header: t('admin.ai_usage.total'), render: (row) => count(row.total_tokens) },
    { key: 'duration', header: t('admin.ai_usage.duration'), render: (row) => row.duration_label },
  ];

  return (
    <Page>
      <PageHeader title={t('admin.ai_usage.ai_usage')} subtitle={t('admin.ai_usage.open_ai_case_brief_requests_across_all_therapists')} />

      <p className="sr-only" role="status" aria-live="polite" aria-atomic="true">
        {summary ? t('admin.ai_usage.ai_usage_updated_for_period_label_period', { period_label: query.data?.data.period_label ?? '' }) : ''}
      </p>

      <Card title={t('admin.ai_usage.filters')} subtitle={query.data?.data.cache.label}>
        <div className="flex flex-col gap-4">
          <PeriodPicker
            value={periodValue}
            onChange={choosePeriod}
            custom={(
              <div className="flex flex-wrap items-end gap-3">
                <Field id="aiu-from" label={t('admin.ai_usage.from')}>
                  <DatePicker id="aiu-from" aria-label={t('admin.ai_usage.from_date')} value={draftFrom} onChange={(value) => setDraftFrom(value)} />
                </Field>
                <Field id="aiu-to" label={t('admin.ai_usage.to')}>
                  <DatePicker id="aiu-to" aria-label={t('admin.ai_usage.to_date')} value={draftTo} onChange={(value) => setDraftTo(value)} />
                </Field>
                <Button type="button" variant="secondary" disabled={draftFrom === '' || draftTo === ''} onClick={applyDates}>{t('admin.ai_usage.apply')}</Button>
                {dateFrom !== '' && dateTo !== '' ? (
                  <Button type="button" variant="secondary" aria-label={t('admin.ai_usage.clear_date_range')} onClick={() => { setDraftFrom(''); setDraftTo(''); setDateFrom(''); setDateTo(''); setPage(1); choosePeriod('monthly'); }}>{t('admin.ai_usage.clear')}</Button>
                ) : null}
              </div>
            )}
          />
          <Toolbar
            filters={
              <>
                <FilterSelect
                  label={t('admin.ai_usage.request')}
                  value={label}
                  options={[
                    { value: 'all', label: t('admin.ai_usage.all') },
                    { value: 'request_1', label: t('admin.ai_usage.clinical_tools') },
                    { value: 'request_2', label: t('admin.ai_usage.clinic_card') },
                  ]}
                  onChange={(value) => { setLabel(value); setPage(1); }}
                />
                <FilterSelect
                  label={t('admin.ai_usage.status')}
                  value={status}
                  options={[
                    { value: 'all', label: t('admin.ai_usage.all') },
                    { value: 'success', label: t('admin.ai_usage.success') },
                    { value: 'failed', label: t('admin.ai_usage.failed') },
                  ]}
                  onChange={(value) => { setStatus(value); setPage(1); }}
                />
              </>
            }
          />
        </div>
      </Card>

      {query.isError && query.data === undefined ? (
        <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />
      ) : (
        <>
          <div className="flex flex-col gap-2">
            <h2>{t('admin.ai_usage.usage_summary')}</h2>
            <StatGrid>
              <StatCard label={t('admin.ai_usage.requests')} value={count(summary?.request_count ?? 0)} delta={summary?.request_trend ?? ''} tone={trendTone(Boolean(summary?.request_trend_up), summary?.request_trend ?? '')} loading={query.isFetching && !summary} />
              <StatCard label={t('admin.ai_usage.total_tokens')} value={count(summary?.total_tokens ?? 0)} delta={summary?.token_trend ?? ''} tone={trendTone(Boolean(summary?.token_trend_up), summary?.token_trend ?? '')} loading={query.isFetching && !summary} />
              <StatCard label={t('admin.ai_usage.input_tokens')} value={count(summary?.prompt_tokens ?? 0)} delta={t('admin.ai_usage.prompt_input')} loading={query.isFetching && !summary} />
              <StatCard label={t('admin.ai_usage.output_tokens')} value={count(summary?.completion_tokens ?? 0)} delta={t('admin.ai_usage.completion_output')} loading={query.isFetching && !summary} />
              <StatCard label={t('admin.ai_usage.successful')} value={count(summary?.success_count ?? 0)} delta={`${count(summary?.failed_count ?? 0)} failed`} loading={query.isFetching && !summary} />
              <StatCard label={t('admin.ai_usage.therapists')} value={count(summary?.therapist_count ?? 0)} delta={t('admin.ai_usage.with_at_least_one_request')} loading={query.isFetching && !summary} />
            </StatGrid>
          </div>

          <div className="flex flex-col gap-3">
            <h2>{t('admin.ai_usage.token_trends')}</h2>
            <div className="grid gap-4 lg:grid-cols-3">
              <ChartCard title={t('admin.ai_usage.tokens_over_time')}>
                {!query.isSuccess ? <p>{t('admin.ai_usage.loading_chart')}</p> : tokenChart ? <ChartJs id="aiu-daily-tokens" config={tokenChart} role="img" aria-label={t('admin.ai_usage.line_chart_of_input_and_output_tokens')} /> : (
                  <EmptyState title={filtered ? t('admin.ai_usage.no_tokens_in_this_period') : t('admin.ai_usage.no_token_history_yet')} description={filtered ? t('admin.ai_usage.try_a_wider_date_range_or_clear_the') : t('admin.ai_usage.charts_appear_after_the_first_case_brief_generate')} icon={ChartColumnIcon} />
                )}
              </ChartCard>
              <ChartCard title={t('admin.ai_usage.by_request')}>
                {!query.isSuccess ? <p>{t('admin.ai_usage.loading_chart')}</p> : donutChart ? <ChartJs id="aiu-label-split" config={donutChart} role="img" aria-label={t('admin.ai_usage.donut_chart_of_tokens_by_request_type')} /> : (
                  <EmptyState title={filtered ? t('admin.ai_usage.no_requests_in_this_period') : t('admin.ai_usage.no_request_split_yet')} description={filtered ? t('admin.ai_usage.clear_filters_to_see_the_clinical_tools_vs') : t('admin.ai_usage.each_generate_stores_two_open_ai_requests')} icon={ChartPieIcon} />
                )}
              </ChartCard>
              <ChartCard title={t('admin.ai_usage.requests_over_time')}>
                {!query.isSuccess ? <p>{t('admin.ai_usage.loading_chart')}</p> : requestChart ? <ChartJs id="aiu-daily-requests" config={requestChart} role="img" aria-label={t('admin.ai_usage.bar_chart_of_request_counts')} /> : (
                  <EmptyState title={filtered ? t('admin.ai_usage.no_requests_in_this_period') : t('admin.ai_usage.no_request_history_yet')} description={filtered ? t('admin.ai_usage.try_a_wider_date_range_or_clear_the') : t('admin.ai_usage.bars_appear_after_the_first_case_brief_generate')} icon={ChartColumnIcon} />
                )}
              </ChartCard>
            </div>
          </div>

          <div className="flex flex-col gap-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2>{t('admin.ai_usage.requests')}</h2>
              <p>{meta ? `${count(meta.total)} ${meta.total === 1 ? 'request' : 'requests'}` : ''}</p>
            </div>
            <DataTable
              columns={columns}
              rows={requests}
              rowKey={(row) => row.id}
              loading={query.isFetching}
              empty={
                <EmptyState
                  title={query.data?.data.has_any_requests ? t('admin.ai_usage.no_requests_in_this_period') : t('admin.ai_usage.no_ai_requests_yet')}
                  description={query.data?.data.has_any_requests ? t('admin.ai_usage.try_a_wider_date_range_or_clear_the') : t('admin.ai_usage.case_brief_open_ai_calls_will_appear_here')}
                  icon={CpuIcon}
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
                label={t('admin.ai_usage.requests_2')}
                busy={query.isFetching}
              />
            ) : null}
          </div>
        </>
      )}
    </Page>
  );
}
