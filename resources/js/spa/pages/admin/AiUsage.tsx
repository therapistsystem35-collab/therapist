import { useMemo, useState } from 'react';
import { ChartColumnIcon, ChartPieIcon, CpuIcon } from '@/components/common/icons';
import type { ChartConfiguration } from 'chart.js';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Badge } from '@/components/common/Badge';
import { ChartCard } from '@/components/common/ChartCard';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DateRangeFilter, type DateRange } from '@/components/common/DateRangeFilter';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { FilterBar } from '@/components/common/FilterBar';
import { Text } from '@/components/common/Text';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { useAiUsage, type AiUsageRequestRow } from '../../lib/api/admin/aiUsage';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { cssVar, withHexAlpha } from '../../lib/theme/cssVar';
import { t } from '@/lib/i18n/t';

const count = (value: number) => Number(value).toLocaleString('en-US');

function trendTone(up: boolean, label: string): 'success' | 'danger' | 'neutral' {
  if (up) return 'success';
  if (label.startsWith('-')) return 'danger';
  return 'neutral';
}

function chartTheme() {
  return {
    primary: cssVar('--chart-1'),
    success: cssVar('--chart-panel-success'),
    border: cssVar('--chart-border'),
  };
}

/** A chart's place while the first answer loads: main's "Loading chart…" line, nothing that reads as "no data". */
function ChartPlaceholder() {
  return (
    <Text as="p" tone="muted" size="caption">
      {t('admin.ai_usage.loading_chart')}
    </Text>
  );
}

export function AiUsagePage() {
  usePageMeta({ title: t('admin.ai_usage.ai_usage'), breadcrumbs: [{ url: null, label: t('admin.ai_usage.ai_usage') }] });
  const [period, setPeriod] = useState('monthly');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [label, setLabel] = useState('all');
  const [status, setStatus] = useState('all');
  const [page, setPage] = useState(1);

  const query = useAiUsage({ period, dateFrom, dateTo, label, status, page });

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
    setDateFrom('');
    setDateTo('');
    setPage(1);
  };

  const applyRange = (range: DateRange) => {
    setDateFrom(range.from);
    setDateTo(range.to);
    setPage(1);
  };

  const clearFilters = () => {
    setLabel('all');
    setStatus('all');
    choosePeriod('monthly');
  };

  const anyFilter = label !== 'all' || status !== 'all' || period !== 'monthly' || dateFrom !== '';

  const columns: DataTableColumn<AiUsageRequestRow>[] = [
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

      <FilterBar
        filters={
          <>
            <DateRangeFilter value={periodValue} onChange={choosePeriod} range={{ from: dateFrom, to: dateTo }} onRange={applyRange} onClear={() => choosePeriod('monthly')} />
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
        active={anyFilter}
        onClear={clearFilters}
        busy={query.isFetching}
      />

      {query.isError && query.data === undefined ? (
        <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />
      ) : (
        <>
          <section className="flex flex-col gap-3" aria-labelledby="aiu-summary-title">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <Text as="h2" id="aiu-summary-title" size="base" weight="semibold">{t('admin.ai_usage.usage_summary')}</Text>
              {query.data ? <Text as="span" tone="muted" size="caption">{query.data.data.cache.label}</Text> : null}
            </div>
            <StatGrid>
              <StatCard label={t('admin.ai_usage.requests')} value={count(summary?.request_count ?? 0)} delta={summary?.request_trend ?? ''} tone={trendTone(Boolean(summary?.request_trend_up), summary?.request_trend ?? '')} loading={query.isPending} />
              <StatCard label={t('admin.ai_usage.total_tokens')} value={count(summary?.total_tokens ?? 0)} delta={summary?.token_trend ?? ''} tone={trendTone(Boolean(summary?.token_trend_up), summary?.token_trend ?? '')} loading={query.isPending} />
              <StatCard label={t('admin.ai_usage.input_tokens')} value={count(summary?.prompt_tokens ?? 0)} hint={t('admin.ai_usage.prompt_input')} loading={query.isPending} />
              <StatCard label={t('admin.ai_usage.output_tokens')} value={count(summary?.completion_tokens ?? 0)} hint={t('admin.ai_usage.completion_output')} loading={query.isPending} />
              <StatCard label={t('admin.ai_usage.successful')} value={count(summary?.success_count ?? 0)} hint={t('admin.ai_usage.count_failed', { count: count(summary?.failed_count ?? 0) })} loading={query.isPending} />
              <StatCard label={t('admin.ai_usage.therapists')} value={count(summary?.therapist_count ?? 0)} hint={t('admin.ai_usage.with_at_least_one_request')} loading={query.isPending} />
            </StatGrid>
          </section>

          <section className="flex flex-col gap-3" aria-labelledby="aiu-trends-title">
            <Text as="h2" id="aiu-trends-title" size="base" weight="semibold">{t('admin.ai_usage.token_trends')}</Text>
            <div className="grid gap-4 lg:grid-cols-3">
              <ChartCard title={t('admin.ai_usage.tokens_over_time')}>
                {query.isPending ? <ChartPlaceholder /> : tokenChart ? <ChartJs id="aiu-daily-tokens" config={tokenChart} role="img" aria-label={t('admin.ai_usage.line_chart_of_input_and_output_tokens')} /> : (
                  <EmptyState title={filtered ? t('admin.ai_usage.no_tokens_in_this_period') : t('admin.ai_usage.no_token_history_yet')} description={filtered ? t('admin.ai_usage.try_a_wider_date_range_or_clear_the') : t('admin.ai_usage.charts_appear_after_the_first_case_brief_generate')} icon={ChartColumnIcon} />
                )}
              </ChartCard>
              <ChartCard title={t('admin.ai_usage.by_request')}>
                {query.isPending ? <ChartPlaceholder /> : donutChart ? <ChartJs id="aiu-label-split" config={donutChart} role="img" aria-label={t('admin.ai_usage.donut_chart_of_tokens_by_request_type')} /> : (
                  <EmptyState title={filtered ? t('admin.ai_usage.no_requests_in_this_period') : t('admin.ai_usage.no_request_split_yet')} description={filtered ? t('admin.ai_usage.clear_filters_to_see_the_clinical_tools_vs') : t('admin.ai_usage.each_generate_stores_two_open_ai_requests')} icon={ChartPieIcon} />
                )}
              </ChartCard>
              <ChartCard title={t('admin.ai_usage.requests_over_time')}>
                {query.isPending ? <ChartPlaceholder /> : requestChart ? <ChartJs id="aiu-daily-requests" config={requestChart} role="img" aria-label={t('admin.ai_usage.bar_chart_of_request_counts')} /> : (
                  <EmptyState title={filtered ? t('admin.ai_usage.no_requests_in_this_period') : t('admin.ai_usage.no_request_history_yet')} description={filtered ? t('admin.ai_usage.try_a_wider_date_range_or_clear_the') : t('admin.ai_usage.bars_appear_after_the_first_case_brief_generate')} icon={ChartColumnIcon} />
                )}
              </ChartCard>
            </div>
          </section>

          <section className="flex flex-col gap-3" aria-labelledby="aiu-requests-title">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <Text as="h2" id="aiu-requests-title" size="base" weight="semibold">{t('admin.ai_usage.requests')}</Text>
              {meta ? <Text as="span" tone="muted">{t(meta.total === 1 ? 'admin.ai_usage.count_request' : 'admin.ai_usage.count_requests', { count: count(meta.total) })}</Text> : null}
            </div>
            <DataTable
              columns={columns}
              rows={requests}
              rowKey={(row) => row.id}
              loading={query.isPending}
              refetching={query.isFetching && !query.isPending}
              pagination={meta ? {
                mode: 'cursor',
                total: meta.total,
                perPage: meta.per_page,
                currentPage: meta.current_page,
                hasPrev: meta.current_page > 1,
                hasMore: meta.current_page < meta.last_page,
                onPrev: () => setPage((current) => Math.max(1, current - 1)),
                onNext: () => setPage((current) => current + 1),
                label: t('admin.ai_usage.requests_2'),
              } : undefined}
              empty={
                <EmptyState
                  title={query.data?.data.has_any_requests ? t('admin.ai_usage.no_requests_in_this_period') : t('admin.ai_usage.no_ai_requests_yet')}
                  description={query.data?.data.has_any_requests ? t('admin.ai_usage.try_a_wider_date_range_or_clear_the') : t('admin.ai_usage.case_brief_open_ai_calls_will_appear_here')}
                  icon={CpuIcon}
                />
              }
            />
          </section>
        </>
      )}
    </Page>
  );
}
