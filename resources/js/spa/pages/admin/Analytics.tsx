import { memo, useEffect, useMemo, useState, type ReactNode } from 'react';
import type { Chart } from 'chart.js';
import { loadChart } from '@/components/common/canvas/charts/loadChart';
import { cssVar } from '../../lib/theme/cssVar';
import {
  ArrowsUpDownIcon,
  BanknotesIcon,
  CalendarDaysIcon,
  ChartBarIcon,
  ChartPieIcon,
  ChatBubbleLeftRightIcon,
  CheckCircleIcon,
  CheckIcon,
  ClockIcon,
  CpuChipIcon,
  FunnelIcon,
  Icon,
  RectangleStackIcon,
  TableCellsIcon,
  TrophyIcon,
  UsersIcon,
} from '@/components/common/icons';
import axios, { isAxiosError } from 'axios';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { PeriodPicker } from '@/components/common/PeriodPicker';
import { Select } from '@/components/common/Select';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { ChartCard } from '@/components/common/ChartCard';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Skeleton } from '@/components/common/Skeleton';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { formatCount, formatMoney, formatPrevious, formatRevenueCard, people } from './analyticsFormat';
import { installAdminAnalytics } from './adminAnalyticsRuntime';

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
  return typeof error.response?.data?.message === 'string' ? error.response.data.message : 'Check the analytics filters';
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
  icon: typeof ChartBarIcon;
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
  usePageMeta({ title: 'Analytics', breadcrumbs: [{ url: null, label: 'Analytics' }] });
  const [draft, setDraft] = useState<Filters>(initialFilters);
  const [applied, setApplied] = useState<Filters>(initialFilters);
  const [meta, setMeta] = useState<Meta | null>(null);
  const [sections, setSections] = useState<Record<string, any>>({});
  const [loadError, setLoadError] = useState('');
  const [chartsReady, setChartsReady] = useState(false);
  const [query, setQuery] = useState('');
  const [openSuggest, setOpenSuggest] = useState(false);
  const [suggestions, setSuggestions] = useState<Suggestion[]>([]);
  const [exporting, setExporting] = useState(false);
  const params = useMemo(() => paramsOf(applied), [applied]);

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
    setSections({});
    setMeta(null);
    setLoadError('');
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
        if (text) toast({ title: 'Check the analytics filters', body: text, status: 'warning' });
      }
    })();
    return () => controller.abort();
  }, [params]);

  useEffect(() => {
    const term = query.trim();
    if (term.length < 1) {
      setSuggestions([]);
      setOpenSuggest(false);
      return;
    }
    const timer = window.setTimeout(async () => {
      const response = await api.get<{ data: Suggestion[] }>('/admin/analytics/therapists', { params: { q: term } });
      setSuggestions(response.data.data);
      setOpenSuggest(response.data.data.length > 0);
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
    try {
      const response = await axios.post('/admin-dashboard/exports/analytics', {
        period: applied.period,
        date_from: applied.dateFrom || undefined,
        date_to: applied.dateTo || undefined,
        compare: applied.compare ? '1' : '0',
        plan_id: applied.plan || undefined,
        therapist_id: applied.therapist || undefined,
      }, {
        withCredentials: true,
        withXSRFToken: true,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      toast({ title: response.data.title ?? 'Export queued', body: response.data.body, status: response.data.status === 'queued' ? 'info' : 'warning' });
    } catch (error) {
      toast({ title: 'Export failed', body: errorText(error) || 'The export could not be queued.', status: 'danger' });
    } finally {
      setExporting(false);
    }
  };

  return (
    <Page>
      <PageHeader
        title="Analytics"
        subtitle="How therapists use TheraLink, and how the business is doing."
        actions={
          <Button type="button" variant="secondary" disabled={exporting} busy={exporting} busyLabel="Exporting…" onClick={exportCsv}>
            Export
          </Button>
        }
      />

      <div className="flex flex-col gap-6" data-spa-metrics="">
        <Card title="Filters" subtitle={meta ? `${meta.summary} · ${meta.cache.label}` : undefined}>
          <div className="flex flex-col gap-4">
            <PeriodPicker
              value={draft.period}
              onChange={choosePeriod}
              options={PRESETS.map(([value, label]) => ({ value, label }))}
              custom={(
                <div className="flex flex-wrap items-end gap-3">
                  <Field id="spa-metrics-from" label="From">
                    <Input id="spa-metrics-from" type="date" value={draft.dateFrom} onChange={(event) => setDraft({ ...draft, dateFrom: event.target.value })} />
                  </Field>
                  <Field id="spa-metrics-to" label="To">
                    <Input id="spa-metrics-to" type="date" value={draft.dateTo} onChange={(event) => setDraft({ ...draft, dateTo: event.target.value })} />
                  </Field>
                  <Button type="button" variant="secondary" onClick={() => choosePeriod('30_days')}>Clear dates</Button>
                </div>
              )}
            />
            <Toolbar
              filters={
                <>
                  <FilterSelect
                    value={draft.plan}
                    options={[{ value: '', label: 'All plans' }, ...(meta?.plans ?? []).map((plan) => ({ value: plan.id, label: plan.name }))]}
                    onChange={(value) => setDraft({ ...draft, plan: value })}
                  />
                  <div className="flex flex-col gap-1 min-w-0">
                    <Input
                      id="spa-metrics-person"
                      type="search"
                      placeholder="Search therapists…"
                      autoComplete="off"
                      value={query}
                      aria-autocomplete="list"
                      aria-controls="spa-metrics-person-suggestions"
                      onChange={(event) => setQuery(event.target.value)}
                      onFocus={() => setOpenSuggest(suggestions.length > 0)}
                    />
                    {query !== '' && (
                      <Button type="button" variant="secondary" size="sm" onClick={() => { setQuery(''); setDraft({ ...draft, therapist: '' }); setSuggestions([]); setOpenSuggest(false); }}>
                        Clear therapist
                      </Button>
                    )}
                    {openSuggest && (
                      <ul id="spa-metrics-person-suggestions" role="listbox" className="flex flex-col gap-1">
                        {suggestions.map((row) => (
                          <li key={row.id} role="option">
                            <Button type="button" variant="secondary" onClick={() => { setDraft({ ...draft, therapist: row.id }); setQuery(row.name); setOpenSuggest(false); }}>
                              {row.name}
                            </Button>
                          </li>
                        ))}
                      </ul>
                    )}
                  </div>
                  <Checkbox checked={draft.compare} label="Compare with previous" onChange={(event) => setDraft({ ...draft, compare: event.target.checked })} />
                  <Button type="button" variant="primary" icon={<Icon icon={CheckIcon} />} onClick={() => setApplied(draft)}>
                    Apply
                  </Button>
                </>
              }
            />
            {loadError ? <p>{loadError}</p> : null}
          </div>
        </Card>

        <nav className="flex flex-wrap gap-2" aria-label="Analytics sections" data-aa-nav="">
          {NAV.map(([anchor, text]) => (
            <a key={anchor} href={`#${anchor}`} data-aa-nav={anchor} data-aa-nav-link="">{text}</a>
          ))}
        </nav>

        <section className="flex flex-col gap-4" id="aa-overview" data-aa-section="" aria-labelledby="aa-overview-title">
          <div>
            <h2 id="aa-overview-title">Overview</h2>
            <p>The platform at a glance for the selected period.</p>
          </div>
          <KpiRow section="kpi_primary" label="Key metrics" data={sections.kpi_primary} chartsReady={chartsReady} />
          <KpiRow section="kpi_secondary" label="More key metrics" data={sections.kpi_secondary} chartsReady={chartsReady} compact />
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

const KpiRow = memo(function KpiRow({ section, label, data, chartsReady, compact = false }: { section: string; label: string; data: any; chartsReady: boolean; compact?: boolean }) {
  return (
    <section className="flex flex-col gap-3" aria-label={label}>
      <SectionData name={section} data={data} chartsReady={chartsReady} />
      <StatGrid>
        {data
          ? data.cards.map((card: any) => {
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
          : Array.from({ length: 6 }, (_, index) => <StatCard key={index} label="Loading" value="—" loading />)}
      </StatGrid>
    </section>
  );
});

const RevenueSection = memo(function RevenueSection({ data, chartsReady }: { data: any; chartsReady: boolean }) {
  const currency = data?.currency ?? 'USD';
  return (
    <section className="flex flex-col gap-4" id="aa-revenue" data-aa-section="" aria-labelledby="aa-revenue-title">
      <SectionData name="revenue" data={data} chartsReady={chartsReady} />
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 id="aa-revenue-title">Revenue & retention</h2>
          <p>Recurring revenue from paying therapists. Demo payments are excluded, so trials and complimentary accounts are not revenue.</p>
        </div>
        {data && data.other_currencies?.length > 0 ? <Badge tone="neutral">Shown in {currency} · also billed in {data.other_currencies.join(', ')}</Badge> : null}
      </div>
      {!data ? (
        <StatGrid>{Array.from({ length: 8 }, (_, index) => <StatCard key={index} label="Loading" value="—" loading />)}</StatGrid>
      ) : data.empty ? (
        <EmptyState title="No recurring revenue yet" description="No therapist has a real paid subscription for these filters. Demo payments do not count, so a test setup that only uses the demo provider shows nothing here." icon={BanknotesIcon} size="compact" />
      ) : (
        <>
          <StatGrid>
            {data.cards.map((card: any, index: number) => {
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
              <PanelChart title="MRR movements" description="What changed recurring revenue in each bucket. Gains above the line, losses below, MRR at the end of each bucket as the line." ready empty={data.movements.empty} emptyTitle="No MRR movement" emptyText="No paid subscription started, changed or ended in this period." icon={ArrowsUpDownIcon}>
                <ChartBody height={320}><canvas data-aa-chart="mrr" data-section="revenue" role="img" aria-label="MRR movements and MRR over time" /></ChartBody>
              </PanelChart>
            </div>
            <Card title="MRR bridge" subtitle="From MRR at the start of the period to MRR now.">
              <dl className="flex flex-col gap-2">
                <div className="flex items-center justify-between gap-2"><dt>Starting MRR</dt><dd>{formatMoney(data.retention.opening_mrr, currency)}</dd></div>
                <div className="flex items-center justify-between gap-2"><dt>New ({people(data.movements.counts.new, 'therapist', 'therapists')})</dt><dd>{formatMoney(data.movements.totals.new, currency, true)}</dd></div>
                <div className="flex items-center justify-between gap-2"><dt>Expansion</dt><dd>{formatMoney(data.movements.totals.expansion, currency, true)}</dd></div>
                <div className="flex items-center justify-between gap-2"><dt>Reactivation ({people(data.movements.counts.reactivation, 'therapist', 'therapists')})</dt><dd>{formatMoney(data.movements.totals.reactivation, currency, true)}</dd></div>
                <div className="flex items-center justify-between gap-2"><dt>Contraction</dt><dd>{formatMoney(-data.movements.totals.contraction, currency)}</dd></div>
                <div className="flex items-center justify-between gap-2"><dt>Churn ({people(data.movements.counts.churn, 'therapist', 'therapists')})</dt><dd>{formatMoney(-data.movements.totals.churn, currency)}</dd></div>
                <div className="flex items-center justify-between gap-2"><dt>MRR now</dt><dd>{formatMoney(data.cards[0].value, currency)}</dd></div>
              </dl>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <p>Cash collected</p>
                  <strong>{formatMoney(data.cash.amount, currency)}</strong>
                  {data.cash.change ? <p>{data.cash.change.label} vs {formatMoney(data.cash.previous, currency)}</p> : null}
                </div>
                <div>
                  <p>Refunded</p>
                  <strong>{formatMoney(data.cash.refunded, currency)}</strong>
                </div>
              </div>
            </Card>
          </div>
          <div className="grid gap-4 lg:grid-cols-2">
            <PanelChart title="Plan mix" description="Paying therapists and MRR by plan and billing period, as of now." ready empty={data.plan_mix.rows.length === 0} emptyTitle="No paying therapists" emptyText="Nobody is on a paid plan right now." icon={RectangleStackIcon}>
              <div className="flex flex-col gap-2">
                {data.plan_mix.rows.map((row: any) => (
                  <div key={`${row.plan}-${row.billing}`} className="flex flex-col gap-1">
                    <div className="flex items-center justify-between gap-2">
                      <span>{row.plan} · {row.billing}</span>
                      <span>{formatCount(row.therapists)} · {formatMoney(row.mrr, currency)}</span>
                    </div>
                    <div className="w-full" style={{ height: 8, background: 'var(--chart-track)', borderRadius: 999 }}>
                      <div style={{ width: `${Math.max(2, row.share)}%`, height: '100%', background: 'var(--chart-teal)', borderRadius: 999 }} />
                    </div>
                    <span>{formatCount(row.share, 1)}% of MRR</span>
                  </div>
                ))}
              </div>
            </PanelChart>
            <PanelChart title="Retention and conversion" description="How the therapists paying at the start of the period did, and how this period's trials converted." ready empty={false} emptyTitle="" emptyText="" icon={ChartBarIcon}>
              <StatGrid>
                <StatCard label="Net revenue retention" value={data.retention.nrr === null ? '—' : `${formatCount(data.retention.nrr, 1)}%`} delta="Includes upgrades and downgrades" />
                <StatCard label="Gross revenue retention" value={data.retention.grr === null ? '—' : `${formatCount(data.retention.grr, 1)}%`} delta="Upgrades left out; 100% means nothing lost" />
                <StatCard label="Therapist churn" value={data.retention.logo_churn === null ? '—' : `${formatCount(data.retention.logo_churn, 1)}%`} delta={data.retention.paying_open > 0 ? `${data.retention.churned} of ${data.retention.paying_open} who were paying at the start` : 'Nobody was paying at the start'} />
                <StatCard label="Trial to paid" value={data.trial.rate === null ? '—' : `${formatCount(data.trial.rate, 1)}%`} delta={data.trial.started > 0 ? `${data.trial.converted} of ${data.trial.started} trials started in this period${data.trial.median_days !== null ? ` · median ${people(data.trial.median_days, 'day', 'days')} to pay` : ''}` : 'No trial started in this period'} />
              </StatGrid>
            </PanelChart>
          </div>
          <PanelChart title="Paid cohorts" description="Therapists grouped by the month of their first payment, and the share still paying at the end of each later month. Last 12 months; the date range does not apply." ready empty={data.cohorts.rows.length === 0} emptyTitle="No paid cohorts" emptyText="No therapist made a first payment in the last 12 months." icon={TableCellsIcon}>
            <div className="w-full min-w-0" role="region" aria-label="Paid cohort retention" tabIndex={0}>
              <table className="w-full">
                <thead>
                  <tr>
                    <th scope="col">First paid</th>
                    <th scope="col">Therapists</th>
                    {Array.from({ length: data.cohorts.columns }, (_, index) => <th key={index} scope="col">Month {index}</th>)}
                  </tr>
                </thead>
                <tbody>
                  {data.cohorts.rows.map((row: any) => (
                    <tr key={row.label}>
                      <th scope="row">{row.label}</th>
                      <td>{formatCount(row.size)}</td>
                      {Array.from({ length: data.cohorts.columns }, (_, index) => {
                        const cell = row.cells[index] ?? null;
                        if (cell === null) return <td key={index} aria-label="Not reached yet" />;
                        const level = Math.min(5, Math.ceil(cell.percent / 20));
                        return <td key={index} title={`${cell.count} of ${row.size} still paying`} style={{ background: `var(--chart-cohort-${level})` }}>{formatCount(cell.percent, 0)}%</td>;
                      })}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </PanelChart>
        </>
      )}
    </section>
  );
});

const GrowthSection = memo(function GrowthSection({ data, chartsReady }: { data: any; chartsReady: boolean }) {
  return (
    <section className="flex flex-col gap-4" id="aa-growth" data-aa-section="" aria-labelledby="aa-growth-title">
      <SectionData name="growth" data={data} chartsReady={chartsReady} />
      <div>
        <h2 id="aa-growth-title">Growth & subscriptions</h2>
        <p>How the therapist and patient base is growing, and where every subscribed therapist stands.</p>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <div className="flex flex-col gap-4">
          <PanelChart title="Platform growth" description="Cumulative therapists and patients (lines) and new patients per bucket (bars)." ready={data != null} empty={data?.growth?.empty} emptyTitle="No growth data" emptyText="Nothing was recorded in this period." icon={ChartBarIcon}>
            <ChartBody height={320}><canvas data-aa-chart="growth" data-section="growth" role="img" aria-label="Platform growth: cumulative therapists, cumulative patients and new patients per bucket" /></ChartBody>
          </PanelChart>
        </div>
        <PanelChart title="Subscription status" description="Therapists by subscription state. Expiring takes precedence over trial, paying and complimentary." ready={data != null} empty={data?.status?.empty} emptyTitle="No subscriptions" emptyText="No therapist matches these filters." icon={ChartPieIcon}>
          {data && (
            <div className="flex flex-col gap-3">
              <ChartBody height={200}><canvas data-aa-chart="status" data-section="growth" role="img" aria-label="Subscription status donut" /></ChartBody>
              <ul className="flex flex-col gap-1" aria-label="Subscription status legend">
                {data.status.slices.map((slice: any) => (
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
              <p>{formatCount(data.status.cancelled)} cancelled in this period</p>
            </div>
          )}
        </PanelChart>
      </div>
    </section>
  );
});

const EngagementSection = memo(function EngagementSection({ data, usage, distributions, chartsReady }: { data: any; usage: any; distributions: any; chartsReady: boolean }) {
  return (
    <section className="flex flex-col gap-4" id="aa-engagement" data-aa-section="" aria-labelledby="aa-engagement-title">
      <SectionData name="engagement" data={data} chartsReady={chartsReady} />
      <SectionData name="therapist_usage" data={usage} chartsReady={chartsReady} />
      <SectionData name="distributions" data={distributions} chartsReady={chartsReady} />
      <div>
        <h2 id="aa-engagement-title">Activation & engagement</h2>
        <p>Whether new therapists get started, how often they come back, and how much they use TheraLink.</p>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <PanelChart title="Therapist funnel" description="Leads and therapists created in this period, followed to first patient plus first appointment, then to a real payment." ready={data != null} empty={data?.funnel?.empty} emptyTitle="No funnel data" emptyText="No leads or sign-ups were created in this period." icon={FunnelIcon}>
          <ChartBody><canvas data-aa-chart="funnel" data-section="engagement" role="img" aria-label="Funnel from leads to paying therapists" /></ChartBody>
          {data?.funnel?.note ? <p>{data.funnel.note}</p> : null}
        </PanelChart>
        <PanelChart title="Engagement" description="Subscribed therapists by how recently they were seen, and distinct therapists active each week." ready={data != null} empty={data != null && data.segments.empty && data.weekly.empty} emptyTitle="No engagement data" emptyText="No subscribed therapist matches these filters." icon={UsersIcon}>
          {data && (
            <div className="flex flex-col gap-3">
              <div className="grid gap-3 lg:grid-cols-2">
                <ChartBody height={200}><canvas data-aa-chart="segments" data-section="engagement" role="img" aria-label="Engagement segments donut" /></ChartBody>
                <ul className="flex flex-col gap-1" aria-label="Engagement segments legend">
                  {data.segments.slices.map((slice: any) => (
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
                <ChartBody height={150}><canvas data-aa-chart="weekly" data-section="engagement" role="img" aria-label="Weekly active therapists" /></ChartBody>
              ) : <p>Weekly activity will appear once therapists have been tracked.</p>}
              {data.weekly.tracking_started_on ? <p>Tracking started on {data.weekly.tracking_started_on}.</p> : null}
            </div>
          )}
        </PanelChart>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        {usage?.empty ? (
          <div className="flex flex-col gap-4">
            <PanelChart title={usage.title ?? 'When therapists use TheraLink'} description="Therapist activity by weekday and hour, in each therapist's practice time." ready empty emptyTitle="No activity recorded in this period" emptyText="Activity is recorded from the first visit after usage tracking was deployed." icon={ClockIcon} />
          </div>
        ) : (
          <>
            <div className="flex flex-col gap-4">
              <PanelChart title={usage?.title ?? 'When therapists use TheraLink'} description="Distinct therapists active in each weekday and hour, summed over the period's dates, in each therapist's practice time." ready={usage != null} empty={false} emptyTitle="No activity recorded yet" emptyText="Usage tracking starts when this release is deployed." icon={ClockIcon}>
                {usage && <Heatmap rows={usage.rows} hours={usage.hours} caption="Therapist activity by weekday and hour" noun={usage.single ? 'days active' : 'therapists active'} singular={usage.single ? 'day active' : 'therapist active'} />}
              </PanelChart>
            </div>
            <div className="flex flex-col gap-4">
              <PanelChart title="By hour" description="Therapist-hours per hour of the day." ready={usage != null} empty={false} emptyTitle="No activity" emptyText="Nothing recorded in this period." icon={ClockIcon}>
                <ChartBody height={150}><canvas data-aa-chart="usage-hours" data-section="therapist_usage" role="img" aria-label="Therapist activity by hour of day" /></ChartBody>
              </PanelChart>
              <PanelChart title="By weekday" description="Distinct therapists active, summed over each weekday's dates." ready={usage != null} empty={false} emptyTitle="No activity" emptyText="Nothing recorded in this period." icon={CalendarDaysIcon}>
                <ChartBody height={150}><canvas data-aa-chart="usage-days" data-section="therapist_usage" role="img" aria-label="Therapist activity by weekday" /></ChartBody>
              </PanelChart>
            </div>
          </>
        )}
      </div>
      {usage && !usage.empty ? <p>{usage.summary}{usage.tracking_started_on ? ` Tracking started on ${usage.tracking_started_on}.` : ''}</p> : null}
      <div className="grid gap-4 lg:grid-cols-2">
        <PanelChart title="Patients per therapist" description="Subscribed therapists grouped by how many patients they currently have." ready={distributions != null} empty={distributions?.patients?.total === 0} emptyTitle="No subscribed therapists" emptyText="No subscribed therapist matches these filters." icon={UsersIcon}>
          <ChartBody><canvas data-aa-chart="hist-patients" data-section="distributions" role="img" aria-label="Histogram of patients per therapist" /></ChartBody>
        </PanelChart>
        <PanelChart title="Sessions per therapist" description="Subscribed therapists grouped by completed sessions in this period." ready={distributions != null} empty={distributions?.sessions?.total === 0} emptyTitle="No subscribed therapists" emptyText="No subscribed therapist matches these filters." icon={CalendarDaysIcon}>
          <ChartBody><canvas data-aa-chart="hist-sessions" data-section="distributions" role="img" aria-label="Histogram of sessions per therapist" /></ChartBody>
        </PanelChart>
      </div>
    </section>
  );
});

const SessionsSection = memo(function SessionsSection({ sessions, heat, chartsReady }: { sessions: any; heat: any; chartsReady: boolean }) {
  return (
    <section className="flex flex-col gap-4" id="aa-sessions" data-aa-section="" aria-labelledby="aa-sessions-title">
      <SectionData name="sessions" data={sessions} chartsReady={chartsReady} />
      <SectionData name="sessions_heatmap" data={heat} chartsReady={chartsReady} />
      <div>
        <h2 id="aa-sessions-title">Sessions</h2>
        <p>Appointments run through TheraLink and when they happen.</p>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <PanelChart title="Sessions" description="Appointments by date: confirmed by the therapist, auto-completed at end time, missed and cancelled." ready={sessions != null} empty={sessions?.series?.empty} emptyTitle="No sessions" emptyText="No appointments fall in this period." icon={CalendarDaysIcon}>
          <ChartBody><canvas data-aa-chart="sessions" data-section="sessions" role="img" aria-label="Sessions per bucket, stacked by outcome" /></ChartBody>
        </PanelChart>
        <PanelChart title="When sessions happen" description="Sessions by weekday and hour in practice local time, cancelled excluded." ready={heat != null} empty={heat?.heatmap?.empty} emptyTitle="No sessions" emptyText="No appointments fall in this period." icon={ClockIcon}>
          {heat && (
            <>
              <Heatmap rows={heat.heatmap.rows} hours={heat.heatmap.hours} caption="Sessions by weekday and hour" hasOther />
              <p>{heat.heatmap.busiest}</p>
            </>
          )}
        </PanelChart>
      </div>
    </section>
  );
});

const ChannelsSection = memo(function ChannelsSection({ data, chartsReady }: { data: any; chartsReady: boolean }) {
  const stats = data?.whatsapp?.stats;
  return (
    <section className="flex flex-col gap-4" id="aa-channels" data-aa-section="" aria-labelledby="aa-channels-title">
      <SectionData name="usage" data={data} chartsReady={chartsReady} />
      <div>
        <h2 id="aa-channels-title">Messaging & AI</h2>
        <p>WhatsApp messages and AI requests, which are also the main running costs.</p>
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <PanelChart title="WhatsApp messages" description="Messages handed to WhatsApp, delivered and failed, by template." ready={data != null} empty={data?.whatsapp?.empty} emptyTitle="No messages" emptyText="No WhatsApp message was sent in this period." icon={ChatBubbleLeftRightIcon} actions={<Switcher name="whatsapp" label="Template group" options={WHATSAPP_OPTIONS} />}>
          {data && (
            <>
              <ChartBody><canvas data-aa-chart="whatsapp" data-section="usage" role="img" aria-label="WhatsApp messages sent, delivered and failed over time" /></ChartBody>
              {data.whatsapp.delivery_started_on ? <p>Delivery tracking started on {data.whatsapp.delivery_started_on}.</p> : !data.whatsapp.delivery_tracked ? <p>Delivery receipts are not tracked yet. Only sent and failed are shown.</p> : null}
              <StatGrid>
                <StatCard label="Success rate" value={stats.success_rate === null ? '—' : `${formatCount(stats.success_rate, 1)}%`} delta={`${formatCount(stats.total - stats.failed)} of ${formatCount(stats.total)}`} />
                <StatCard label="Failed" value={formatCount(stats.failed)} tone={stats.failed > 0 ? 'danger' : 'neutral'} />
              </StatGrid>
            </>
          )}
        </PanelChart>
        <PanelChart title="AI usage" description="Case-brief requests per bucket (bars, failed in red) and total tokens (line)." ready={data != null} empty={data?.ai?.empty} emptyTitle="No AI requests" emptyText="No AI request was made in this period." icon={CpuChipIcon}>
          <ChartBody><canvas data-aa-chart="ai" data-section="usage" role="img" aria-label="AI requests and tokens over time" /></ChartBody>
        </PanelChart>
      </div>
    </section>
  );
});

const TherapistsSection = memo(function TherapistsSection({ top, attention, therapistFiltered, chartsReady }: { top: any; attention: any; therapistFiltered: boolean; chartsReady: boolean }) {
  const hidden = therapistFiltered || top?.hidden;
  const emptyTop = top != null && Object.values(top.metrics ?? {}).every((metric: any) => metric.rows.length === 0);
  return (
    <section className="flex flex-col gap-4" id="aa-therapists" data-aa-section="" aria-labelledby="aa-therapists-title">
      <SectionData name="top" data={top} chartsReady={chartsReady} />
      <SectionData name="attention" data={attention} chartsReady={chartsReady} />
      <div>
        <h2 id="aa-therapists-title">Therapists</h2>
        <p>Who drives usage, and who needs a follow-up.</p>
      </div>
      {!hidden && (
        <PanelChart title="Top therapists" description="The ten therapists with the highest value for the chosen measure. Open a name to see the therapist." ready={top != null} empty={emptyTop} emptyTitle="No activity" emptyText="No therapist has activity in this period." icon={TrophyIcon} actions={<Switcher name="top" label="Measure" options={TOP_OPTIONS} />}>
          {top && Object.entries(top.metrics).map(([metricKey, metric]: [string, any]) => {
            const max = Math.max(1, ...metric.rows.map((row: any) => Number(row.value)));
            return (
              <div key={metricKey} data-aa-top-metric={metricKey} hidden={metricKey !== 'sessions'}>
                {metric.rows.length === 0 ? <p>No therapist has {String(metric.label).toLowerCase()} in this period.</p> : (
                  <div className="flex flex-col gap-2">
                    {metric.rows.map((row: any, index: number) => (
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
                          <div style={{ width: `${Math.max(2, Math.round((row.value / max) * 1000) / 10)}%`, height: '100%', background: 'var(--chart-teal)', borderRadius: 999 }} />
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
      <PanelChart title="Needs attention" description="Therapists who need a follow-up, with the highest-priority reason first." ready={attention != null} empty={attention?.rows?.length === 0} emptyTitle="Nothing needs attention" emptyText="No therapist matches an attention rule right now." icon={CheckCircleIcon}>
        {attention && (
          <div className="flex flex-col gap-3">
            <div className="w-full min-w-0" role="region" aria-label="Therapists needing attention" tabIndex={0} data-aa-attention="">
              <table className="w-full">
                <thead>
                  <tr>
                    <th scope="col">Therapist</th>
                    <th scope="col">Plan</th>
                    <th scope="col">Reason</th>
                    <th scope="col">Last seen</th>
                    <th scope="col">Subscription ends</th>
                  </tr>
                </thead>
                <tbody>
                  {attention.rows.map((row: any, index: number) => (
                    <tr key={row.therapist_id ?? index} data-reasons={(row.reasons ?? []).join(',')} hidden={index >= 8}>
                      <td>{row.therapist_id ? <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${row.therapist_id}`}>{row.name}</PanelLink> : row.name}</td>
                      <td>{row.plan}</td>
                      <td>
                        <Badge tone={row.reason === 'expired' || row.reason === 'churn_risk' ? 'danger' : row.reason === 'expiring' ? 'warning' : 'neutral'}>{row.reason_label}</Badge>
                        {row.extra?.length > 0 ? <span title={row.extra.join(', ')}> +{row.extra.length}</span> : null}
                      </td>
                      <td>{row.last_seen ?? 'Never'}</td>
                      <td>{row.ends_at ?? '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <footer className="flex flex-wrap items-center gap-2">
              <span data-aa-attention-count="" data-total={attention.total}>Showing {Math.min(8, attention.rows.length)} of {formatCount(attention.total)}</span>
              {attention.rows.length > 8 ? <span data-aa-attention-toggle=""><Button type="button" variant="secondary">View all</Button></span> : null}
              <span data-aa-attention-clear="" hidden><Button type="button" variant="secondary">Clear filter</Button></span>
            </footer>
          </div>
        )}
      </PanelChart>
    </section>
  );
});

function Heatmap({ rows, hours, caption, noun = 'sessions', singular = 'session', hasOther = false }: { rows: any[]; hours: number[]; caption: string; noun?: string; singular?: string; hasOther?: boolean }) {
  return (
    <>
      <div className="w-full min-w-0" tabIndex={0} role="region" aria-label={`${caption}, scrolls sideways on small screens`}>
        <div className="flex flex-col gap-1" aria-hidden="true">
          <div className="flex gap-1">
            <span className="sr-only">Day</span>
            <span style={{ width: 40 }} />
            {hours.map((hour) => <span key={hour} style={{ width: 18, fontSize: 10 }}>{String(hour).padStart(2, '0')}</span>)}
            {hasOther ? <span style={{ width: 18, fontSize: 10 }}>+</span> : null}
          </div>
          {rows.map((row) => (
            <div key={row.day} className="flex gap-1 items-center">
              <span style={{ width: 40, fontSize: 11 }}>{String(row.day).slice(0, 3)}</span>
              {row.cells.map((cell: any) => (
                <span
                  key={cell.hour}
                  title={`${row.day} ${String(cell.hour).padStart(2, '0')}:00, ${formatCount(cell.value)} ${cell.value === 1 ? singular : noun}`}
                  style={{ width: 18, height: 18, borderRadius: 3, background: `var(--chart-heat-${cell.level})` }}
                />
              ))}
              {hasOther ? (
                <span
                  title={`${row.day} other hours, ${formatCount(row.other.value)} ${noun}`}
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
            <th scope="col">Day</th>
            {hours.map((hour) => <th key={hour} scope="col">{String(hour).padStart(2, '0')}:00</th>)}
            {hasOther ? <th scope="col">Other hours</th> : null}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.day}>
              <th scope="row">{row.day}</th>
              {row.cells.map((cell: any) => <td key={cell.hour}>{cell.value}</td>)}
              {hasOther ? <td>{row.other.value}</td> : null}
            </tr>
          ))}
        </tbody>
      </table>
    </>
  );
}
