import { useListState } from '@/lib/admin/listState';
import { axiosMessageOr } from '@/lib/api/errors';
import { memo, useCallback, useMemo, useState, type ReactNode } from 'react';
import { useSearchParams } from 'react-router-dom';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { ChartFrame, ChartSwatch, HeatCell, HeatDayLabel, HeatHourLabel, cohortFill, type ChartHeight } from '@/components/common/canvas/charts/parts';
import {
  ArrowUpDownIcon,
  BanknoteIcon,
  CalendarDaysIcon,
  ChartColumnIcon,
  ChartPieIcon,
  CircleCheckIcon,
  ClockIcon,
  CpuIcon,
  FunnelIcon,
  LayersIcon,
  MessagesSquareIcon,
  TableIcon,
  TrophyIcon,
  UsersIcon,
} from '@/components/common/icons';
import {
  AlarmClockOffIcon,
  CalendarOffIcon,
  ChartLineIcon,
  CircleMinusIcon,
  CircleXIcon,
  Icon,
  MegaphoneIcon,
  RotateCcwIcon,
  ShieldCheckIcon,
  TargetIcon,
  TicketIcon,
  TrendingDownIcon,
  TrendingUpIcon,
  UserPlusIcon,
  UserRoundIcon,
  type IconComponent,
} from '@/components/common/icons';
import { isAxiosError } from 'axios';
import { Alert } from '@/components/common/Alert';
import { AdminCheckbox } from '@/components/common/admin/AdminControls';
import { AdminStatCard } from '@/components/common/admin/AdminStatCard';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { cn } from '@/lib/cn';
import { DateRangeFilter, type DateRange } from '@/components/common/DateRangeFilter';
import { FilterBar } from '@/components/common/FilterBar';
import { FilterSelect } from '@/components/common/FilterSelect';
import { InfoTip } from '@/components/common/InfoTip';
import { RowButton } from '@/components/common/RowButton';
import { Select } from '@/components/common/Select';
import { Separator } from '@/components/common/Separator';
import { Text } from '@/components/common/Text';
import { Inline, Stack } from '@/components/common/layout/layout';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Tabs } from '@/components/common/Tabs';
import { Button } from '@/components/common/Button';
import { MeterValue } from '@/components/common/Meter';
import { Card } from '@/components/common/Card';
import { ChartCard } from '@/components/common/ChartCard';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Skeleton } from '@/components/common/Skeleton';
import { StatGrid } from '@/components/common/StatCard';
import { useAnalyticsExport, useAnalyticsMeta, useAnalyticsSections, useAnalyticsTherapists, type AnalyticsFilters } from '../../lib/api/admin/analytics';
import type * as Payload from '../../lib/api/admin/analytics';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { PeakHoursArc } from './PeakHoursArc';
import { formatCount, formatMoney, formatPrevious, formatRevenueCard, people, tidyChange } from './analyticsFormat';
import { aiChart, funnelChart, growthChart, histogramChart, mrrChart, segmentsChart, sessionsChart, sliceToken, sparkChart, statusChart, usageDaysChart, usageHoursChart, weeklyChart, whatsappChart, type AnalyticsChartConfig } from './analyticsCharts';
import { Combobox } from '@/components/common/Combobox';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { t } from '@/lib/i18n/t';
import { AdminGrid, AdminMetricHelp, AdminMetricLabel } from '@/components/common/admin/AdminLayout';

const presets = (): Array<[string, string]> => [
  ['7_days', t('admin.analytics.preset_7_days')],
  ['30_days', t('admin.analytics.preset_30_days')],
  ['90_days', t('admin.analytics.preset_90_days')],
  ['12_months', t('admin.analytics.preset_12_months')],
  ['custom', t('admin.analytics.preset_custom')],
];
const whatsappOptions = (): Array<[string, string]> => [
  ['all', t('admin.analytics.whatsapp_group_all')],
  ['reminder_clinic', t('admin.analytics.whatsapp_group_reminder_clinic')],
  ['reminder_private', t('admin.analytics.whatsapp_group_reminder_private')],
  ['activation', t('admin.analytics.whatsapp_group_activation')],
  ['subscription_expiry', t('admin.analytics.whatsapp_group_subscription_expiry')],
];
const topOptions = (): Array<[string, string]> => [
  ['sessions', t('admin.analytics.top_measure_sessions')],
  ['new_patients', t('admin.analytics.top_measure_new_patients')],
  ['cases_opened', t('admin.analytics.top_measure_cases_opened')],
  ['whatsapp_sent', t('admin.analytics.top_measure_whatsapp_sent')],
  ['ai_requests', t('admin.analytics.top_measure_ai_requests')],
  ['active_days', t('admin.analytics.top_measure_active_days')],
  ['active_hours', t('admin.analytics.top_measure_active_hours')],
];
/** The page's groups. Only the open group's sections are requested; the others load when their tab opens. */
const TABS = [
  { id: 'overview', label: () => t('admin.analytics.overview'), keys: ['kpi_primary', 'kpi_secondary'] },
  { id: 'revenue', label: () => t('admin.analytics.tab_revenue'), keys: ['revenue'] },
  { id: 'audience', label: () => t('admin.analytics.tab_audience'), keys: ['growth', 'engagement', 'distributions'] },
  { id: 'usage', label: () => t('admin.analytics.tab_usage'), keys: ['therapist_usage', 'sessions', 'sessions_heatmap', 'usage'] },
  { id: 'therapists', label: () => t('admin.analytics.therapists'), keys: ['top', 'attention'] },
] as const;

const ATTENTION_PREVIEW = 8;
/** Attention reasons that call for a colour; every other reason stays neutral. */
const ATTENTION_TONES: Record<string, BadgeTone> = {
  expiring_inactive: 'warning',
  in_grace: 'warning',
  paying_inactive: 'warning',
  reminders_failing: 'danger',
};
const NO_SECTIONS: string[] = [];

const initialFilters: AnalyticsFilters = { period: '30_days', dateFrom: '', dateTo: '', compare: true, plan: '', therapist: '' };

function errorText(error: unknown): string {
  if (!isAxiosError(error) || error.code === 'ERR_CANCELED') return '';

  return axiosMessageOr(error, t('admin.analytics.check_the_analytics_filters'));
}

function AnalyticsChart<Data>({ build, data, label, height }: { build: (data: Data) => AnalyticsChartConfig; data: Data; label: string; height?: ChartHeight }) {
  const config = useMemo(() => build(data), [build, data]);

  return (
    <ChartFrame height={height}>
      <ChartJs config={config} role="img" aria-label={label} />
    </ChartFrame>
  );
}

function Sparkline({ card, label }: { card: Payload.SparkCard; label: string }) {
  return card.spark
    ? <AnalyticsChart build={sparkChart} data={{ ...card, spark: card.spark }} label={t('admin.analytics_charts.trend', { label })} height="spark" />
    : null;
}

function PanelChart({
  title,
  description,
  ready,
  empty,
  emptyTitle,
  emptyText,
  icon,
  actions,
  children,
}: {
  title: string;
  description: string;
  ready: boolean;
  empty?: boolean;
  emptyTitle: string;
  emptyText: string;
  icon: typeof ChartColumnIcon;
  actions?: ReactNode;
  children?: ReactNode;
}) {
  return (
    <ChartCard title={title} actions={actions}>
      <Text tone="muted">{description}</Text>
      {!ready ? (
        <Skeleton width="lg" />
      ) : empty ? (
        <EmptyState title={emptyTitle} description={emptyText} icon={icon} size="compact" />
      ) : (
        children
      )}
    </ChartCard>
  );
}

/** A section's title (the anchor target the section nav names) and what it shows. */
function SectionHeading({ id, title, description, aside }: { id: string; title: string; description: string; aside?: ReactNode }) {
  return (
    <div className="flex flex-wrap items-center justify-between gap-2">
      <div className="flex flex-col gap-1 min-w-0">
        <Text as="h2" id={id} size="base" weight="semibold">{title}</Text>
        <Text tone="muted">{description}</Text>
      </div>
      {aside}
    </div>
  );
}

function Switcher({ label, value, options, onChange }: { label: string; value: string; options: Array<[string, string]>; onChange: (value: string) => void }) {
  return (
    <Select aria-label={label} value={value} onChange={(event) => onChange(event.target.value)}>
      {options.map(([key, text]) => (
        <option key={key} value={key}>{text}</option>
      ))}
    </Select>
  );
}

export function AnalyticsPage() {
  usePageMeta({ title: t('admin.analytics.analytics'), breadcrumbs: [{ url: null, label: t('admin.analytics.analytics') }] });
  const [applied, setApplied] = useListState<AnalyticsFilters>('applied', initialFilters);
  const [customOpen, setCustomOpen] = useState(false);
  const [slice, setSlice] = useState<Payload.Slice | null>(null);
  const [query, setQuery] = useState('');
  const [term] = useDebouncedValue(query.trim());
  const [therapistName, setTherapistName] = useListState('therapistName', '');
  const exporter = useAnalyticsExport();
  const [params, setParams] = useSearchParams();
  const requestedTab = params.get('tab');
  const tab: (typeof TABS)[number] = TABS.find((item) => item.id === requestedTab) ?? TABS[0];
  const openTab = useCallback((id: string) => {
    setParams((current) => {
      const next = new URLSearchParams(current);
      next.set('tab', id);
      return next;
    }, { replace: true });
  }, [setParams]);
  const metaQuery = useAnalyticsMeta(applied);
  const meta = metaQuery.data ?? null;
  // The plan choices come with the metadata, which reloads on every filter change: keep the last list meanwhile.
  const [plans, setPlans] = useState<Payload.AnalyticsMeta['plans']>([]);
  if (meta !== null && meta.plans !== plans) {
    setPlans(meta.plans);
  }
  const wantedKeys = useMemo(() => (meta?.sections ?? NO_SECTIONS).filter((key) => (tab.keys as readonly string[]).includes(key)), [meta, tab]);
  const { sections, error: sectionError } = useAnalyticsSections(applied, wantedKeys);
  const loadError = errorText(metaQuery.error ?? sectionError);
  const therapists = useAnalyticsTherapists(term);
  const visibleSuggestions = query.trim() === '' ? [] : therapists.data ?? [];
  const toggleSlice = useCallback((next: Payload.Slice) => setSlice((current) => (current?.key === next.key ? null : next)), []);

  /** A preset applies at once. Custom only opens the range; nothing is asked for until the range is applied. */
  const choosePeriod = (period: string) => {
    if (period === 'custom') {
      setCustomOpen(true);
      return;
    }
    setCustomOpen(false);
    setApplied((current) => ({ ...current, period, dateFrom: '', dateTo: '' }));
  };
  const applyRange = (range: DateRange) => setApplied((current) => ({ ...current, period: 'custom', dateFrom: range.from, dateTo: range.to }));
  const update = (partial: Partial<AnalyticsFilters>) => setApplied((current) => ({ ...current, ...partial }));
  const clearTherapist = () => {
    update({ therapist: '' });
    setTherapistName('');
    setQuery('');
  };
  const clearFilters = () => {
    clearTherapist();
    setCustomOpen(false);
    setApplied(initialFilters);
  };
  const filtered = applied.plan !== '' || applied.therapist !== '' || applied.compare !== initialFilters.compare || applied.period !== initialFilters.period;
  const periodValue = customOpen ? 'custom' : applied.period;

  return (
    <Page>
      <PageHeader
        title={t('admin.analytics.analytics')}
        subtitle={t('admin.analytics.how_therapists_use_thera_link_and_how_the')}
        actions={
          <Button type="button" variant="secondary" disabled={exporter.isPending} busy={exporter.isPending} busyLabel={t('admin.analytics.exporting')} onClick={() => exporter.mutate(applied)}>{t('admin.analytics.export')}</Button>
        }
      />

      <div className="flex flex-col gap-3">
        <Stack gap="3">
          <DateRangeFilter
            value={periodValue}
            onChange={choosePeriod}
            options={presets().map(([value, label]) => ({ value, label }))}
            range={{ from: applied.dateFrom, to: applied.dateTo }}
            onRange={applyRange}
            onClear={() => choosePeriod('30_days')}
          />
          <FilterBar
            appearance="admin"
            activeCount={(applied.plan !== '' ? 1 : 0) + (applied.therapist !== '' ? 1 : 0) + (applied.compare !== initialFilters.compare ? 1 : 0) + (applied.period !== initialFilters.period ? 1 : 0)}
            filters={
              <>
                <FilterSelect
                  label={t('admin.analytics.current_plan')}
                  value={applied.plan}
                  options={[{ value: '', label: t('admin.analytics.all_plans') }, ...plans.map((plan) => ({ value: plan.id, label: plan.name }))]}
                  onChange={(value) => update({ plan: value })}
                />
                <span className="flex items-center gap-2 min-w-0">
                  <Combobox
                    id="spa-metrics-person"
                    width="md"
                    options={visibleSuggestions}
                    getKey={(row) => row.id}
                    value={applied.therapist}
                    valueLabel={therapistName || meta?.selected_therapist || undefined}
                    onChange={(row) => { update({ therapist: row.id }); setTherapistName(row.name); }}
                    onQueryChange={setQuery}
                    renderValue={(row) => row.name}
                    renderOption={(row) => row.name}
                    placeholder={t('admin.analytics.all_therapists')}
                    searchPlaceholder={t('admin.analytics.search_therapists')}
                    emptyText={query.trim() === '' ? t('admin.analytics.type_a_name_to_search') : t('admin.analytics.no_therapists_match')}
                    aria-label={t('admin.analytics.filter_by_therapist')}
                  />
                  {applied.therapist !== '' && (
                    <Button type="button" variant="ghost" size="sm" onClick={clearTherapist}>{t('admin.analytics.clear_therapist')}</Button>
                  )}
                </span>
                <AdminCheckbox checked={applied.compare} label={t('admin.analytics.compare_with_previous')} onCheckedChange={(checked) => update({ compare: checked })} />
              </>
            }
            active={filtered}
            onClear={clearFilters}
          />
          {meta ? (
            <Inline>
              <Text as="span" tone="muted" size="caption">{meta.summary}</Text>
              <InfoTip label={t('admin.analytics.about_the_refresh_time')} align="start">{meta.cache.label}</InfoTip>
            </Inline>
          ) : null}
          {loadError ? <Alert tone="danger">{loadError}</Alert> : null}
        </Stack>

        {metaQuery.isError && meta === null ? <ErrorState onRetry={() => void metaQuery.refetch()} retrying={metaQuery.isFetching} /> : null}

        <Tabs
          label={t('admin.analytics.analytics_sections')}
          value={tab.id}
          onChange={openTab}
          tabs={TABS.map((item) => ({ id: item.id, label: item.label() }))}
        >
          <div className="flex flex-col gap-4" data-tab={tab.id}>
            {tab.id === 'overview' ? (
              <section className="flex flex-col gap-3" aria-labelledby="aa-overview-title">
                <SectionHeading id="aa-overview-title" title={t('admin.analytics.overview')} description={t('admin.analytics.the_platform_at_a_glance_for_the_selected')} />
                <KpiRow label={t('admin.analytics.key_metrics')} data={sections.kpi_primary} />
                <div className="flex flex-col gap-3">
                  <Text as="h3" size="base" weight="semibold">{t('admin.analytics.more_key_metrics')}</Text>
                  <KpiRow label={t('admin.analytics.more_key_metrics')} data={sections.kpi_secondary} compact />
                </div>
              </section>
            ) : null}
            {tab.id === 'revenue' ? <RevenueSection data={sections.revenue} /> : null}
            {tab.id === 'audience' ? (
              <>
                <GrowthSection data={sections.growth} selected={slice} onSlice={toggleSlice} onShowTherapists={() => openTab('therapists')} />
                <EngagementSection data={sections.engagement} distributions={sections.distributions} />
              </>
            ) : null}
            {tab.id === 'usage' ? (
              <>
                <ActivitySection usage={sections.therapist_usage} />
                <SessionsSection sessions={sections.sessions} heat={sections.sessions_heatmap} />
                <ChannelsSection data={sections.usage} />
              </>
            ) : null}
            {tab.id === 'therapists' ? (
              <TherapistsSection top={sections.top} attention={sections.attention} therapistFiltered={applied.therapist !== ''} slice={slice} onClearSlice={() => setSlice(null)} />
            ) : null}
          </div>
        </Tabs>
      </div>
    </Page>
  );
}

const KpiRow = memo(function KpiRow({ label, data, compact = false }: { label: string; data: Payload.KpiSection | undefined; compact?: boolean }) {
  return (
    <section aria-label={label}>
      <StatGrid columns="auto">
        {data
          ? data.cards.map((card) => {
              const delta = card.change ? tidyChange(card.change.label, card.change.direction) : undefined;
              const deltaPeriod = card.previous != null ? t('admin.analytics.vs_previous_count', { value: formatCount(Number(card.previous)) }) : t('admin.analytics.vs_previous_period');
              const tone = card.change?.direction === 'up' ? 'success' : card.change?.direction === 'down' ? 'danger' : 'neutral';
              const showSpark = !compact && Boolean(card.spark);
              const note = card.note ?? (card.change || !card.trend_from ? null : t('admin.analytics.no_history_yet'));
              const helper = note || card.secondary ? (
                <>
                  {note}
                  {card.secondary ? <Text as="span" tone="inherit" size="inherit" block spaced>{card.secondary.tone === 'negative' ? <Badge tone="danger">{card.secondary.text}</Badge> : card.secondary.text}</Text> : null}
                </>
              ) : undefined;
              const value = `${formatCount(Number(card.value), Number.isInteger(Number(card.value)) ? 0 : 1)}${card.suffix ?? ''}`;
              const sparkline = showSpark ? <Sparkline card={card} label={card.label} /> : undefined;
              return delta !== undefined ? (
                <AdminStatCard key={card.key} icon={cardIcon(card.key)} label={card.label} value={value} tone={tone} helper={helper} delta={delta} deltaPeriod={deltaPeriod} sparkline={sparkline} />
              ) : (
                <AdminStatCard key={card.key} icon={cardIcon(card.key)} label={card.label} value={value} tone={tone} helper={helper} sparkline={sparkline} />
              );
            })
          : Array.from({ length: compact ? 4 : 6 }, (_, index) => <AdminStatCard key={index} icon={cardIcon('')} label={t('admin.analytics.loading')} value="—" loading />)}
      </StatGrid>
    </section>
  );
});

/** The icon of an analytics stat card, by the card's key from the server. A key without one gets the chart. */
const CARD_ICONS: Record<string, IconComponent> = {
  signed_up: UserPlusIcon,
  activated: CircleCheckIcon,
  paying: BanknoteIcon,
  trial: ClockIcon,
  in_grace: AlarmClockOffIcon,
  expiring: CalendarOffIcon,
  complimentary: TicketIcon,
  leads: MegaphoneIcon,
  mrr: ChartLineIcon,
  arr: TrendingUpIcon,
  net_new_mrr: ChartColumnIcon,
  arpu: UserRoundIcon,
  revenue_churn: TrendingDownIcon,
  nrr: RotateCcwIcon,
  grr: ShieldCheckIcon,
  logo_churn: CircleMinusIcon,
  trial_conversion: TargetIcon,
};

function cardIcon(key: string) {
  return <Icon icon={CARD_ICONS[key] ?? ChartColumnIcon} />;
}

function MetricTip({ name, label, fallback }: { name: string; label: string; fallback?: string | null }) {
  const help = ['mrr', 'arr', 'net_new_mrr', 'paying', 'arpu', 'nrr', 'revenue_churn', 'trial_conversion',
    'grr', 'logo_churn', 'mrr_bridge', 'mrr_movements', 'starting_mrr', 'new', 'expansion', 'reactivation',
    'contraction', 'churn', 'cash_collected', 'refunded'].includes(name) ? t(`admin.analytics.metric_help.${name}`) : fallback;

  return help ? (
    <InfoTip appearance="card" side="top" label={t('admin.analytics.about_metric', { label })}>
      <AdminMetricHelp label={label} help={help} />
    </InfoTip>
  ) : null;
}

function MetricLabel({ name, label, fallback }: { name: string; label: string; fallback?: string | null }) {
  return (
    <AdminMetricLabel>
      <bdi>{label}</bdi>
      <MetricTip name={name} label={label} fallback={fallback} />
    </AdminMetricLabel>
  );
}

function BridgeRow({ name, tone, amount, label, sub, value }: { name: string; tone: 'gain' | 'loss'; amount: number; label: string; sub: string; value: string }) {
  const colour = amount === 0 ? 'muted' : tone === 'gain' ? 'success' : 'danger';
  return (
    <div className="flex items-center justify-between gap-2">
      <dt><MetricLabel name={name} label={label} /> <Text as="span" tone="muted" size="caption">{sub}</Text></dt>
      <dd><Text as="span" tone={colour} weight="semibold">{value}</Text></dd>
    </div>
  );
}

const RevenueSection = memo(function RevenueSection({ data }: { data: Payload.RevenueSection | undefined }) {
  const currency = data?.currency ?? 'USD';
  return (
    <section className="flex flex-col gap-4" aria-labelledby="aa-revenue-title">
      <SectionHeading
        id="aa-revenue-title"
        title={t('admin.analytics.revenue_retention')}
        description={t('admin.analytics.recurring_revenue_from_paying_therapists')}
        aside={data?.other_currencies && data.other_currencies.length > 0 ? <Badge tone="neutral">{t('admin.analytics.shown_in')}{currency}{t('admin.analytics.also_billed_in')}{data.other_currencies.join(', ')}</Badge> : null}
      />
      {!data ? (
        <StatGrid columns="auto">{Array.from({ length: 8 }, (_, index) => <AdminStatCard key={index} icon={cardIcon('')} label={t('admin.analytics.loading')} value="—" loading />)}</StatGrid>
      ) : data.empty ? (
        <EmptyState title={t('admin.analytics.no_recurring_revenue_yet')} description={t('admin.analytics.no_therapist_has_a_real_paid_subscription')} icon={BanknoteIcon} size="compact" />
      ) : (
        <>
          <StatGrid columns="auto">
            {data.cards.map((card, index) => {
              const delta = card.change ? (card.format === 'money' && card.signed ? formatMoney(card.change.absolute, currency, true) : tidyChange(card.change.label, card.change.direction)) : undefined;
              const previous = formatPrevious(card, currency);
              const props = {
                icon: cardIcon(card.key),
                label: <MetricLabel name={card.key} label={card.label} fallback={card.hint} />,
                value: formatRevenueCard(card, currency),
                tone: card.change?.tone === 'bad' || card.change?.direction === 'down' ? 'danger' : card.change?.direction === 'up' ? 'success' : 'neutral',
                sparkline: index < 4 && card.spark ? <Sparkline card={card} label={card.label} /> : undefined,
              } as const;
              return delta !== undefined ? (
                <AdminStatCard key={card.key} {...props} delta={delta} deltaPeriod={previous ?? t('admin.analytics.vs_previous_period')} />
              ) : (
                <AdminStatCard key={card.key} {...props} helper={previous ?? (card.value === null ? t('admin.analytics.not_enough_data') : undefined)} />
              );
            })}
          </StatGrid>
          <AdminGrid columns={2}>
            <div className="flex flex-col gap-4">
              <PanelChart title={t('admin.analytics.mrr_movements')} actions={<MetricTip name="mrr_movements" label={t('admin.analytics.mrr_movements')} />} description={t('admin.analytics.what_changed_recurring_revenue_in_each')} ready empty={data.movements.empty} emptyTitle={t('admin.analytics.no_mrr_movement')} emptyText={t('admin.analytics.no_paid_subscription_started_changed_or_ended_in')} icon={ArrowUpDownIcon}>
                <AnalyticsChart build={mrrChart} data={data} label={t('admin.analytics.mrr_movements_and_mrr_over_time')} height="xl" />
              </PanelChart>
            </div>
            <Card title={t('admin.analytics.mrr_bridge')} headerActions={<MetricTip name="mrr_bridge" label={t('admin.analytics.mrr_bridge')} />} subtitle={t('admin.analytics.from_mrr_at_the_start_of_the_period')}>
              <Stack gap="2">
              <dl className="flex flex-col gap-2">
                <div className="flex items-center justify-between gap-2"><dt><Text as="span" weight="semibold"><MetricLabel name="starting_mrr" label={t('admin.analytics.starting_mrr')} /></Text></dt><dd><Text as="span" weight="semibold">{formatMoney(data.retention.opening_mrr, currency)}</Text></dd></div>
                <BridgeRow tone="gain" name="new" amount={data.movements.totals.new} label={t('admin.analytics.new')} sub={people(data.movements.counts.new, 'therapist', 'therapists')} value={formatMoney(data.movements.totals.new, currency, true)} />
                <BridgeRow tone="gain" name="expansion" amount={data.movements.totals.expansion} label={t('admin.analytics.expansion')} sub={t('admin.analytics.upgrades')} value={formatMoney(data.movements.totals.expansion, currency, true)} />
                <BridgeRow tone="gain" name="reactivation" amount={data.movements.totals.reactivation} label={t('admin.analytics.reactivation')} sub={people(data.movements.counts.reactivation, 'therapist', 'therapists')} value={formatMoney(data.movements.totals.reactivation, currency, true)} />
                <BridgeRow tone="loss" name="contraction" amount={data.movements.totals.contraction} label={t('admin.analytics.contraction')} sub={t('admin.analytics.downgrades')} value={formatMoney(-data.movements.totals.contraction, currency)} />
                <BridgeRow tone="loss" name="churn" amount={data.movements.totals.churn} label={t('admin.analytics.churn')} sub={people(data.movements.counts.churn, 'therapist', 'therapists')} value={formatMoney(-data.movements.totals.churn, currency)} />
              </dl>
              <Separator />
              <dl>
                <div className="flex items-center justify-between gap-2"><dt><Text as="span" weight="semibold"><MetricLabel name="mrr" label={t('admin.analytics.mrr_now')} /></Text></dt><dd><Text as="span" weight="semibold">{formatMoney(data.cards[0]?.value ?? null, currency)}</Text></dd></div>
              </dl>
              </Stack>
              <div className="grid grid-cols-2 gap-3">
                <Stack gap="2">
                  <Text tone="muted" size="caption"><MetricLabel name="cash_collected" label={t('admin.analytics.cash_collected')} /></Text>
                  <Text as="strong" weight="semibold" size="base">{formatMoney(data.cash.amount, currency)}</Text>
                  {data.cash.change ? <Text tone="muted" size="caption">{data.cash.change.label}{t('admin.analytics.vs')}{formatMoney(data.cash.previous, currency)}</Text> : null}
                </Stack>
                <Stack gap="2">
                  <Text tone="muted" size="caption"><MetricLabel name="refunded" label={t('admin.analytics.refunded')} /></Text>
                  <Text as="strong" weight="semibold" size="base" tone={data.cash.refunded > 0 ? 'danger' : 'default'}>{formatMoney(data.cash.refunded, currency)}</Text>
                </Stack>
              </div>
            </Card>
          </AdminGrid>
          <AdminGrid columns={2}>
            <PanelChart title={t('admin.analytics.plan_mix')} description={t('admin.analytics.paying_therapists_and_mrr_by_plan_and')} ready empty={data.plan_mix.rows.length === 0} emptyTitle={t('admin.analytics.no_paying_therapists')} emptyText={t('admin.analytics.nobody_is_on_a_paid_plan_right_now')} icon={LayersIcon}>
              <DataTable
                appearance="admin"
                columns={planMixColumns(currency)}
                rows={data.plan_mix.rows}
                rowKey={(row) => `${row.plan}-${row.billing}`}
              />
            </PanelChart>
            <PanelChart title={t('admin.analytics.retention_and_conversion')} description={t('admin.analytics.how_the_therapists_paying_at_the_start_of')} ready empty={false} emptyTitle="" emptyText="" icon={ChartColumnIcon}>
              <StatGrid columns="auto">
                <AdminStatCard icon={cardIcon('nrr')} label={<MetricLabel name="nrr" label={t('admin.analytics.net_revenue_retention')} />} value={data.retention.nrr === null ? '—' : `${formatCount(data.retention.nrr, 1)}%`} helper={t('admin.analytics.includes_upgrades_and_downgrades')} />
                <AdminStatCard icon={cardIcon('grr')} label={<MetricLabel name="grr" label={t('admin.analytics.gross_revenue_retention')} />} value={data.retention.grr === null ? '—' : `${formatCount(data.retention.grr, 1)}%`} helper={t('admin.analytics.upgrades_left_out_100_means_nothing_lost')} />
                <AdminStatCard icon={cardIcon('logo_churn')} label={<MetricLabel name="logo_churn" label={t('admin.analytics.therapist_churn')} />} value={data.retention.logo_churn === null ? '—' : `${formatCount(data.retention.logo_churn, 1)}%`} helper={data.retention.paying_open > 0 ? `${data.retention.churned} of ${data.retention.paying_open} who were paying at the start` : t('admin.analytics.nobody_was_paying_at_the_start')} />
                <AdminStatCard icon={cardIcon('trial_conversion')} label={<MetricLabel name="trial_conversion" label={t('admin.analytics.trial_to_paid')} />} value={data.trial.rate === null ? '—' : `${formatCount(data.trial.rate, 1)}%`} helper={data.trial.started > 0 ? `${data.trial.converted} of ${data.trial.started} trials started in this period${data.trial.median_days !== null ? ` · median ${people(data.trial.median_days, 'day', 'days')} to pay` : ''}` : t('admin.analytics.no_trial_started_in_this_period')} />
              </StatGrid>
            </PanelChart>
          </AdminGrid>
          <PanelChart title={t('admin.analytics.paid_cohorts')} description={t('admin.analytics.therapists_grouped_by_the_month_of_their')} ready empty={data.cohorts.rows.length === 0} emptyTitle={t('admin.analytics.no_paid_cohorts')} emptyText={t('admin.analytics.no_therapist_made_a_first_payment_in_the')} icon={TableIcon}>
            <DataTable
              appearance="admin"
              columns={cohortColumns(data.cohorts.columns)}
              rows={data.cohorts.rows}
              rowKey={(row) => row.label}
            />
          </PanelChart>
        </>
      )}
    </section>
  );
});

const GrowthSection = memo(function GrowthSection({ data, selected, onSlice, onShowTherapists }: { data: Payload.GrowthSection | undefined; selected: Payload.Slice | null; onSlice: (slice: Payload.Slice) => void; onShowTherapists: () => void }) {
  const statusBuilder = useCallback((status: Payload.GrowthSection['status']) => statusChart(status, onSlice), [onSlice]);
  return (
    <section className="flex flex-col gap-4" aria-labelledby="aa-growth-title">
      <SectionHeading id="aa-growth-title" title={t('admin.analytics.growth_subscriptions')} description={t('admin.analytics.how_the_therapist_and_patient_base_is')} />
      <AdminGrid columns={2}>
        <div className="flex flex-col gap-4">
          <PanelChart title={t('admin.analytics.platform_growth')} description={t('admin.analytics.cumulative_therapists_and_patients_lines_and')} ready={data != null} empty={data?.growth?.empty} emptyTitle={t('admin.analytics.no_growth_data')} emptyText={t('admin.analytics.nothing_was_recorded_in_this_period')} icon={ChartColumnIcon}>
            {data?.growth ? <AnalyticsChart build={growthChart} data={data.growth} label={t('admin.analytics.platform_growth_cumulative_therapists')} height="xl" /> : null}
          </PanelChart>
        </div>
        <PanelChart title={t('admin.analytics.subscription_status')} description={t('admin.analytics.therapists_by_subscription_state_expiring')} ready={data != null} empty={data?.status?.empty} emptyTitle={t('admin.analytics.no_subscriptions')} emptyText={t('admin.analytics.no_therapist_matches_these_filters')} icon={ChartPieIcon}>
          {data && (
            <div className="flex flex-col gap-3">
              <AnalyticsChart build={statusBuilder} data={data.status} label={t('admin.analytics.subscription_status_donut')} height="md" />
              <ul className="flex flex-col gap-1" aria-label={t('admin.analytics.subscription_status_legend')}>
                {data.status.slices.map((slice) => (
                  <li key={slice.key}>
                    <RowButton
                      leading={<ChartSwatch token={sliceToken(slice.color)} />}
                      title={slice.label}
                      meta={`${formatCount(slice.value)} · ${formatCount(slice.percent, 1)}%`}
                      selected={selected?.key === slice.key}
                      onClick={() => onSlice(slice)}
                    />
                  </li>
                ))}
              </ul>
              <Text tone="muted">{formatCount(data.status.cancelled)}{t('admin.analytics.cancelled_in_this_period')}</Text>
              {selected ? (
                <div className="flex flex-wrap items-center gap-2">
                  <Text tone="muted" size="caption">{t('admin.analytics.filtering_attention_list', { label: selected.label })}</Text>
                  <Button type="button" variant="secondary" size="sm" onClick={onShowTherapists}>{t('admin.analytics.show_in_therapists')}</Button>
                </div>
              ) : null}
            </div>
          )}
        </PanelChart>
      </AdminGrid>
    </section>
  );
});

const EngagementSection = memo(function EngagementSection({ data, distributions }: { data: Payload.EngagementSection | undefined; distributions: Payload.DistributionsSection | undefined }) {
  return (
    <section className="flex flex-col gap-4" aria-labelledby="aa-engagement-title">
      <SectionHeading id="aa-engagement-title" title={t('admin.analytics.activation_engagement')} description={t('admin.analytics.whether_new_therapists_get_started_how_often')} />
      <AdminGrid columns={2}>
        <PanelChart title={t('admin.analytics.therapist_funnel')} description={t('admin.analytics.leads_and_therapists_created_in_this_period')} ready={data != null} empty={data?.funnel?.empty} emptyTitle={t('admin.analytics.no_funnel_data')} emptyText={t('admin.analytics.no_leads_or_sign_ups_were_created_in')} icon={FunnelIcon}>
          {data?.funnel ? <AnalyticsChart build={funnelChart} data={data.funnel} label={t('admin.analytics.funnel_from_leads_to_paying_therapists')} /> : null}
          {data?.funnel?.note ? <Text tone="muted" size="caption">{data.funnel.note}</Text> : null}
        </PanelChart>
        <PanelChart title={t('admin.analytics.engagement')} description={t('admin.analytics.subscribed_therapists_by_how_recently_they')} ready={data != null} empty={data != null && data.segments.empty && data.weekly.empty} emptyTitle={t('admin.analytics.no_engagement_data')} emptyText={t('admin.analytics.no_subscribed_therapist_matches_these_filters')} icon={UsersIcon}>
          {data && (
            <div className="flex flex-col gap-3">
              <div className="grid gap-3 lg:grid-cols-2">
                {!data.segments.empty ? <AnalyticsChart build={segmentsChart} data={data.segments} label={t('admin.analytics.engagement_segments_donut')} height="md" /> : null}
                <ul className="flex flex-col gap-1" aria-label={t('admin.analytics.engagement_segments_legend')}>
                  {data.segments.slices.map((slice) => (
                    <li key={slice.key} className="flex items-center justify-between gap-2">
                      <span className="flex items-center gap-2">
                          <ChartSwatch token={sliceToken(slice.color)} />
                        <Text as="span" tone="inherit">{slice.label}</Text>
                      </span>
                      <Text as="span" tone="inherit">{formatCount(slice.value)} · {formatCount(slice.percent, 1)}%</Text>
                    </li>
                  ))}
                </ul>
              </div>
              {!data.weekly.empty ? (
                <AnalyticsChart build={weeklyChart} data={data.weekly} label={t('admin.analytics.weekly_active_therapists')} height="sm" />
              ) : <Text tone="muted">{t('admin.analytics.weekly_activity_will_appear_once_therapists')}</Text>}
              {data.weekly.tracking_started_on ? <Text tone="muted" size="caption">{t('admin.analytics.tracking_started_on')}{data.weekly.tracking_started_on}.</Text> : null}
            </div>
          )}
        </PanelChart>
      </AdminGrid>
      <AdminGrid columns={2}>
        <PanelChart title={t('admin.analytics.patients_per_therapist')} description={t('admin.analytics.subscribed_therapists_grouped_by_how_many')} ready={distributions != null} empty={distributions?.patients?.total === 0} emptyTitle={t('admin.analytics.no_subscribed_therapists')} emptyText={t('admin.analytics.no_subscribed_therapist_matches_these_filters')} icon={UsersIcon}>
          {distributions?.patients ? <AnalyticsChart build={histogramChart} data={distributions.patients} label={t('admin.analytics.histogram_of_patients_per_therapist')} /> : null}
        </PanelChart>
        <PanelChart title={t('admin.analytics.sessions_per_therapist')} description={t('admin.analytics.subscribed_therapists_grouped_by_completed')} ready={distributions != null} empty={distributions?.sessions?.total === 0} emptyTitle={t('admin.analytics.no_subscribed_therapists')} emptyText={t('admin.analytics.no_subscribed_therapist_matches_these_filters')} icon={CalendarDaysIcon}>
          {distributions?.sessions ? <AnalyticsChart build={histogramChart} data={distributions.sessions} label={t('admin.analytics.histogram_of_sessions_per_therapist')} /> : null}
        </PanelChart>
      </AdminGrid>
    </section>
  );
});

const ActivitySection = memo(function ActivitySection({ usage }: { usage: Payload.UsageSection | undefined }) {
  return (
    <section className="flex flex-col gap-4" aria-labelledby="aa-activity-title">
      <SectionHeading id="aa-activity-title" title={t('admin.analytics.activity_heading')} description={t('admin.analytics.therapist_activity_by_weekday_and_hour_in')} />
      <AdminGrid columns={2}>
        {usage?.empty ? (
          <div className="flex flex-col gap-4">
            <PanelChart title={usage.title ?? t('admin.analytics.when_therapists_use_thera_link')} description={t('admin.analytics.therapist_activity_by_weekday_and_hour_in')} ready empty emptyTitle={t('admin.analytics.no_activity_recorded_in_this_period')} emptyText={t('admin.analytics.activity_is_recorded_from_the_first_visit_after')} icon={ClockIcon} />
          </div>
        ) : (
          <>
            <div className="flex flex-col gap-4">
              <PanelChart title={usage?.title ?? t('admin.analytics.when_therapists_use_thera_link')} description={t('admin.analytics.distinct_therapists_active_in_each_weekday')} ready={usage != null} empty={false} emptyTitle={t('admin.analytics.no_activity_recorded_yet')} emptyText={t('admin.analytics.usage_tracking_starts_when_this_release_is_deployed')} icon={ClockIcon}>
                {usage && <Heatmap rows={usage.rows} hours={usage.hours} caption={t('admin.analytics.therapist_activity_by_weekday_and_hour')} noun={usage.single ? t('admin.analytics.days_active') : t('admin.analytics.therapists_active')} singular={usage.single ? t('admin.analytics.day_active') : t('admin.analytics.therapist_active')} />}
              </PanelChart>
            </div>
            <div className="flex flex-col gap-4">
              <PanelChart title={t('admin.analytics.by_hour')} description={t('admin.analytics.therapist_hours_per_hour_of_the_day')} ready={usage != null} empty={false} emptyTitle={t('admin.analytics.no_activity')} emptyText={t('admin.analytics.nothing_recorded_in_this_period')} icon={ClockIcon}>
                {usage ? <AnalyticsChart build={usageHoursChart} data={usage} label={t('admin.analytics.therapist_activity_by_hour_of_day')} height="sm" /> : null}
              </PanelChart>
              <PanelChart title={t('admin.analytics.by_weekday')} description={t('admin.analytics.distinct_therapists_active_summed_over_each')} ready={usage != null} empty={false} emptyTitle={t('admin.analytics.no_activity')} emptyText={t('admin.analytics.nothing_recorded_in_this_period')} icon={CalendarDaysIcon}>
                {usage ? <AnalyticsChart build={usageDaysChart} data={usage} label={t('admin.analytics.therapist_activity_by_weekday')} height="sm" /> : null}
              </PanelChart>
            </div>
          </>
        )}
      </AdminGrid>
      {usage && !usage.empty ? <Text tone="muted" size="caption">{usage.summary}{usage.tracking_started_on ? t('admin.analytics.tracking_started_on_tracking_started_on', { tracking_started_on: usage.tracking_started_on }) : ''}</Text> : null}
    </section>
  );
});

const SessionsSection = memo(function SessionsSection({ sessions, heat }: { sessions: Payload.SessionsSection | undefined; heat: Payload.SessionsHeatmapSection | undefined }) {
  return (
    <section className="flex flex-col gap-4" aria-labelledby="aa-sessions-title">
      <SectionHeading id="aa-sessions-title" title={t('admin.analytics.sessions')} description={t('admin.analytics.appointments_run_through_theralink_and_when')} />
      <AdminGrid columns={2}>
        <PanelChart title={t('admin.analytics.sessions')} description={t('admin.analytics.appointments_by_date_confirmed_by_the')} ready={sessions != null} empty={sessions?.series?.empty} emptyTitle={t('admin.analytics.no_sessions')} emptyText={t('admin.analytics.no_appointments_fall_in_this_period')} icon={CalendarDaysIcon}>
          {sessions?.series ? <AnalyticsChart build={sessionsChart} data={sessions.series} label={t('admin.analytics.sessions_per_bucket_stacked_by_outcome')} /> : null}
        </PanelChart>
        <PanelChart title={t('admin.analytics.when_sessions_happen')} description={t('admin.analytics.sessions_by_weekday_and_hour_in_practice')} ready={heat != null} empty={heat?.heatmap?.empty} emptyTitle={t('admin.analytics.no_sessions')} emptyText={t('admin.analytics.no_appointments_fall_in_this_period')} icon={ClockIcon}>
          {heat && (
            <>
              <Heatmap rows={heat.heatmap.rows} hours={heat.heatmap.hours} caption={t('admin.analytics.sessions_by_weekday_and_hour')} hasOther />
              <Text tone="muted" size="caption">{heat.heatmap.busiest}</Text>
            </>
          )}
        </PanelChart>
      </AdminGrid>
      <PanelChart title={t('admin.analytics.peak_hours')} description={t('admin.analytics.peak_hours_description')} ready={heat != null} empty={heat?.peak_hours?.empty} emptyTitle={t('admin.analytics.no_sessions')} emptyText={t('admin.analytics.no_appointments_fall_in_this_period')} icon={ClockIcon}>
        {heat?.peak_hours ? <PeakHoursArc data={heat.peak_hours} /> : null}
      </PanelChart>
    </section>
  );
});

const ChannelsSection = memo(function ChannelsSection({ data }: { data: Payload.ChannelsSection | undefined }) {
  const [group, setGroup] = useState('all');
  const whatsappBuilder = useCallback((whatsapp: Payload.WhatsAppSeries) => whatsappChart(whatsapp, group), [group]);
  return (
    <section className="flex flex-col gap-4" aria-labelledby="aa-channels-title">
      <SectionHeading id="aa-channels-title" title={t('admin.analytics.messaging_ai')} description={t('admin.analytics.whatsapp_messages_and_ai_requests_which_are')} />
      <AdminGrid columns={2}>
        <PanelChart title={t('admin.analytics.whatsapp_messages')} description={t('admin.analytics.messages_handed_to_whatsapp_delivered_and')} ready={data != null} empty={data?.whatsapp?.empty} emptyTitle={t('admin.analytics.no_messages')} emptyText={t('admin.analytics.no_whats_app_message_was_sent_in_this')} icon={MessagesSquareIcon} actions={<Switcher label={t('admin.analytics.template_group')} value={group} options={whatsappOptions()} onChange={setGroup} />}>
          {data && (
            <>
              <AnalyticsChart build={whatsappBuilder} data={data.whatsapp} label={t('admin.analytics.whatsapp_messages_sent_delivered_and_failed')} />
              {data.whatsapp.delivery_started_on ? <Text tone="muted" size="caption">{t('admin.analytics.delivery_tracking_started_on')}{data.whatsapp.delivery_started_on}.</Text> : !data.whatsapp.delivery_tracked ? <Text tone="muted" size="caption">{t('admin.analytics.delivery_receipts_are_not_tracked_yet_only')}</Text> : null}
              <StatGrid columns="auto">
                <WhatsAppStats stats={data.whatsapp.stats} />
              </StatGrid>
            </>
          )}
        </PanelChart>
        <PanelChart title={t('admin.analytics.ai_usage')} description={t('admin.analytics.case_brief_requests_per_bucket_bars_failed')} ready={data != null} empty={data?.ai?.empty} emptyTitle={t('admin.analytics.no_ai_requests')} emptyText={t('admin.analytics.no_ai_request_was_made_in_this_period')} icon={CpuIcon}>
          {data?.ai ? <AnalyticsChart build={aiChart} data={data.ai} label={t('admin.analytics.ai_requests_and_tokens_over_time')} /> : null}
        </PanelChart>
      </AdminGrid>
    </section>
  );
});

function WhatsAppStats({ stats }: { stats: Payload.ChannelsSection['whatsapp']['stats'] }) {
  return (
    <>
      <AdminStatCard icon={<Icon icon={CircleCheckIcon} />} label={t('admin.analytics.success_rate')} value={stats.success_rate === null ? '—' : `${formatCount(stats.success_rate, 1)}%`} helper={`${formatCount(stats.total - stats.failed)} of ${formatCount(stats.total)}`} />
      <AdminStatCard icon={<Icon icon={CircleXIcon} />} label={t('admin.analytics.failed')} value={formatCount(stats.failed)} tone={stats.failed > 0 ? 'danger' : 'neutral'} helper={t('admin.analytics.failed_of_total', { total: formatCount(stats.total) })} />
    </>
  );
}

type PlanMixRow = Payload.RevenueSection['plan_mix']['rows'][number];
type CohortRow = Payload.RevenueSection['cohorts']['rows'][number];
type RankedRow = Payload.TopRow & { rank: number };
type AttentionRow = Payload.AttentionSection['rows'][number];

const planMixColumns = (currency: string): DataTableColumn<PlanMixRow>[] => [
  { key: 'plan', header: t('admin.analytics.plan'), primary: true, render: (row) => row.plan },
  { key: 'billing', header: t('admin.analytics.billing'), render: (row) => row.billing },
  { key: 'therapists', header: t('admin.analytics.therapists'), numeric: true, render: (row) => formatCount(row.therapists) },
  { key: 'mrr', header: t('admin.analytics.mrr'), numeric: true, render: (row) => formatMoney(row.mrr, currency) },
  {
    key: 'share',
    header: t('admin.analytics.share_of_mrr'),
    render: (row) => (
      <MeterValue value={Math.max(2, row.share)} label={`${row.plan} · ${row.billing}`}>{formatCount(row.share, 1)}%</MeterValue>
    ),
  },
];

const cohortColumns = (months: number): DataTableColumn<CohortRow>[] => [
  { key: 'label', header: t('admin.analytics.first_paid'), primary: true, render: (row) => row.label },
  { key: 'size', header: t('admin.analytics.therapists'), numeric: true, render: (row) => formatCount(row.size) },
  ...Array.from({ length: months }, (_, index): DataTableColumn<CohortRow> => ({
    key: `month-${index}`,
    header: `${t('admin.analytics.month')}${index}`,
    numeric: true,
    render: (row) => {
      const cell = row.cells[index] ?? null;
      if (cell === null) return <span className="sr-only">{t('admin.analytics.not_reached_yet')}</span>;
      const level = Math.min(5, Math.ceil(cell.percent / 20));
      return <span title={`${cell.count} of ${row.size} still paying`} className={cn('block rounded-sm px-2 py-1 text-center tabular-nums', cohortFill(level))}>{formatCount(cell.percent, 0)}%</span>;
    },
  })),
];

const therapistCell = (row: { therapist_id?: string | null; name: string }): ReactNode =>
  row.therapist_id ? <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${row.therapist_id}`}>{row.name}</PanelLink> : row.name;

const topColumns = (measureLabel: string, max: number): DataTableColumn<RankedRow>[] => [
  { key: 'rank', header: t('admin.analytics.rank'), numeric: true, render: (row) => row.rank },
  { key: 'name', header: t('admin.analytics.therapist'), primary: true, truncate: true, titleOf: (row) => row.name, render: (row) => therapistCell(row) },
  { key: 'plan', header: t('admin.analytics.plan'), render: (row) => row.plan },
  {
    key: 'value',
    header: measureLabel,
    render: (row) => (
      <MeterValue value={Math.max(2, Math.round((Number(row.value) / max) * 1000) / 10)} label={row.name}>{formatCount(Number(row.value), Number.isInteger(Number(row.value)) ? 0 : 1)}</MeterValue>
    ),
  },
];

const attentionColumns = (): DataTableColumn<AttentionRow>[] => [
  { key: 'name', header: t('admin.analytics.therapist'), primary: true, truncate: true, titleOf: (row) => row.name, render: (row) => therapistCell(row) },
  { key: 'plan', header: t('admin.analytics.plan'), render: (row) => row.plan },
  {
    key: 'reason',
    header: t('admin.analytics.reason'),
    render: (row) => (
      <>
        <Badge tone={ATTENTION_TONES[row.reason] ?? 'neutral'}>{row.reason_label}</Badge>
        {row.extra && row.extra.length > 0 ? <span title={row.extra.join(', ')}> +{row.extra.length}</span> : null}
      </>
    ),
  },
  { key: 'last_seen', header: t('admin.analytics.last_seen'), render: (row) => row.last_seen ?? t('admin.analytics.never') },
  { key: 'ends_at', header: t('admin.analytics.subscription_ends'), render: (row) => row.ends_at ?? '—' },
];

const TherapistsSection = memo(function TherapistsSection({ top, attention, therapistFiltered, slice, onClearSlice }: { top: Payload.TopSection | undefined; attention: Payload.AttentionSection | undefined; therapistFiltered: boolean; slice: Payload.Slice | null; onClearSlice: () => void }) {
  const [measure, setMeasure] = useState('sessions');
  const [expanded, setExpanded] = useState(false);
  const wanted = slice?.filters ?? [];
  const filtering = wanted.length > 0;
  const rows = attention?.rows ?? [];
  const visibleRows = rows.filter((row, index) => (filtering ? wanted.some((reason) => row.reasons?.includes(reason)) : expanded || index < ATTENTION_PREVIEW));
  const canExpand = !filtering && rows.length > ATTENTION_PREVIEW;
  const metric = top?.metrics[measure];
  const topMax = Math.max(1, ...(metric?.rows ?? []).map((row) => Number(row.value)));
  const hidden = therapistFiltered || top?.hidden;
  const emptyTop = top != null && Object.values(top.metrics ?? {}).every((metric) => metric.rows.length === 0);
  return (
    <section className="flex flex-col gap-4" aria-labelledby="aa-therapists-title">
      <SectionHeading id="aa-therapists-title" title={t('admin.analytics.therapists')} description={t('admin.analytics.who_drives_usage_and_who_needs_a_follow_up')} />
      {!hidden && (
        <PanelChart title={t('admin.analytics.top_therapists')} description={t('admin.analytics.the_ten_therapists_with_the_highest_value')} ready={top != null} empty={emptyTop} emptyTitle={t('admin.analytics.no_activity')} emptyText={t('admin.analytics.no_therapist_has_activity_in_this_period')} icon={TrophyIcon} actions={<Switcher label={t('admin.analytics.measure')} value={measure} options={topOptions()} onChange={setMeasure} />}>
          {metric ? (
            metric.rows.length === 0 ? <Text tone="muted">{t('admin.analytics.no_therapist_has')}{String(metric.label).toLowerCase()}{t('admin.analytics.in_this_period')}</Text> : (
              <DataTable
                appearance="admin"
                columns={topColumns(metric.label, topMax)}
                rows={metric.rows.map((row, index) => ({ ...row, rank: index + 1 }))}
                rowKey={(row) => row.therapist_id ?? row.rank}
              />
            )
          ) : null}
        </PanelChart>
      )}
      <PanelChart title={t('admin.analytics.needs_attention')} description={t('admin.analytics.therapists_who_need_a_follow_up_with_the')} ready={attention != null} empty={attention?.rows?.length === 0} emptyTitle={t('admin.analytics.nothing_needs_attention')} emptyText={t('admin.analytics.no_therapist_matches_an_attention_rule_right_now')} icon={CircleCheckIcon}>
        {attention && (
          <div className="flex flex-col gap-3">
            <div className="w-full min-w-0">
              <DataTable
                appearance="admin"
                columns={attentionColumns()}
                rows={visibleRows}
                rowKey={(row, index) => row.therapist_id ?? index}
              />
            </div>
            <footer className="flex flex-wrap items-center gap-2">
              <Text as="span" tone="muted">{t('admin.analytics.showing_count', { shown: visibleRows.length, total: formatCount(attention.total) })}</Text>
              {canExpand ? <Button type="button" variant="secondary" onClick={() => setExpanded((open) => !open)}>{expanded ? t('admin.analytics.show_fewer') : t('admin.analytics.view_all')}</Button> : null}
              {filtering ? <Button type="button" variant="secondary" onClick={onClearSlice}>{t('admin.analytics.clear_filter')}</Button> : null}
            </footer>
          </div>
        )}
      </PanelChart>
    </section>
  );
});

function Heatmap({ rows, hours, caption, noun = 'sessions', singular = 'session', hasOther = false }: { rows: Payload.HeatRow[]; hours: number[]; caption: string; noun?: string; singular?: string; hasOther?: boolean }) {
  return (
    <>
      <div className="w-full min-w-0" tabIndex={0} role="region" aria-label={t('admin.analytics.caption_scrolls_sideways_on_small_screens', { caption })}>
        <div className="flex flex-col gap-1" aria-hidden="true">
          <div className="flex gap-1">
            <span className="sr-only">{t('admin.analytics.day')}</span>
            <HeatDayLabel />
            {hours.map((hour) => <HeatHourLabel key={hour}>{String(hour).padStart(2, '0')}</HeatHourLabel>)}
            {hasOther ? <HeatHourLabel>+</HeatHourLabel> : null}
          </div>
          {rows.map((row) => (
            <div key={row.day} className="flex gap-1 items-center">
              <HeatDayLabel>{String(row.day).slice(0, 3)}</HeatDayLabel>
              {row.cells.map((cell) => (
                <HeatCell key={cell.hour} level={cell.level} title={`${row.day} ${String(cell.hour).padStart(2, '0')}:00, ${formatCount(cell.value)} ${cell.value === 1 ? singular : noun}`} />
              ))}
              {hasOther ? (
                <HeatCell level={row.other.level} title={t('admin.analytics.day_other_hours_value_noun', { day: row.day, value: formatCount(row.other.value), noun })} />
              ) : null}
            </div>
          ))}
        </div>
      </div>
      <table className="sr-only">
        <caption>{caption}</caption>
        <thead>
          <tr>
            <th scope="col">{t('admin.analytics.day')}</th>
            {hours.map((hour) => <th key={hour} scope="col">{String(hour).padStart(2, '0')}:00</th>)}
            {hasOther ? <th scope="col">{t('admin.analytics.other_hours')}</th> : null}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.day}>
              <th scope="row">{row.day}</th>
              {row.cells.map((cell) => <td key={cell.hour}>{cell.value}</td>)}
              {hasOther ? <td>{row.other.value}</td> : null}
            </tr>
          ))}
        </tbody>
      </table>
    </>
  );
}
