import { memo, useEffect, useMemo, useState, type ReactNode } from 'react';
import type { Chart } from 'chart.js';
import { loadChart } from '@/components/common/canvas/charts/loadChart';
import { cssVar } from '../../lib/theme/cssVar';
import {
  ArrowUpDownIcon,
  BanknoteIcon,
  CalendarDaysIcon,
  ChartColumnIcon,
  ChartPieIcon,
  CheckIcon,
  CircleCheckIcon,
  ClockIcon,
  CpuIcon,
  FunnelIcon,
  Icon,
  LayersIcon,
  MessagesSquareIcon,
  TableIcon,
  TrophyIcon,
  UsersIcon,
} from '@/components/common/icons';
import { isAxiosError } from 'axios';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { PeriodPicker } from '@/components/common/PeriodPicker';
import { Select } from '@/components/common/Select';
import { Badge } from '@/components/common/Badge';
import { TableFrame } from '@/components/common/TableFrame';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ChartCard } from '@/components/common/ChartCard';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Skeleton } from '@/components/common/Skeleton';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queuePanelExport } from '../../lib/api/queuePanelExport';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { formatCount, formatMoney, formatPrevious, formatRevenueCard, people } from './analyticsFormat';
import type * as Payload from './analyticsTypes';
import { installAdminAnalytics } from './adminAnalyticsRuntime';
import { DatePicker } from '@/components/common/DatePicker';
import { Combobox } from '@/components/common/Combobox';
import { t } from '@/lib/i18n/t';

declare global {
  interface Window {
    Chart: typeof Chart;
    __adminAnalytics?: {
      destroy: () => void;
      renderSection: (section: string) => void;
      setSwitch: (name: string, key: string) => void;
    };
  }
}

const PRESETS: Array<[string, string]> = [
  ['7_days', '7 days'],
  ['30_days', '30 days'],
  ['90_days', '90 days'],
  ['12_months', '12 months'],
  ['custom', 'Custom'],
];
const WHATSAPP_OPTIONS: Array<[string, string]> = [
  ['all', 'All'],
  ['reminder_clinic', 'Clinic reminder'],
  ['reminder_private', 'Private reminder'],
  ['activation', 'Activation'],
  ['subscription_expiry', 'Subscription expiry'],
];
const TOP_OPTIONS: Array<[string, string]> = [
  ['sessions', 'Sessions'],
  ['new_patients', 'New patients'],
  ['cases_opened', 'Cases opened'],
  ['whatsapp_sent', 'WhatsApp sent'],
  ['ai_requests', 'AI requests'],
  ['active_days', 'Active days'],
  ['active_hours', 'Active hours'],
];
const NAV = [
  ['aa-overview', 'Overview'],
  ['aa-revenue', 'Revenue'],
  ['aa-growth', 'Growth'],
  ['aa-engagement', 'Engagement'],
  ['aa-sessions', 'Sessions'],
  ['aa-channels', 'Messaging & AI'],
  ['aa-therapists', 'Therapists'],
] as const;

function swatch(color: string): string {
  return cssVar(`--chart-${color}`) || cssVar('--chart-slate');
}

type Filters = { period: string; dateFrom: string; dateTo: string; compare: boolean; plan: string; therapist: string };
type Plan = { id: string; name: string };
type Meta = { summary: string; cache: { label: string }; plans: Plan[]; selected_therapist: string; sections: string[] };
type Suggestion = { id: string; name: string };

const initialFilters: Filters = { period: '30_days', dateFrom: '', dateTo: '', compare: true, plan: '', therapist: '' };

function errorText(error: unknown): string {
  if (!isAxiosError(error) || error.code === 'ERR_CANCELED') return '';
  const errors = error.response?.data?.errors;
  if (errors && typeof errors === 'object') {
    const first = Object.values(errors).flat()[0];
    if (typeof first === 'string') return first;
  }
  return typeof error.response?.data?.message === 'string' ? error.response.data.message : t('admin.analytics.check_the_analytics_filters');
}

function paramsOf(filters: Filters) {
  return {
    period: filters.period,
    date_from: filters.dateFrom,
    date_to: filters.dateTo,
    compare: filters.compare ? 1 : 0,
    plan: filters.plan || undefined,
    therapist: filters.therapist || undefined,
  };
}

function ChartBody({ height = 280, children }: { height?: number; children?: ReactNode }) {
  return <div className="w-full min-w-0" style={{ height }}>{children}</div>;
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
      <p>{description}</p>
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

function Switcher({ name, label, options }: { name: string; label: string; options: Array<[string, string]> }) {
  return (
    <div data-aa-switch={name}>
      <Select
        aria-label={label}
        data-aa-switch-select=""
        defaultValue={options[0]?.[0]}
        onChange={(event) => window.__adminAnalytics?.setSwitch(name, event.target.value)}
      >
        {options.map(([key, text]) => (
          <option key={key} value={key}>{text}</option>
        ))}
      </Select>
    </div>
  );
}

export function AnalyticsPage() {
  usePageMeta({ title: t('admin.analytics.analytics'), breadcrumbs: [{ url: null, label: t('admin.analytics.analytics') }] });
  const [draft, setDraft] = useState<Filters>(initialFilters);
  const [applied, setApplied] = useState<Filters>(initialFilters);
  const [meta, setMeta] = useState<Meta | null>(null);
  const [sections, setSections] = useState<Payload.AnalyticsSections>({});
  const [loadError, setLoadError] = useState('');
  const [loadFailed, setLoadFailed] = useState(false);
  const [chartsReady, setChartsReady] = useState(false);
  const [query, setQuery] = useState('');
  const [therapistName, setTherapistName] = useState('');
  const [suggestions, setSuggestions] = useState<Suggestion[]>([]);
  const [exporting, setExporting] = useState(false);
  const [attempt, setAttempt] = useState(0);
  const params = useMemo(() => paramsOf(applied), [applied]);
  const [loadedFor, setLoadedFor] = useState({ params, attempt });
  if (loadedFor.params !== params || loadedFor.attempt !== attempt) {
    setLoadedFor({ params, attempt });
    setSections({});
    setMeta(null);
    setLoadError('');
    setLoadFailed(false);
  }
  const visibleSuggestions = query.trim() === '' ? [] : suggestions;

  useEffect(() => {
    let alive = true;
    void loadChart().then((ChartClass) => {
      if (!alive) return;
      window.Chart = ChartClass;
      installAdminAnalytics();
      setChartsReady(true);
    });
    return () => {
      alive = false;
      window.__adminAnalytics?.destroy();
    };
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    window.__adminAnalytics?.destroy();
    (async () => {
      try {
        const response = await api.get<{ data: Meta }>('/admin/analytics', { params, signal: controller.signal });
        if (controller.signal.aborted) return;
        setMeta(response.data.data);
        const queue = [...response.data.data.sections];
        const workers = Array.from({ length: Math.min(4, queue.length) }, async () => {
          while (queue.length > 0 && !controller.signal.aborted) {
            const key = queue.shift();
            if (key === undefined) return;
            const section = await api.get(`/admin/analytics/sections/${key}`, { params, signal: controller.signal });
            if (controller.signal.aborted) return;
            setSections((current) => ({ ...current, [key]: section.data.data }));
          }
        });
        await Promise.all(workers);
      } catch (error) {
        if (controller.signal.aborted) return;
        const text = errorText(error);
        setLoadError(text);
        setLoadFailed(true);
        if (text) toast({ title: t('admin.analytics.check_the_analytics_filters'), body: text, status: 'warning' });
      }
    })();
    return () => controller.abort();
  }, [params, attempt]);

  useEffect(() => {
    const term = query.trim();
    if (term.length < 1) {
      return;
    }
    const timer = window.setTimeout(async () => {
      const response = await api.get<{ data: Suggestion[] }>('/admin/analytics/therapists', { params: { q: term } });
      setSuggestions(response.data.data);
    }, 250);
    return () => window.clearTimeout(timer);
  }, [query]);

  const choosePeriod = (period: string) => {
    const next = { ...draft, period, dateFrom: '', dateTo: '' };
    setDraft(next);
    setApplied(next);
  };

  const exportCsv = async () => {
    setExporting(true);
    await queuePanelExport('/admin-dashboard/exports/analytics', {
      period: applied.period,
      date_from: applied.dateFrom || undefined,
      date_to: applied.dateTo || undefined,
      compare: applied.compare ? '1' : '0',
      plan_id: applied.plan || undefined,
      therapist_id: applied.therapist || undefined,
    });
    setExporting(false);
  };

  return (
    <Page>
      <PageHeader
        title={t('admin.analytics.analytics')}
        subtitle={t('admin.analytics.how_therapists_use_thera_link_and_how_the')}
        actions={
          <Button type="button" variant="secondary" disabled={exporting} busy={exporting} busyLabel={t('admin.analytics.exporting')} onClick={exportCsv}>{t('admin.analytics.export')}</Button>
        }
      />

      <div className="flex flex-col gap-6" data-spa-metrics="">
        <Card title={t('admin.analytics.filters')} subtitle={meta ? `${meta.summary} · ${meta.cache.label}` : undefined}>
          <div className="flex flex-col gap-4">
            <PeriodPicker
              value={draft.period}
              onChange={choosePeriod}
              options={PRESETS.map(([value, label]) => ({ value, label }))}
              custom={(
                <div className="flex flex-wrap items-end gap-3">
                  <Field id="spa-metrics-from" label={t('admin.analytics.from')}>
                    <DatePicker id="spa-metrics-from" value={draft.dateFrom} onChange={(value) => setDraft({ ...draft, dateFrom: value })} />
                  </Field>
                  <Field id="spa-metrics-to" label={t('admin.analytics.to')}>
                    <DatePicker id="spa-metrics-to" value={draft.dateTo} onChange={(value) => setDraft({ ...draft, dateTo: value })} />
                  </Field>
                  <Button type="button" variant="secondary" onClick={() => choosePeriod('30_days')}>{t('admin.analytics.clear_dates')}</Button>
                </div>
              )}
            />
            <Toolbar
              filters={
                <>
                  <FilterSelect
                    value={draft.plan}
                    options={[{ value: '', label: t('admin.analytics.all_plans') }, ...(meta?.plans ?? []).map((plan) => ({ value: plan.id, label: plan.name }))]}
                    onChange={(value) => setDraft({ ...draft, plan: value })}
                  />
                  <div className="flex items-center gap-2 min-w-0">
                    <Combobox
                      id="spa-metrics-person"
                      width="md"
                      options={visibleSuggestions}
                      getKey={(row) => row.id}
                      value={draft.therapist}
                      valueLabel={therapistName || meta?.selected_therapist || undefined}
                      onChange={(row) => { setDraft({ ...draft, therapist: row.id }); setTherapistName(row.name); }}
                      onQueryChange={setQuery}
                      renderValue={(row) => row.name}
                      renderOption={(row) => row.name}
                      placeholder={t('admin.analytics.all_therapists')}
                      searchPlaceholder="Search therapists…"
                      emptyText={query.trim() === '' ? t('admin.analytics.type_a_name_to_search') : t('admin.analytics.no_therapists_match')}
                      aria-label={t('admin.analytics.filter_by_therapist')}
                    />
                    {draft.therapist !== '' && (
                      <Button type="button" variant="secondary" size="sm" onClick={() => { setDraft({ ...draft, therapist: '' }); setTherapistName(''); setQuery(''); setSuggestions([]); }}>{t('admin.analytics.clear_therapist')}</Button>
                    )}
                  </div>
                  <Checkbox checked={draft.compare} label={t('admin.analytics.compare_with_previous')} onCheckedChange={(checked) => setDraft({ ...draft, compare: checked })} />
                  <Button type="button" variant="primary" icon={<Icon icon={CheckIcon} />} onClick={() => setApplied(draft)}>{t('admin.analytics.apply')}</Button>
                </>
              }
            />
            {loadError ? <p>{loadError}</p> : null}
          </div>
        </Card>

        {loadFailed && meta === null ? <ErrorState onRetry={() => setAttempt((count) => count + 1)} /> : null}

        <nav className="flex flex-wrap gap-2" aria-label={t('admin.analytics.analytics_sections')} data-aa-nav="">
          {NAV.map(([anchor, text]) => (
            <a key={anchor} href={`#${anchor}`} data-aa-nav={anchor} data-aa-nav-link="">{text}</a>
          ))}
        </nav>

        <section className="flex flex-col gap-4" id="aa-overview" data-aa-section="" aria-labelledby="aa-overview-title">
          <div>
            <h2 id="aa-overview-title">{t('admin.analytics.overview')}</h2>
            <p>{t('admin.analytics.the_platform_at_a_glance_for_the_selected')}</p>
          </div>
          <KpiRow section="kpi_primary" label={t('admin.analytics.key_metrics')} data={sections.kpi_primary} chartsReady={chartsReady} />
          <KpiRow section="kpi_secondary" label={t('admin.analytics.more_key_metrics')} data={sections.kpi_secondary} chartsReady={chartsReady} compact />
        </section>

        <RevenueSection data={sections.revenue} chartsReady={chartsReady} />
        <GrowthSection data={sections.growth} chartsReady={chartsReady} />
        <EngagementSection data={sections.engagement} usage={sections.therapist_usage} distributions={sections.distributions} chartsReady={chartsReady} />
        <SessionsSection sessions={sections.sessions} heat={sections.sessions_heatmap} chartsReady={chartsReady} />
        <ChannelsSection data={sections.usage} chartsReady={chartsReady} />
        <TherapistsSection top={sections.top} attention={sections.attention} therapistFiltered={applied.therapist !== ''} chartsReady={chartsReady} />
      </div>
    </Page>
  );
}

function SectionData({ name, data, chartsReady }: { name: string; data: unknown; chartsReady: boolean }) {
  useEffect(() => {
    const node = document.getElementById(`spa-metrics-data-${name}`);
    if (node) node.textContent = JSON.stringify(data ?? null);
    if (chartsReady && data) window.__adminAnalytics?.renderSection(name);
  }, [name, data, chartsReady]);
  return <script id={`spa-metrics-data-${name}`} type="application/json" />;
}

const KpiRow = memo(function KpiRow({ section, label, data, chartsReady, compact = false }: { section: string; label: string; data: Payload.KpiSection | undefined; chartsReady: boolean; compact?: boolean }) {
  return (
    <section className="flex flex-col gap-3" aria-label={label}>
      <SectionData name={section} data={data} chartsReady={chartsReady} />
      <StatGrid>
        {data
          ? data.cards.map((card) => {
              const change = card.change
                ? `${card.change.direction === 'up' ? '↑ ' : card.change.direction === 'down' ? '↓ ' : ''}${card.change.label}${card.previous != null ? ` vs ${formatCount(Number(card.previous))}` : ''}`
                : card.trend_from
                  ? 'No history yet'
                  : card.note ?? undefined;
              const tone = card.change?.direction === 'up' ? 'success' : card.change?.direction === 'down' ? 'danger' : 'neutral';
              return (
                <div key={card.key} className="flex flex-col gap-2" data-card={card.key}>
                  <StatCard
                    label={card.label}
                    value={`${formatCount(Number(card.value), Number.isInteger(Number(card.value)) ? 0 : 1)}${card.suffix ?? ''}`}
                    delta={change}
                    tone={tone}
                  />
                  {!compact && (
                    card.spark
                      ? <ChartBody height={36}><canvas data-aa-spark="" data-section={section} data-card={card.key} role="img" aria-label={`${card.label} trend`} /></ChartBody>
                      : <div aria-hidden="true" />
                  )}
                  {card.secondary ? <Badge tone={card.secondary.tone === 'negative' ? 'danger' : 'neutral'}>{card.secondary.text}</Badge> : null}
                </div>
              );
            })
          : Array.from({ length: 6 }, (_, index) => <StatCard key={index} label={t('admin.analytics.loading')} value="—" loading />)}
      </StatGrid>
    </section>
  );
});

const RevenueSection = memo(function RevenueSection({ data, chartsReady }: { data: Payload.RevenueSection | undefined; chartsReady: boolean }) {
  const currency = data?.currency ?? 'USD';
  return (
    <section className="flex flex-col gap-4" id="aa-revenue" data-aa-section="" aria-labelledby="aa-revenue-title">
      <SectionData name="revenue" data={data} chartsReady={chartsReady} />
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 id="aa-revenue-title">{t('admin.analytics.revenue_retention')}</h2>
          <p>{t('admin.analytics.recurring_revenue_from_paying_therapists')}</p>
        </div>
        {data?.other_currencies && data.other_currencies.length > 0 ? <Badge tone="neutral">{t('admin.analytics.shown_in')}{currency}{t('admin.analytics.also_billed_in')}{data.other_currencies.join(', ')}</Badge> : null}
      </div>
      {!data ? (
        <StatGrid>{Array.from({ length: 8 }, (_, index) => <StatCard key={index} label={t('admin.analytics.loading')} value="—" loading />)}</StatGrid>
      ) : data.empty ? (
        <EmptyState title={t('admin.analytics.no_recurring_revenue_yet')} description={t('admin.analytics.no_therapist_has_a_real_paid_subscription')} icon={BanknoteIcon} size="compact" />
      ) : (
        <>
          <StatGrid>
            {data.cards.map((card, index) => {
              const change = card.change
                ? `${card.change.direction === 'up' ? '↑ ' : card.change.direction === 'down' ? '↓ ' : ''}${card.format === 'money' && card.signed ? formatMoney(card.change.absolute, currency, true) : card.change.label}`
                : formatPrevious(card, currency) || (card.value === null ? 'Not enough data' : undefined);
              return (
                <div key={card.key} className="flex flex-col gap-2" data-card={card.key}>
                  <StatCard
                    label={card.label}
                    value={formatRevenueCard(card, currency)}
                    delta={change}
                    tone={card.change?.tone === 'bad' || card.change?.direction === 'down' ? 'danger' : card.change?.direction === 'up' ? 'success' : 'neutral'}
                  />
                  {index < 4 && (
                    card.spark
                      ? <ChartBody height={36}><canvas data-aa-spark="" data-section="revenue" data-card={card.key} role="img" aria-label={`${card.label} trend`} /></ChartBody>
                      : <div aria-hidden="true" />
                  )}
                </div>
              );
            })}
          </StatGrid>
          <div className="grid gap-4 lg:grid-cols-2">
            <div className="flex flex-col gap-4">
              <PanelChart title={t('admin.analytics.mrr_movements')} description={t('admin.analytics.what_changed_recurring_revenue_in_each')} ready empty={data.movements.empty} emptyTitle={t('admin.analytics.no_mrr_movement')} emptyText={t('admin.analytics.no_paid_subscription_started_changed_or_ended_in')} icon={ArrowUpDownIcon}>
                <ChartBody height={320}><canvas data-aa-chart="mrr" data-section="revenue" role="img" aria-label={t('admin.analytics.mrr_movements_and_mrr_over_time')} /></ChartBody>
              </PanelChart>
            </div>
            <Card title={t('admin.analytics.mrr_bridge')} subtitle={t('admin.analytics.from_mrr_at_the_start_of_the_period')}>
              <dl className="flex flex-col gap-2">
                <div className="flex items-center justify-between gap-2"><dt>{t('admin.analytics.starting_mrr')}</dt><dd>{formatMoney(data.retention.opening_mrr, currency)}</dd></div>
                <div className="flex items-center justify-between gap-2"><dt>{t('admin.analytics.new')}{people(data.movements.counts.new, 'therapist', 'therapists')})</dt><dd>{formatMoney(data.movements.totals.new, currency, true)}</dd></div>
                <div className="flex items-center justify-between gap-2"><dt>{t('admin.analytics.expansion')}</dt><dd>{formatMoney(data.movements.totals.expansion, currency, true)}</dd></div>
                <div className="flex items-center justify-between gap-2"><dt>{t('admin.analytics.reactivation')}{people(data.movements.counts.reactivation, 'therapist', 'therapists')})</dt><dd>{formatMoney(data.movements.totals.reactivation, currency, true)}</dd></div>
                <div className="flex items-center justify-between gap-2"><dt>{t('admin.analytics.contraction')}</dt><dd>{formatMoney(-data.movements.totals.contraction, currency)}</dd></div>
                <div className="flex items-center justify-between gap-2"><dt>{t('admin.analytics.churn')}{people(data.movements.counts.churn, 'therapist', 'therapists')})</dt><dd>{formatMoney(-data.movements.totals.churn, currency)}</dd></div>
                <div className="flex items-center justify-between gap-2"><dt>{t('admin.analytics.mrr_now')}</dt><dd>{formatMoney(data.cards[0]?.value ?? null, currency)}</dd></div>
              </dl>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <p>{t('admin.analytics.cash_collected')}</p>
                  <strong>{formatMoney(data.cash.amount, currency)}</strong>
                  {data.cash.change ? <p>{data.cash.change.label}{t('admin.analytics.vs')}{formatMoney(data.cash.previous, currency)}</p> : null}
                </div>
                <div>
                  <p>{t('admin.analytics.refunded')}</p>
                  <strong>{formatMoney(data.cash.refunded, currency)}</strong>
                </div>
              </div>
            </Card>
          </div>
          <div className="grid gap-4 lg:grid-cols-2">
            <PanelChart title={t('admin.analytics.plan_mix')} description={t('admin.analytics.paying_therapists_and_mrr_by_plan_and')} ready empty={data.plan_mix.rows.length === 0} emptyTitle={t('admin.analytics.no_paying_therapists')} emptyText={t('admin.analytics.nobody_is_on_a_paid_plan_right_now')} icon={LayersIcon}>
              <div className="flex flex-col gap-2">
                {data.plan_mix.rows.map((row) => (
                  <div key={`${row.plan}-${row.billing}`} className="flex flex-col gap-1">
                    <div className="flex items-center justify-between gap-2">
                      <span>{row.plan} · {row.billing}</span>
                      <span>{formatCount(row.therapists)} · {formatMoney(row.mrr, currency)}</span>
                    </div>
                    <div className="w-full" style={{ height: 8, background: 'var(--chart-track)', borderRadius: 999 }}>
                      <div style={{ width: `${Math.max(2, row.share)}%`, height: '100%', background: 'var(--chart-teal)', borderRadius: 999 }} />
                    </div>
                    <span>{formatCount(row.share, 1)}{t('admin.analytics.of_mrr')}</span>
                  </div>
                ))}
              </div>
            </PanelChart>
            <PanelChart title={t('admin.analytics.retention_and_conversion')} description={t('admin.analytics.how_the_therapists_paying_at_the_start_of')} ready empty={false} emptyTitle="" emptyText="" icon={ChartColumnIcon}>
              <StatGrid>
                <StatCard label={t('admin.analytics.net_revenue_retention')} value={data.retention.nrr === null ? '—' : `${formatCount(data.retention.nrr, 1)}%`} delta={t('admin.analytics.includes_upgrades_and_downgrades')} />
                <StatCard label={t('admin.analytics.gross_revenue_retention')} value={data.retention.grr === null ? '—' : `${formatCount(data.retention.grr, 1)}%`} delta={t('admin.analytics.upgrades_left_out_100_means_nothing_lost')} />
                <StatCard label={t('admin.analytics.therapist_churn')} value={data.retention.logo_churn === null ? '—' : `${formatCount(data.retention.logo_churn, 1)}%`} delta={data.retention.paying_open > 0 ? `${data.retention.churned} of ${data.retention.paying_open} who were paying at the start` : t('admin.analytics.nobody_was_paying_at_the_start')} />
                <StatCard label={t('admin.analytics.trial_to_paid')} value={data.trial.rate === null ? '—' : `${formatCount(data.trial.rate, 1)}%`} delta={data.trial.started > 0 ? `${data.trial.converted} of ${data.trial.started} trials started in this period${data.trial.median_days !== null ? ` · median ${people(data.trial.median_days, 'day', 'days')} to pay` : ''}` : t('admin.analytics.no_trial_started_in_this_period')} />
              </StatGrid>
            </PanelChart>
          </div>
          <PanelChart title={t('admin.analytics.paid_cohorts')} description={t('admin.analytics.therapists_grouped_by_the_month_of_their')} ready empty={data.cohorts.rows.length === 0} emptyTitle={t('admin.analytics.no_paid_cohorts')} emptyText={t('admin.analytics.no_therapist_made_a_first_payment_in_the')} icon={TableIcon}>
            <TableFrame label={t('admin.analytics.paid_cohort_retention')}>
              <table>
                <thead>
                  <tr>
                    <th scope="col">{t('admin.analytics.first_paid')}</th>
                    <th scope="col">{t('admin.analytics.therapists')}</th>
                    {Array.from({ length: data.cohorts.columns }, (_, index) => <th key={index} scope="col">{t('admin.analytics.month')}{index}</th>)}
                  </tr>
                </thead>
                <tbody>
                  {data.cohorts.rows.map((row) => (
                    <tr key={row.label}>
                      <th scope="row">{row.label}</th>
                      <td>{formatCount(row.size)}</td>
                      {Array.from({ length: data.cohorts.columns }, (_, index) => {
                        const cell = row.cells[index] ?? null;
                        if (cell === null) return <td key={index} aria-label={t('admin.analytics.not_reached_yet')} />;
                        const level = Math.min(5, Math.ceil(cell.percent / 20));
                        return <td key={index} title={`${cell.count} of ${row.size} still paying`} style={{ background: `var(--chart-cohort-${level})` }}>{formatCount(cell.percent, 0)}%</td>;
                      })}
                    </tr>
                  ))}
                </tbody>
              </table>
            </TableFrame>
          </PanelChart>
        </>
      )}
    </section>
  );
});

const GrowthSection = memo(function GrowthSection({ data, chartsReady }: { data: Payload.GrowthSection | undefined; chartsReady: boolean }) {
  return (
    <section className="flex flex-col gap-4" id="aa-growth" data-aa-section="" aria-labelledby="aa-growth-title">
      <SectionData name="growth" data={data} chartsReady={chartsReady} />
      <div>
        <h2 id="aa-growth-title">{t('admin.analytics.growth_subscriptions')}</h2>
        <p>{t('admin.analytics.how_the_therapist_and_patient_base_is')}</p>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <div className="flex flex-col gap-4">
          <PanelChart title={t('admin.analytics.platform_growth')} description={t('admin.analytics.cumulative_therapists_and_patients_lines_and')} ready={data != null} empty={data?.growth?.empty} emptyTitle={t('admin.analytics.no_growth_data')} emptyText={t('admin.analytics.nothing_was_recorded_in_this_period')} icon={ChartColumnIcon}>
            <ChartBody height={320}><canvas data-aa-chart="growth" data-section="growth" role="img" aria-label={t('admin.analytics.platform_growth_cumulative_therapists')} /></ChartBody>
          </PanelChart>
        </div>
        <PanelChart title={t('admin.analytics.subscription_status')} description={t('admin.analytics.therapists_by_subscription_state_expiring')} ready={data != null} empty={data?.status?.empty} emptyTitle={t('admin.analytics.no_subscriptions')} emptyText={t('admin.analytics.no_therapist_matches_these_filters')} icon={ChartPieIcon}>
          {data && (
            <div className="flex flex-col gap-3">
              <ChartBody height={200}><canvas data-aa-chart="status" data-section="growth" role="img" aria-label={t('admin.analytics.subscription_status_donut')} /></ChartBody>
              <ul className="flex flex-col gap-1" aria-label={t('admin.analytics.subscription_status_legend')}>
                {data.status.slices.map((slice) => (
                  <li key={slice.key}>
                    <span data-aa-slice={slice.key} data-filters={(slice.filters ?? []).join(',')}>
                      <Button type="button" variant="secondary">
                        <span className="flex items-center gap-2">
                          <span aria-hidden="true" style={{ width: 10, height: 10, borderRadius: 2, background: swatch(slice.color) }} />
                          <span>{slice.label}</span>
                          <span>{formatCount(slice.value)} · {formatCount(slice.percent, 1)}%</span>
                        </span>
                      </Button>
                    </span>
                  </li>
                ))}
              </ul>
              <p>{formatCount(data.status.cancelled)}{t('admin.analytics.cancelled_in_this_period')}</p>
            </div>
          )}
        </PanelChart>
      </div>
    </section>
  );
});

const EngagementSection = memo(function EngagementSection({ data, usage, distributions, chartsReady }: { data: Payload.EngagementSection | undefined; usage: Payload.UsageSection | undefined; distributions: Payload.DistributionsSection | undefined; chartsReady: boolean }) {
  return (
    <section className="flex flex-col gap-4" id="aa-engagement" data-aa-section="" aria-labelledby="aa-engagement-title">
      <SectionData name="engagement" data={data} chartsReady={chartsReady} />
      <SectionData name="therapist_usage" data={usage} chartsReady={chartsReady} />
      <SectionData name="distributions" data={distributions} chartsReady={chartsReady} />
      <div>
        <h2 id="aa-engagement-title">{t('admin.analytics.activation_engagement')}</h2>
        <p>{t('admin.analytics.whether_new_therapists_get_started_how_often')}</p>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <PanelChart title={t('admin.analytics.therapist_funnel')} description={t('admin.analytics.leads_and_therapists_created_in_this_period')} ready={data != null} empty={data?.funnel?.empty} emptyTitle={t('admin.analytics.no_funnel_data')} emptyText={t('admin.analytics.no_leads_or_sign_ups_were_created_in')} icon={FunnelIcon}>
          <ChartBody><canvas data-aa-chart="funnel" data-section="engagement" role="img" aria-label={t('admin.analytics.funnel_from_leads_to_paying_therapists')} /></ChartBody>
          {data?.funnel?.note ? <p>{data.funnel.note}</p> : null}
        </PanelChart>
        <PanelChart title={t('admin.analytics.engagement')} description={t('admin.analytics.subscribed_therapists_by_how_recently_they')} ready={data != null} empty={data != null && data.segments.empty && data.weekly.empty} emptyTitle={t('admin.analytics.no_engagement_data')} emptyText={t('admin.analytics.no_subscribed_therapist_matches_these_filters')} icon={UsersIcon}>
          {data && (
            <div className="flex flex-col gap-3">
              <div className="grid gap-3 lg:grid-cols-2">
                <ChartBody height={200}><canvas data-aa-chart="segments" data-section="engagement" role="img" aria-label={t('admin.analytics.engagement_segments_donut')} /></ChartBody>
                <ul className="flex flex-col gap-1" aria-label={t('admin.analytics.engagement_segments_legend')}>
                  {data.segments.slices.map((slice) => (
                    <li key={slice.key} className="flex items-center justify-between gap-2">
                      <span className="flex items-center gap-2">
                          <span aria-hidden="true" style={{ width: 10, height: 10, borderRadius: 2, background: swatch(slice.color) }} />
                        <span>{slice.label}</span>
                      </span>
                      <span>{formatCount(slice.value)} · {formatCount(slice.percent, 1)}%</span>
                    </li>
                  ))}
                </ul>
              </div>
              {!data.weekly.empty ? (
                <ChartBody height={150}><canvas data-aa-chart="weekly" data-section="engagement" role="img" aria-label={t('admin.analytics.weekly_active_therapists')} /></ChartBody>
              ) : <p>{t('admin.analytics.weekly_activity_will_appear_once_therapists')}</p>}
              {data.weekly.tracking_started_on ? <p>{t('admin.analytics.tracking_started_on')}{data.weekly.tracking_started_on}.</p> : null}
            </div>
          )}
        </PanelChart>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        {usage?.empty ? (
          <div className="flex flex-col gap-4">
            <PanelChart title={usage.title ?? t('admin.analytics.when_therapists_use_thera_link')} description={t('admin.analytics.therapist_activity_by_weekday_and_hour_in')} ready empty emptyTitle={t('admin.analytics.no_activity_recorded_in_this_period')} emptyText={t('admin.analytics.activity_is_recorded_from_the_first_visit_after')} icon={ClockIcon} />
          </div>
        ) : (
          <>
            <div className="flex flex-col gap-4">
              <PanelChart title={usage?.title ?? t('admin.analytics.when_therapists_use_thera_link')} description={t('admin.analytics.distinct_therapists_active_in_each_weekday')} ready={usage != null} empty={false} emptyTitle={t('admin.analytics.no_activity_recorded_yet')} emptyText={t('admin.analytics.usage_tracking_starts_when_this_release_is_deployed')} icon={ClockIcon}>
                {usage && <Heatmap rows={usage.rows} hours={usage.hours} caption={t('admin.analytics.therapist_activity_by_weekday_and_hour')} noun={usage.single ? 'days active' : 'therapists active'} singular={usage.single ? 'day active' : 'therapist active'} />}
              </PanelChart>
            </div>
            <div className="flex flex-col gap-4">
              <PanelChart title={t('admin.analytics.by_hour')} description={t('admin.analytics.therapist_hours_per_hour_of_the_day')} ready={usage != null} empty={false} emptyTitle={t('admin.analytics.no_activity')} emptyText={t('admin.analytics.nothing_recorded_in_this_period')} icon={ClockIcon}>
                <ChartBody height={150}><canvas data-aa-chart="usage-hours" data-section="therapist_usage" role="img" aria-label={t('admin.analytics.therapist_activity_by_hour_of_day')} /></ChartBody>
              </PanelChart>
              <PanelChart title={t('admin.analytics.by_weekday')} description={t('admin.analytics.distinct_therapists_active_summed_over_each')} ready={usage != null} empty={false} emptyTitle={t('admin.analytics.no_activity')} emptyText={t('admin.analytics.nothing_recorded_in_this_period')} icon={CalendarDaysIcon}>
                <ChartBody height={150}><canvas data-aa-chart="usage-days" data-section="therapist_usage" role="img" aria-label={t('admin.analytics.therapist_activity_by_weekday')} /></ChartBody>
              </PanelChart>
            </div>
          </>
        )}
      </div>
      {usage && !usage.empty ? <p>{usage.summary}{usage.tracking_started_on ? t('admin.analytics.tracking_started_on_tracking_started_on', { tracking_started_on: usage.tracking_started_on }) : ''}</p> : null}
      <div className="grid gap-4 lg:grid-cols-2">
        <PanelChart title={t('admin.analytics.patients_per_therapist')} description={t('admin.analytics.subscribed_therapists_grouped_by_how_many')} ready={distributions != null} empty={distributions?.patients?.total === 0} emptyTitle={t('admin.analytics.no_subscribed_therapists')} emptyText={t('admin.analytics.no_subscribed_therapist_matches_these_filters')} icon={UsersIcon}>
          <ChartBody><canvas data-aa-chart="hist-patients" data-section="distributions" role="img" aria-label={t('admin.analytics.histogram_of_patients_per_therapist')} /></ChartBody>
        </PanelChart>
        <PanelChart title={t('admin.analytics.sessions_per_therapist')} description={t('admin.analytics.subscribed_therapists_grouped_by_completed')} ready={distributions != null} empty={distributions?.sessions?.total === 0} emptyTitle={t('admin.analytics.no_subscribed_therapists')} emptyText={t('admin.analytics.no_subscribed_therapist_matches_these_filters')} icon={CalendarDaysIcon}>
          <ChartBody><canvas data-aa-chart="hist-sessions" data-section="distributions" role="img" aria-label={t('admin.analytics.histogram_of_sessions_per_therapist')} /></ChartBody>
        </PanelChart>
      </div>
    </section>
  );
});

const SessionsSection = memo(function SessionsSection({ sessions, heat, chartsReady }: { sessions: Payload.SessionsSection | undefined; heat: Payload.SessionsHeatmapSection | undefined; chartsReady: boolean }) {
  return (
    <section className="flex flex-col gap-4" id="aa-sessions" data-aa-section="" aria-labelledby="aa-sessions-title">
      <SectionData name="sessions" data={sessions} chartsReady={chartsReady} />
      <SectionData name="sessions_heatmap" data={heat} chartsReady={chartsReady} />
      <div>
        <h2 id="aa-sessions-title">{t('admin.analytics.sessions')}</h2>
        <p>{t('admin.analytics.appointments_run_through_theralink_and_when')}</p>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <PanelChart title={t('admin.analytics.sessions')} description={t('admin.analytics.appointments_by_date_confirmed_by_the')} ready={sessions != null} empty={sessions?.series?.empty} emptyTitle={t('admin.analytics.no_sessions')} emptyText={t('admin.analytics.no_appointments_fall_in_this_period')} icon={CalendarDaysIcon}>
          <ChartBody><canvas data-aa-chart="sessions" data-section="sessions" role="img" aria-label={t('admin.analytics.sessions_per_bucket_stacked_by_outcome')} /></ChartBody>
        </PanelChart>
        <PanelChart title={t('admin.analytics.when_sessions_happen')} description={t('admin.analytics.sessions_by_weekday_and_hour_in_practice')} ready={heat != null} empty={heat?.heatmap?.empty} emptyTitle={t('admin.analytics.no_sessions')} emptyText={t('admin.analytics.no_appointments_fall_in_this_period')} icon={ClockIcon}>
          {heat && (
            <>
              <Heatmap rows={heat.heatmap.rows} hours={heat.heatmap.hours} caption={t('admin.analytics.sessions_by_weekday_and_hour')} hasOther />
              <p>{heat.heatmap.busiest}</p>
            </>
          )}
        </PanelChart>
      </div>
    </section>
  );
});

const ChannelsSection = memo(function ChannelsSection({ data, chartsReady }: { data: Payload.ChannelsSection | undefined; chartsReady: boolean }) {
  return (
    <section className="flex flex-col gap-4" id="aa-channels" data-aa-section="" aria-labelledby="aa-channels-title">
      <SectionData name="usage" data={data} chartsReady={chartsReady} />
      <div>
        <h2 id="aa-channels-title">{t('admin.analytics.messaging_ai')}</h2>
        <p>{t('admin.analytics.whatsapp_messages_and_ai_requests_which_are')}</p>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <PanelChart title={t('admin.analytics.whatsapp_messages')} description={t('admin.analytics.messages_handed_to_whatsapp_delivered_and')} ready={data != null} empty={data?.whatsapp?.empty} emptyTitle={t('admin.analytics.no_messages')} emptyText={t('admin.analytics.no_whats_app_message_was_sent_in_this')} icon={MessagesSquareIcon} actions={<Switcher name="whatsapp" label={t('admin.analytics.template_group')} options={WHATSAPP_OPTIONS} />}>
          {data && (
            <>
              <ChartBody><canvas data-aa-chart="whatsapp" data-section="usage" role="img" aria-label={t('admin.analytics.whatsapp_messages_sent_delivered_and_failed')} /></ChartBody>
              {data.whatsapp.delivery_started_on ? <p>{t('admin.analytics.delivery_tracking_started_on')}{data.whatsapp.delivery_started_on}.</p> : !data.whatsapp.delivery_tracked ? <p>{t('admin.analytics.delivery_receipts_are_not_tracked_yet_only')}</p> : null}
              <StatGrid>
                <WhatsAppStats stats={data.whatsapp.stats} />
              </StatGrid>
            </>
          )}
        </PanelChart>
        <PanelChart title={t('admin.analytics.ai_usage')} description={t('admin.analytics.case_brief_requests_per_bucket_bars_failed')} ready={data != null} empty={data?.ai?.empty} emptyTitle={t('admin.analytics.no_ai_requests')} emptyText={t('admin.analytics.no_ai_request_was_made_in_this_period')} icon={CpuIcon}>
          <ChartBody><canvas data-aa-chart="ai" data-section="usage" role="img" aria-label={t('admin.analytics.ai_requests_and_tokens_over_time')} /></ChartBody>
        </PanelChart>
      </div>
    </section>
  );
});

function WhatsAppStats({ stats }: { stats: Payload.ChannelsSection['whatsapp']['stats'] }) {
  return (
    <>
      <StatCard label={t('admin.analytics.success_rate')} value={stats.success_rate === null ? '—' : `${formatCount(stats.success_rate, 1)}%`} delta={`${formatCount(stats.total - stats.failed)} of ${formatCount(stats.total)}`} />
      <StatCard label={t('admin.analytics.failed')} value={formatCount(stats.failed)} tone={stats.failed > 0 ? 'danger' : 'neutral'} />
    </>
  );
}

const TherapistsSection = memo(function TherapistsSection({ top, attention, therapistFiltered, chartsReady }: { top: Payload.TopSection | undefined; attention: Payload.AttentionSection | undefined; therapistFiltered: boolean; chartsReady: boolean }) {
  const hidden = therapistFiltered || top?.hidden;
  const emptyTop = top != null && Object.values(top.metrics ?? {}).every((metric) => metric.rows.length === 0);
  return (
    <section className="flex flex-col gap-4" id="aa-therapists" data-aa-section="" aria-labelledby="aa-therapists-title">
      <SectionData name="top" data={top} chartsReady={chartsReady} />
      <SectionData name="attention" data={attention} chartsReady={chartsReady} />
      <div>
        <h2 id="aa-therapists-title">{t('admin.analytics.therapists')}</h2>
        <p>{t('admin.analytics.who_drives_usage_and_who_needs_a_follow_up')}</p>
      </div>
      {!hidden && (
        <PanelChart title={t('admin.analytics.top_therapists')} description={t('admin.analytics.the_ten_therapists_with_the_highest_value')} ready={top != null} empty={emptyTop} emptyTitle={t('admin.analytics.no_activity')} emptyText={t('admin.analytics.no_therapist_has_activity_in_this_period')} icon={TrophyIcon} actions={<Switcher name="top" label={t('admin.analytics.measure')} options={TOP_OPTIONS} />}>
          {top && Object.entries(top.metrics).map(([metricKey, metric]) => {
            const max = Math.max(1, ...metric.rows.map((row) => Number(row.value)));
            return (
              <div key={metricKey} data-aa-top-metric={metricKey} hidden={metricKey !== 'sessions'}>
                {metric.rows.length === 0 ? <p>{t('admin.analytics.no_therapist_has')}{String(metric.label).toLowerCase()}{t('admin.analytics.in_this_period')}</p> : (
                  <div className="flex flex-col gap-2">
                    {metric.rows.map((row, index) => (
                      <div key={row.therapist_id ?? index} className="flex flex-col gap-1">
                        <div className="flex items-center justify-between gap-2">
                          <span className="flex items-center gap-2">
                            <span>{index + 1}.</span>
                            {row.therapist_id ? <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${row.therapist_id}`}>{row.name}</PanelLink> : <span>{row.name}</span>}
                            <span>{row.plan}</span>
                          </span>
                          <span>{formatCount(Number(row.value), Number.isInteger(Number(row.value)) ? 0 : 1)}</span>
                        </div>
                        <div className="w-full" style={{ height: 8, background: 'var(--chart-track)', borderRadius: 999 }}>
                          <div style={{ width: `${Math.max(2, Math.round((Number(row.value) / max) * 1000) / 10)}%`, height: '100%', background: 'var(--chart-teal)', borderRadius: 999 }} />
                        </div>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            );
          })}
        </PanelChart>
      )}
      <PanelChart title={t('admin.analytics.needs_attention')} description={t('admin.analytics.therapists_who_need_a_follow_up_with_the')} ready={attention != null} empty={attention?.rows?.length === 0} emptyTitle={t('admin.analytics.nothing_needs_attention')} emptyText={t('admin.analytics.no_therapist_matches_an_attention_rule_right_now')} icon={CircleCheckIcon}>
        {attention && (
          <div className="flex flex-col gap-3">
            <div className="w-full min-w-0" data-aa-attention="">
              <TableFrame label={t('admin.analytics.therapists_needing_attention')}>
                <table>
                  <thead>
                    <tr>
                      <th scope="col">{t('admin.analytics.therapist')}</th>
                      <th scope="col">{t('admin.analytics.plan')}</th>
                      <th scope="col">{t('admin.analytics.reason')}</th>
                      <th scope="col">{t('admin.analytics.last_seen')}</th>
                      <th scope="col">{t('admin.analytics.subscription_ends')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {attention.rows.map((row, index) => (
                      <tr key={row.therapist_id ?? index} data-reasons={(row.reasons ?? []).join(',')} hidden={index >= 8}>
                        <td>{row.therapist_id ? <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${row.therapist_id}`}>{row.name}</PanelLink> : row.name}</td>
                        <td>{row.plan}</td>
                        <td>
                          <Badge tone={row.reason === 'expired' || row.reason === 'churn_risk' ? 'danger' : row.reason === 'expiring' ? 'warning' : 'neutral'}>{row.reason_label}</Badge>
                          {row.extra && row.extra.length > 0 ? <span title={row.extra.join(', ')}> +{row.extra.length}</span> : null}
                        </td>
                        <td>{row.last_seen ?? t('admin.analytics.never')}</td>
                        <td>{row.ends_at ?? '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </TableFrame>
            </div>
            <footer className="flex flex-wrap items-center gap-2">
              <span data-aa-attention-count="" data-total={attention.total}>{t('admin.analytics.showing')}{Math.min(8, attention.rows.length)}{t('admin.analytics.of')}{formatCount(attention.total)}</span>
              {attention.rows.length > 8 ? <span data-aa-attention-toggle=""><Button type="button" variant="secondary">{t('admin.analytics.view_all')}</Button></span> : null}
              <span data-aa-attention-clear="" hidden><Button type="button" variant="secondary">{t('admin.analytics.clear_filter')}</Button></span>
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
            <span style={{ width: 40 }} />
            {hours.map((hour) => <span key={hour} style={{ width: 18, fontSize: 10 }}>{String(hour).padStart(2, '0')}</span>)}
            {hasOther ? <span style={{ width: 18, fontSize: 10 }}>+</span> : null}
          </div>
          {rows.map((row) => (
            <div key={row.day} className="flex gap-1 items-center">
              <span style={{ width: 40, fontSize: 11 }}>{String(row.day).slice(0, 3)}</span>
              {row.cells.map((cell) => (
                <span
                  key={cell.hour}
                  title={`${row.day} ${String(cell.hour).padStart(2, '0')}:00, ${formatCount(cell.value)} ${cell.value === 1 ? singular : noun}`}
                  style={{ width: 18, height: 18, borderRadius: 3, background: `var(--chart-heat-${cell.level})` }}
                />
              ))}
              {hasOther ? (
                <span
                  title={t('admin.analytics.day_other_hours_value_noun', { day: row.day, value: formatCount(row.other.value), noun })}
                  style={{ width: 18, height: 18, borderRadius: 3, background: `var(--chart-heat-${row.other.level})` }}
                />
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
