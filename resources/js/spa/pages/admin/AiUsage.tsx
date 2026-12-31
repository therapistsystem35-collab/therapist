import { useListState } from '@/lib/admin/listState';
import { useMemo } from 'react';
import { ChartColumnIcon, ChartPieIcon, CircleCheckIcon, CpuIcon, Icon, SendIcon, SparklesIcon, UploadIcon, UsersIcon, ZapIcon, type IconComponent } from '@/components/common/icons';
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
import { StatGrid } from '@/components/common/StatCard';
import { AdminStatCard } from '@/components/common/admin/AdminStatCard';
import { formatCount, formatDate, formatDateTime } from '@/lib/admin/format';
import { useAiUsage, type AiUsageRequestRow } from '../../lib/api/admin/aiUsage';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { cssVar, withHexAlpha } from '../../lib/theme/cssVar';
import { t } from '@/lib/i18n/t';
import { AdminGrid } from '@/components/common/admin/AdminLayout';

const count = (value: number): string => formatCount(Number(value));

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

/** "Refreshes every 5 minutes", from the server's cache window in seconds. */
function refreshText(seconds: number): string {
  const minutes = Math.max(1, Math.round(seconds / 60));
  return minutes === 1 ? t('admin.ai_usage.refreshes_every_minute') : t('admin.ai_usage.refreshes_every_minutes', { minutes });
}

/** A summary card with a delta: the delta always names the period it is measured against. */
function trendCard(label: string, value: string, trend: string, up: boolean, loading: boolean, icon: IconComponent) {
  return trend === ''
    ? <AdminStatCard icon={<Icon icon={icon} />} label={label} value={value} tone={trendTone(up, trend)} loading={loading} />
    : <AdminStatCard icon={<Icon icon={icon} />} label={label} value={value} tone={trendTone(up, trend)} loading={loading} delta={trend} deltaPeriod={t('admin.ai_usage.vs_previous_period')} />;
}

export function AiUsagePage() {
  usePageMeta({ title: t('admin.ai_usage.ai_usage'), breadcrumbs: [{ url: null, label: t('admin.ai_usage.ai_usage') }] });
  const [period, setPeriod] = useListState('period', 'monthly');
  const [dateFrom, setDateFrom] = useListState('dateFrom', '');
  const [dateTo, setDateTo] = useListState('dateTo', '');
  const [label, setLabel] = useListState('label', 'all');
  const [status, setStatus] = useListState('status', 'all');
  const [page, setPage] = useListState('page', 1);

  const query = useAiUsage({ period, dateFrom, dateTo, label, status, page });

  const summary = query.data?.data.summary;
  const charts = query.data?.data.charts;
  const requests = query.data?.data.requests ?? [];
  const meta = query.data?.meta;
  const periodValue = dateFrom !== '' && dateTo !== '' ? 'custom' : period;
  const rangeText = dateFrom !== '' && dateTo !== '' ? t('admin.ai_usage.range_from_to', { from: formatDate(dateFrom), to: formatDate(dateTo) }) : query.data?.data.period_label ?? '';
  const noData = query.data !== undefined && !query.data.data.has_any_requests;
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

  const noCharts = !query.isPending && tokenChart === null && donutChart === null && requestChart === null;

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
      render: (row) => <time dateTime={row.created_at_full} title={row.created_at_full}>{formatDateTime(row.created_at_full)}</time>,
    },
    { key: 'therapist', header: t('admin.ai_usage.therapist'), primary: true, render: (row) => row.therapist_name },
    { key: 'request', header: t('admin.ai_usage.request'), render: (row) => row.label_display },
    {
      key: 'status',
      header: t('admin.ai_usage.status'),
      render: (row) => <Badge tone={row.status === 'success' ? 'success' : 'danger'}>{row.status_display}</Badge>,
    },
    { key: 'model', header: t('admin.ai_usage.model') },
    { key: 'input', header: t('admin.ai_usage.input'), numeric: true, render: (row) => count(row.prompt_tokens) },
    { key: 'output', header: t('admin.ai_usage.output'), numeric: true, render: (row) => count(row.completion_tokens) },
    { key: 'total', header: t('admin.ai_usage.total'), numeric: true, render: (row) => count(row.total_tokens) },
    { key: 'duration', header: t('admin.ai_usage.duration'), numeric: true, render: (row) => row.duration_label },
  ];

  return (
    <Page>
      <PageHeader title={t('admin.ai_usage.ai_usage')} subtitle={t('admin.ai_usage.open_ai_case_brief_requests_across_all_therapists')} />

      <output className="sr-only" aria-atomic="true">
        {summary ? t('admin.ai_usage.ai_usage_updated_for_period_label_period', { period_label: query.data?.data.period_label ?? '' }) : ''}
      </output>

      <FilterBar
        appearance="admin"
        activeCount={(label !== 'all' ? 1 : 0) + (status !== 'all' ? 1 : 0) + (period !== 'monthly' || dateFrom !== '' ? 1 : 0)}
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

      {query.data ? <Text tone="muted" size="caption">{t('admin.ai_usage.showing_range', { range: rangeText })}</Text> : null}

      {query.isError && query.data === undefined ? (
        <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />
      ) : (
        <>
          <section className="flex flex-col gap-3" aria-labelledby="aiu-summary-title">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <Text as="h2" id="aiu-summary-title" size="base" weight="semibold">{t('admin.ai_usage.usage_summary')}</Text>
              {query.data ? <Text as="span" tone="muted" size="caption">{refreshText(query.data.data.cache.seconds)}</Text> : null}
            </div>
            <StatGrid columns="auto">
              {noData ? (
                <>
                  <AdminStatCard tone="primary" icon={<Icon icon={SendIcon} />} label={t('admin.ai_usage.requests')} value={count(summary?.request_count ?? 0)} loading={query.isPending} />
                  <AdminStatCard tone="primary" icon={<Icon icon={ZapIcon} />} label={t('admin.ai_usage.total_tokens')} value={count(summary?.total_tokens ?? 0)} loading={query.isPending} />
                </>
              ) : (
                <>
                  {trendCard(t('admin.ai_usage.requests'), count(summary?.request_count ?? 0), summary?.request_trend ?? '', Boolean(summary?.request_trend_up), query.isPending, SendIcon)}
                  {trendCard(t('admin.ai_usage.total_tokens'), count(summary?.total_tokens ?? 0), summary?.token_trend ?? '', Boolean(summary?.token_trend_up), query.isPending, ZapIcon)}
                </>
              )}
              <AdminStatCard tone="primary" icon={<Icon icon={UploadIcon} />} label={t('admin.ai_usage.input_tokens')} value={count(summary?.prompt_tokens ?? 0)} helper={t('admin.ai_usage.prompt_input')} loading={query.isPending} />
              <AdminStatCard tone="primary" icon={<Icon icon={SparklesIcon} />} label={t('admin.ai_usage.output_tokens')} value={count(summary?.completion_tokens ?? 0)} helper={t('admin.ai_usage.completion_output')} loading={query.isPending} />
              <AdminStatCard tone="success" icon={<Icon icon={CircleCheckIcon} />} label={t('admin.ai_usage.successful')} value={count(summary?.success_count ?? 0)} helper={t('admin.ai_usage.count_failed', { count: count(summary?.failed_count ?? 0) })} loading={query.isPending} />
              <AdminStatCard tone="primary" icon={<Icon icon={UsersIcon} />} label={t('admin.ai_usage.therapists')} value={count(summary?.therapist_count ?? 0)} helper={t('admin.ai_usage.with_at_least_one_request')} loading={query.isPending} />
            </StatGrid>
          </section>

          {noData ? (
            <EmptyState
              size="compact"
              title={t('admin.ai_usage.no_ai_requests_yet')}
              description={t('admin.ai_usage.case_brief_open_ai_calls_will_appear_here')}
              icon={CpuIcon}
            />
          ) : (
            <>
              <section className="flex flex-col gap-3" aria-labelledby="aiu-trends-title">
                <Text as="h2" id="aiu-trends-title" size="base" weight="semibold">{t('admin.ai_usage.token_trends')}</Text>
                {noCharts ? (
                  <EmptyState size="compact" title={t('admin.ai_usage.no_tokens_in_this_period')} description={t('admin.ai_usage.try_a_wider_date_range_or_clear_the')} icon={ChartColumnIcon} />
                ) : (
                  <AdminGrid columns={3}>
                    <ChartCard title={t('admin.ai_usage.tokens_over_time')}>
                      {query.isPending ? <ChartPlaceholder /> : tokenChart ? <ChartJs id="aiu-daily-tokens" config={tokenChart} role="img" aria-label={t('admin.ai_usage.line_chart_of_input_and_output_tokens')} /> : (
                        <EmptyState size="compact" title={t('admin.ai_usage.no_tokens_in_this_period')} description={t('admin.ai_usage.try_a_wider_date_range_or_clear_the')} icon={ChartColumnIcon} />
                      )}
                    </ChartCard>
                    <ChartCard title={t('admin.ai_usage.by_request')}>
                      {query.isPending ? <ChartPlaceholder /> : donutChart ? <ChartJs id="aiu-label-split" config={donutChart} role="img" aria-label={t('admin.ai_usage.donut_chart_of_tokens_by_request_type')} /> : (
                        <EmptyState size="compact" title={t('admin.ai_usage.no_requests_in_this_period')} description={t('admin.ai_usage.clear_filters_to_see_the_clinical_tools_vs')} icon={ChartPieIcon} />
                      )}
                    </ChartCard>
                    <ChartCard title={t('admin.ai_usage.requests_over_time')}>
                      {query.isPending ? <ChartPlaceholder /> : requestChart ? <ChartJs id="aiu-daily-requests" config={requestChart} role="img" aria-label={t('admin.ai_usage.bar_chart_of_request_counts')} /> : (
                        <EmptyState size="compact" title={t('admin.ai_usage.no_requests_in_this_period')} description={t('admin.ai_usage.try_a_wider_date_range_or_clear_the')} icon={ChartColumnIcon} />
                      )}
                    </ChartCard>
                  </AdminGrid>
                )}
              </section>

              <section className="flex flex-col gap-3" aria-labelledby="aiu-requests-title">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <Text as="h2" id="aiu-requests-title" size="base" weight="semibold">{t('admin.ai_usage.request_log')}</Text>
                  {meta ? <Text as="span" tone="muted" size="caption">{t(meta.total === 1 ? 'admin.ai_usage.count_request' : 'admin.ai_usage.count_requests', { count: count(meta.total) })}</Text> : null}
                </div>
                <DataTable
                  appearance="admin"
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
                      size="compact"
                      title={t('admin.ai_usage.no_requests_in_this_period')}
                      description={t('admin.ai_usage.try_a_wider_date_range_or_clear_the')}
                      icon={CpuIcon}
                    />
                  }
                />
              </section>
            </>
          )}
        </>
      )}
    </Page>
  );
}
