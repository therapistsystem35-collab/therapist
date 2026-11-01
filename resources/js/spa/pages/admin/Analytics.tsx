import { memo, useEffect, useMemo, useState, type ReactNode } from 'react';
import { Chart, registerables } from 'chart.js';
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
  RectangleStackIcon,
  TableCellsIcon,
  TrophyIcon,
  UsersIcon,
} from '@heroicons/react/24/outline';
import axios, { isAxiosError } from 'axios';
import { EmptyState } from '../../components/ui/EmptyState';
import { PageFrame } from '../../components/ui/PageFrame';
import { api } from '../../lib/api/client';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import { formatCount, formatMoney, formatPrevious, formatRevenueCard, people } from './analyticsFormat';
import { installAdminAnalytics } from './adminAnalyticsRuntime';

Chart.register(...registerables);

declare global {
  interface Window {
    Chart: typeof Chart;
    __adminAnalytics?: {
      destroy: () => void;
      renderSection: (section: string) => void;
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

export function AnalyticsPage() {
  usePageMeta({ title: 'Analytics', breadcrumbs: [{ url: null, label: 'Analytics' }] });
  usePageStyles({ page: ['css/filament/Admin/Pages/admin-analytics.css'], bundles: adminBundleStyles('Analytics') });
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
    window.Chart = Chart;
    installAdminAnalytics();
    setChartsReady(true);
    return () => window.__adminAnalytics?.destroy();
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
    <PageFrame>
      <div className="admin-analytics">
        <header className="admin-analytics__header">
          <h1>Analytics - react</h1>
          <p>How therapists use TheraLink, and how the business is doing.</p>
        </header>

        <section className="admin-analytics__panel admin-analytics__filters" aria-label="Analytics filters">
          <div className="admin-analytics__bar">
            <div className="admin-analytics__presets" role="group" aria-label="Date range presets">
              {PRESETS.map(([key, label]) => (
                <button key={key} type="button" className={`admin-analytics__preset${draft.period === key ? ' is-active' : ''}`} onClick={() => choosePeriod(key)}>{label}</button>
              ))}
            </div>
            <div className="admin-analytics__field admin-analytics__preset-select">
              <label htmlFor="admin-analytics-preset">Date range</label>
              <select id="admin-analytics-preset" value={draft.period} onChange={(event) => choosePeriod(event.target.value)}>
                {PRESETS.map(([key, label]) => <option key={key} value={key}>{label}</option>)}
              </select>
            </div>
            {draft.period === 'custom' && (
              <>
                <div className="admin-analytics__field">
                  <label htmlFor="admin-analytics-from">From</label>
                  <input id="admin-analytics-from" type="date" value={draft.dateFrom} onChange={(event) => setDraft({ ...draft, dateFrom: event.target.value })} />
                </div>
                <div className="admin-analytics__field">
                  <label htmlFor="admin-analytics-to">To</label>
                  <input id="admin-analytics-to" type="date" value={draft.dateTo} onChange={(event) => setDraft({ ...draft, dateTo: event.target.value })} />
                </div>
              </>
            )}
            <div className="admin-analytics__field">
              <label htmlFor="admin-analytics-plan">Current plan</label>
              <select id="admin-analytics-plan" value={draft.plan} onChange={(event) => setDraft({ ...draft, plan: event.target.value })}>
                <option value="">All plans</option>
                {(meta?.plans ?? []).map((plan) => <option key={plan.id} value={plan.id}>{plan.name}</option>)}
              </select>
            </div>
            <div className="admin-analytics__field admin-analytics__field--typeahead">
              <label htmlFor="admin-analytics-therapist">Therapist</label>
              <div className="admin-analytics__typeahead">
                <input
                  id="admin-analytics-therapist"
                  type="search"
                  className="admin-analytics__input"
                  placeholder="Search therapists…"
                  autoComplete="off"
                  value={query}
                  aria-autocomplete="list"
                  aria-controls="admin-analytics-therapist-suggestions"
                  onChange={(event) => setQuery(event.target.value)}
                  onFocus={() => setOpenSuggest(suggestions.length > 0)}
                />
                {query !== '' && (
                  <button type="button" className="admin-analytics__typeahead-clear" onClick={() => { setQuery(''); setDraft({ ...draft, therapist: '' }); setSuggestions([]); setOpenSuggest(false); }}>Clear</button>
                )}
                {openSuggest && (
                  <ul id="admin-analytics-therapist-suggestions" className="admin-analytics__typeahead-list" role="listbox">
                    {suggestions.map((row) => (
                      <li key={row.id} role="option">
                        <button type="button" onClick={() => { setDraft({ ...draft, therapist: row.id }); setQuery(row.name); setOpenSuggest(false); }}>{row.name}</button>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            </div>
            <label className="admin-analytics__compare">
              <input type="checkbox" checked={draft.compare} onChange={(event) => setDraft({ ...draft, compare: event.target.checked })} />
              Compare with previous
            </label>
            <div className="admin-analytics__actions">
              <button type="button" className="admin-analytics__button" onClick={() => setApplied(draft)}>
                <CheckIcon aria-hidden="true" />
                <span>Apply</span>
              </button>
              {draft.period === 'custom' && (
                <button type="button" className="admin-analytics__button admin-analytics__button--secondary" onClick={() => choosePeriod('30_days')}>Clear dates</button>
              )}
              <button type="button" className="admin-analytics__button admin-analytics__button--secondary" disabled={exporting} onClick={exportCsv}>{exporting ? 'Exporting…' : 'Export'}</button>
            </div>
          </div>
          {loadError && <p className="admin-analytics__error">{loadError}</p>}
          <p className="admin-analytics__summary">
            <span>{meta?.summary ?? ''}</span>
            <span>{meta?.cache.label ?? ''}</span>
          </p>
        </section>

        <nav className="admin-analytics__nav" aria-label="Analytics sections">
          {NAV.map(([anchor, text]) => <a key={anchor} href={`#${anchor}`} data-aa-nav={anchor}>{text}</a>)}
        </nav>

        <section className="admin-analytics__section" id="aa-overview" aria-labelledby="aa-overview-title">
          <header className="admin-analytics__section-head">
            <div>
              <h2 id="aa-overview-title">Overview</h2>
              <p>The platform at a glance for the selected period.</p>
            </div>
          </header>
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
    </PageFrame>
  );
}

function SectionData({ name, data, chartsReady }: { name: string; data: unknown; chartsReady: boolean }) {
  useEffect(() => {
    const node = document.getElementById(`admin-analytics-data-${name}`);
    if (node) node.textContent = JSON.stringify(data ?? null);
    if (chartsReady && data) window.__adminAnalytics?.renderSection(name);
  }, [name, data, chartsReady]);
  return <script id={`admin-analytics-data-${name}`} type="application/json" />;
}

function ChartCard({ className, title, description, ready, empty, emptyTitle, emptyText, icon, controls, children }: {
  className?: string;
  title: string;
  description: string;
  ready: boolean;
  empty?: boolean;
  emptyTitle: string;
  emptyText: string;
  icon: typeof ChartBarIcon;
  controls?: ReactNode;
  children?: ReactNode;
}) {
  return (
    <article className={`admin-analytics__panel admin-analytics__chart-card${className ? ` ${className}` : ''}`}>
      <header className="admin-analytics__chart-head">
        <div>
          <h3 className="admin-analytics__chart-title">{title}</h3>
          <p className="admin-analytics__chart-desc">{description}</p>
        </div>
        {controls && <div className="admin-analytics__controls-slot">{controls}</div>}
      </header>
      {!ready ? <div className="admin-analytics__skeleton admin-analytics__chart-body" aria-busy="true" aria-label={`Loading ${title}`} /> : empty ? (
        <div className="admin-analytics__blank-body"><EmptyState title={emptyTitle} description={emptyText} icon={icon} size="compact" /></div>
      ) : children}
    </article>
  );
}

function Switcher({ name, label, options }: { name: string; label: string; options: Array<[string, string]> }) {
  return (
    <div className="admin-analytics__switch" data-aa-switch={name}>
      <div className="admin-analytics__switch-buttons" role="group" aria-label={label}>
        {options.map(([key, text], index) => (
          <button key={key} type="button" className={`admin-analytics__switch-button${index === 0 ? ' is-active' : ''}`} data-key={key} aria-pressed={index === 0 ? 'true' : 'false'}>{text}</button>
        ))}
      </div>
      <select className="admin-analytics__switch-select" aria-label={label} defaultValue={options[0]?.[0]}>
        {options.map(([key, text]) => <option key={key} value={key}>{text}</option>)}
      </select>
    </div>
  );
}

const KpiRow = memo(function KpiRow({ section, label, data, chartsReady, compact = false }: { section: string; label: string; data: any; chartsReady: boolean; compact?: boolean }) {
  return (
    <section className={`admin-analytics__kpis${compact ? ' is-compact' : ''}`} aria-label={label}>
      <SectionData name={section} data={data} chartsReady={chartsReady} />
      {data ? data.cards.map((card: any) => (
        <article key={card.key} className="admin-analytics__panel admin-analytics__kpi" data-card={card.key}>
          <span className="admin-analytics__label">{card.label}</span>
          <strong className="admin-analytics__value">{formatCount(Number(card.value), Number.isInteger(Number(card.value)) ? 0 : 1)}{card.suffix ?? ''}</strong>
          <div className="admin-analytics__kpi-meta">
            {card.change ? (
              <>
                <span className={`admin-analytics__change is-${card.change.direction}`}>{card.change.direction === 'up' ? '↑ ' : card.change.direction === 'down' ? '↓ ' : ''}{card.change.label}</span>
                <span className="admin-analytics__vs">vs {formatCount(Number(card.previous))}</span>
              </>
            ) : card.trend_from ? <span className="admin-analytics__vs" title={`Daily history is recorded each night; comparisons start ${card.trend_from}.`}>No history yet</span> : null}
            {card.note && <span className="admin-analytics__vs">{card.note}</span>}
            {card.secondary && <span className={`admin-analytics__secondary is-${card.secondary.tone}`}>{card.secondary.text}</span>}
          </div>
          {!compact && (card.spark ? (
            <div className="admin-analytics__spark"><canvas data-aa-spark="" data-section={section} data-card={card.key} role="img" aria-label={`${card.label} trend`} /></div>
          ) : <div className="admin-analytics__spark" aria-hidden="true" />)}
        </article>
      )) : Array.from({ length: 6 }, (_, index) => <div key={index} className="admin-analytics__panel admin-analytics__skeleton admin-analytics__kpi-skeleton" aria-busy="true" />)}
    </section>
  );
});

const RevenueSection = memo(function RevenueSection({ data, chartsReady }: { data: any; chartsReady: boolean }) {
  const currency = data?.currency ?? 'USD';
  return (
    <section className="admin-analytics__section" id="aa-revenue" aria-labelledby="aa-revenue-title">
      <SectionData name="revenue" data={data} chartsReady={chartsReady} />
      <header className="admin-analytics__section-head">
        <div>
          <h2 id="aa-revenue-title">Revenue & retention</h2>
          <p>Recurring revenue from paying therapists. Demo payments are excluded, so trials and complimentary accounts are not revenue.</p>
        </div>
        {data && data.other_currencies?.length > 0 && <span className="admin-analytics__pill">Shown in {currency} · also billed in {data.other_currencies.join(', ')}</span>}
      </header>
      {!data ? (
        <div className="admin-analytics__revenue-grid">{Array.from({ length: 8 }, (_, index) => <div key={index} className="admin-analytics__panel admin-analytics__skeleton admin-analytics__kpi-skeleton" aria-busy="true" />)}</div>
      ) : data.empty ? (
        <div className="admin-analytics__panel admin-analytics__revenue-empty"><EmptyState title="No recurring revenue yet" description="No therapist has a real paid subscription for these filters. Demo payments do not count, so a test setup that only uses the demo provider shows nothing here." icon={BanknotesIcon} size="compact" /></div>
      ) : (
        <>
          <div className="admin-analytics__revenue-grid">
            {data.cards.map((card: any, index: number) => (
              <article key={card.key} className={`admin-analytics__panel admin-analytics__kpi${index < 4 ? ' is-hero' : ''}`} data-card={card.key}>
                <span className="admin-analytics__label">
                  {card.label}
                  {card.hint && <span className="admin-analytics__hint" tabIndex={0} role="note" aria-label={card.hint} data-tip={card.hint}>i</span>}
                </span>
                <strong className="admin-analytics__value">{formatRevenueCard(card, currency)}</strong>
                <div className="admin-analytics__kpi-meta">
                  {card.change && <span className={`admin-analytics__change is-${card.change.direction} is-${card.change.tone ?? (card.change.direction === 'up' ? 'good' : card.change.direction === 'down' ? 'bad' : card.change.direction)}`}>{card.change.direction === 'up' ? '↑ ' : card.change.direction === 'down' ? '↓ ' : ''}{card.format === 'money' && card.signed ? formatMoney(card.change.absolute, currency, true) : card.change.label}</span>}
                  {formatPrevious(card, currency) ? <span className="admin-analytics__vs">{formatPrevious(card, currency)}</span> : card.value === null ? <span className="admin-analytics__vs">Not enough data</span> : null}
                </div>
                {index < 4 && (card.spark ? <div className="admin-analytics__spark"><canvas data-aa-spark="" data-section="revenue" data-card={card.key} role="img" aria-label={`${card.label} trend`} /></div> : <div className="admin-analytics__spark" aria-hidden="true" />)}
              </article>
            ))}
          </div>
          <div className="admin-analytics__row">
            <ChartCard className="admin-analytics__span-8" title="MRR movements" description="What changed recurring revenue in each bucket. Gains above the line, losses below, MRR at the end of each bucket as the line." ready empty={data.movements.empty} emptyTitle="No MRR movement" emptyText="No paid subscription started, changed or ended in this period." icon={ArrowsUpDownIcon}>
              <div className="admin-analytics__chart-body is-tall"><canvas data-aa-chart="mrr" data-section="revenue" role="img" aria-label="MRR movements and MRR over time" /></div>
            </ChartCard>
            <ChartCard className="admin-analytics__span-4" title="MRR bridge" description="From MRR at the start of the period to MRR now." ready empty={false} emptyTitle="" emptyText="" icon={BanknotesIcon}>
              <dl className="admin-analytics__bridge">
                <div className="is-total"><dt>Starting MRR</dt><dd>{formatMoney(data.retention.opening_mrr, currency)}</dd></div>
                <div className={data.movements.totals.new === 0 ? 'is-gain is-zero' : 'is-gain'}><dt>New <small>{people(data.movements.counts.new, 'therapist', 'therapists')}</small></dt><dd>{formatMoney(data.movements.totals.new, currency, true)}</dd></div>
                <div className={data.movements.totals.expansion === 0 ? 'is-gain is-zero' : 'is-gain'}><dt>Expansion <small>upgrades</small></dt><dd>{formatMoney(data.movements.totals.expansion, currency, true)}</dd></div>
                <div className={data.movements.totals.reactivation === 0 ? 'is-gain is-zero' : 'is-gain'}><dt>Reactivation <small>{people(data.movements.counts.reactivation, 'therapist', 'therapists')}</small></dt><dd>{formatMoney(data.movements.totals.reactivation, currency, true)}</dd></div>
                <div className={data.movements.totals.contraction === 0 ? 'is-loss is-zero' : 'is-loss'}><dt>Contraction <small>downgrades</small></dt><dd>{formatMoney(-data.movements.totals.contraction, currency)}</dd></div>
                <div className={data.movements.totals.churn === 0 ? 'is-loss is-zero' : 'is-loss'}><dt>Churn <small>{people(data.movements.counts.churn, 'therapist', 'therapists')}</small></dt><dd>{formatMoney(-data.movements.totals.churn, currency)}</dd></div>
                <div className="is-total is-closing"><dt>MRR now</dt><dd>{formatMoney(data.cards[0].value, currency)}</dd></div>
              </dl>
              <dl className="admin-analytics__mini-stats">
                <div>
                  <dt>Cash collected</dt>
                  <dd>{formatMoney(data.cash.amount, currency)}</dd>
                  {data.cash.change && <span className="admin-analytics__vs">{data.cash.change.label} vs {formatMoney(data.cash.previous, currency)}</span>}
                </div>
                <div>
                  <dt>Refunded</dt>
                  <dd className={data.cash.refunded > 0 ? 'is-negative' : undefined}>{formatMoney(data.cash.refunded, currency)}</dd>
                </div>
              </dl>
            </ChartCard>
          </div>
          <div className="admin-analytics__row">
            <ChartCard className="admin-analytics__span-6" title="Plan mix" description="Paying therapists and MRR by plan and billing period, as of now." ready empty={data.plan_mix.rows.length === 0} emptyTitle="No paying therapists" emptyText="Nobody is on a paid plan right now." icon={RectangleStackIcon}>
              <div className="admin-analytics__table-wrap">
                <table className="admin-analytics__table admin-analytics__table--bars">
                  <thead><tr><th scope="col">Plan</th><th scope="col">Billing</th><th scope="col" className="is-num">Therapists</th><th scope="col" className="is-num">MRR</th><th scope="col" className="is-share">Share of MRR</th></tr></thead>
                  <tbody>
                    {data.plan_mix.rows.map((row: any) => (
                      <tr key={`${row.plan}-${row.billing}`}>
                        <td>{row.plan}</td>
                        <td>{row.billing}</td>
                        <td className="is-num">{formatCount(row.therapists)}</td>
                        <td className="is-num">{formatMoney(row.mrr, currency)}</td>
                        <td className="is-share"><div className="admin-analytics__share-cell"><span className="admin-analytics__share"><span style={{ width: `${Math.max(2, row.share)}%` }} /></span><span className="admin-analytics__share-label">{formatCount(row.share, 1)}%</span></div></td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </ChartCard>
            <ChartCard className="admin-analytics__span-6" title="Retention and conversion" description="How the therapists paying at the start of the period did, and how this period's trials converted." ready empty={false} emptyTitle="" emptyText="" icon={ChartBarIcon}>
              <div className="admin-analytics__stat-grid">
                <div><span className="admin-analytics__label">Net revenue retention</span><strong>{data.retention.nrr === null ? '—' : `${formatCount(data.retention.nrr, 1)}%`}</strong><small>Includes upgrades and downgrades</small></div>
                <div><span className="admin-analytics__label">Gross revenue retention</span><strong>{data.retention.grr === null ? '—' : `${formatCount(data.retention.grr, 1)}%`}</strong><small>Upgrades left out; 100% means nothing lost</small></div>
                <div><span className="admin-analytics__label">Therapist churn</span><strong>{data.retention.logo_churn === null ? '—' : `${formatCount(data.retention.logo_churn, 1)}%`}</strong><small>{data.retention.paying_open > 0 ? `${data.retention.churned} of ${data.retention.paying_open} who were paying at the start` : 'Nobody was paying at the start'}</small></div>
                <div><span className="admin-analytics__label">Trial to paid</span><strong>{data.trial.rate === null ? '—' : `${formatCount(data.trial.rate, 1)}%`}</strong><small>{data.trial.started > 0 ? `${data.trial.converted} of ${data.trial.started} trials started in this period${data.trial.median_days !== null ? ` · median ${people(data.trial.median_days, 'day', 'days')} to pay` : ''}` : 'No trial started in this period'}</small></div>
              </div>
            </ChartCard>
          </div>
          <div className="admin-analytics__row">
            <ChartCard className="admin-analytics__span-12" title="Paid cohorts" description="Therapists grouped by the month of their first payment, and the share still paying at the end of each later month. Last 12 months; the date range does not apply." ready empty={data.cohorts.rows.length === 0} emptyTitle="No paid cohorts" emptyText="No therapist made a first payment in the last 12 months." icon={TableCellsIcon}>
              <div className="admin-analytics__table-wrap" role="region" aria-label="Paid cohort retention" tabIndex={0}>
                <table className="admin-analytics__table admin-analytics__cohort">
                  <thead>
                    <tr>
                      <th scope="col">First paid</th>
                      <th scope="col" className="is-num">Therapists</th>
                      {Array.from({ length: data.cohorts.columns }, (_, index) => <th key={index} scope="col" className="is-num">Month {index}</th>)}
                    </tr>
                  </thead>
                  <tbody>
                    {data.cohorts.rows.map((row: any) => (
                      <tr key={row.label}>
                        <th scope="row">{row.label}</th>
                        <td className="is-num">{formatCount(row.size)}</td>
                        {Array.from({ length: data.cohorts.columns }, (_, index) => {
                          const cell = row.cells[index] ?? null;
                          if (cell === null) return <td key={index} className="is-blank" aria-label="Not reached yet" />;
                          const level = Math.min(5, Math.ceil(cell.percent / 20));
                          return <td key={index} className={`admin-analytics__cohort-cell is-l${level}`} title={`${cell.count} of ${row.size} still paying`}>{formatCount(cell.percent, 0)}%</td>;
                        })}
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </ChartCard>
          </div>
        </>
      )}
    </section>
  );
});

const GrowthSection = memo(function GrowthSection({ data, chartsReady }: { data: any; chartsReady: boolean }) {
  return (
    <section className="admin-analytics__section" id="aa-growth" aria-labelledby="aa-growth-title">
      <SectionData name="growth" data={data} chartsReady={chartsReady} />
      <header className="admin-analytics__section-head">
        <div>
          <h2 id="aa-growth-title">Growth & subscriptions</h2>
          <p>How the therapist and patient base is growing, and where every subscribed therapist stands.</p>
        </div>
      </header>
      <div className="admin-analytics__row">
        <ChartCard className="admin-analytics__span-8" title="Platform growth" description="Cumulative therapists and patients (lines) and new patients per bucket (bars)." ready={data != null} empty={data?.growth?.empty} emptyTitle="No growth data" emptyText="Nothing was recorded in this period." icon={ChartBarIcon}>
          <div className="admin-analytics__chart-body is-tall"><canvas data-aa-chart="growth" data-section="growth" role="img" aria-label="Platform growth: cumulative therapists, cumulative patients and new patients per bucket" /></div>
        </ChartCard>
        <ChartCard className="admin-analytics__span-4" title="Subscription status" description="Therapists by subscription state. Expiring takes precedence over trial, paying and complimentary." ready={data != null} empty={data?.status?.empty} emptyTitle="No subscriptions" emptyText="No therapist matches these filters." icon={ChartPieIcon}>
          {data && (
            <>
              <div className="admin-analytics__donut-wrap">
                <div className="admin-analytics__chart-body is-donut"><canvas data-aa-chart="status" data-section="growth" role="img" aria-label="Subscription status donut" /></div>
                <ul className="admin-analytics__legend" aria-label="Subscription status legend">
                  {data.status.slices.map((slice: any) => (
                    <li key={slice.key}>
                      <button type="button" className="admin-analytics__legend-item" data-aa-slice={slice.key} data-filters={(slice.filters ?? []).join(',')}>
                        <span className="admin-analytics__legend-label"><span className={`admin-analytics__swatch is-${slice.color}`} aria-hidden="true" /><span>{slice.label}</span></span>
                        <span className="admin-analytics__legend-value">{formatCount(slice.value)} · {formatCount(slice.percent, 1)}%</span>
                      </button>
                    </li>
                  ))}
                </ul>
              </div>
              <p className="admin-analytics__note">{formatCount(data.status.cancelled)} cancelled in this period</p>
            </>
          )}
        </ChartCard>
      </div>
    </section>
  );
});

const EngagementSection = memo(function EngagementSection({ data, usage, distributions, chartsReady }: { data: any; usage: any; distributions: any; chartsReady: boolean }) {
  return (
    <section className="admin-analytics__section" id="aa-engagement" aria-labelledby="aa-engagement-title">
      <SectionData name="engagement" data={data} chartsReady={chartsReady} />
      <SectionData name="therapist_usage" data={usage} chartsReady={chartsReady} />
      <SectionData name="distributions" data={distributions} chartsReady={chartsReady} />
      <header className="admin-analytics__section-head">
        <div>
          <h2 id="aa-engagement-title">Activation & engagement</h2>
          <p>Whether new therapists get started, how often they come back, and how much they use TheraLink.</p>
        </div>
      </header>
      <div className="admin-analytics__row">
        <ChartCard className="admin-analytics__span-6" title="Therapist funnel" description="Leads and therapists created in this period, followed to first patient plus first appointment, then to a real payment." ready={data != null} empty={data?.funnel?.empty} emptyTitle="No funnel data" emptyText="No leads or sign-ups were created in this period." icon={FunnelIcon}>
          <div className="admin-analytics__chart-body"><canvas data-aa-chart="funnel" data-section="engagement" role="img" aria-label="Funnel from leads to paying therapists" /></div>
          {data?.funnel?.note && <p className="admin-analytics__note">{data.funnel.note}</p>}
        </ChartCard>
        <ChartCard className="admin-analytics__span-6" title="Engagement" description="Subscribed therapists by how recently they were seen, and distinct therapists active each week." ready={data != null} empty={data != null && data.segments.empty && data.weekly.empty} emptyTitle="No engagement data" emptyText="No subscribed therapist matches these filters." icon={UsersIcon}>
          {data && (
            <div className="admin-analytics__stack">
              <div className="admin-analytics__donut-wrap">
                <div className="admin-analytics__chart-body is-donut"><canvas data-aa-chart="segments" data-section="engagement" role="img" aria-label="Engagement segments donut" /></div>
                <ul className="admin-analytics__legend" aria-label="Engagement segments legend">
                  {data.segments.slices.map((slice: any) => (
                    <li key={slice.key} className="admin-analytics__legend-item is-static">
                      <span className="admin-analytics__legend-label"><span className={`admin-analytics__swatch is-${slice.color}`} aria-hidden="true" /><span>{slice.label}</span></span>
                      <span className="admin-analytics__legend-value">{formatCount(slice.value)} · {formatCount(slice.percent, 1)}%</span>
                    </li>
                  ))}
                </ul>
              </div>
              {!data.weekly.empty ? (
                <div className="admin-analytics__chart-body is-short"><canvas data-aa-chart="weekly" data-section="engagement" role="img" aria-label="Weekly active therapists" /></div>
              ) : <p className="admin-analytics__note">Weekly activity will appear once therapists have been tracked.</p>}
              {data.weekly.tracking_started_on && <p className="admin-analytics__note">Tracking started on {data.weekly.tracking_started_on}.</p>}
            </div>
          )}
        </ChartCard>
      </div>
      <div className="admin-analytics__row">
        {usage?.empty ? (
          <ChartCard className="admin-analytics__span-12" title={usage.title ?? 'When therapists use TheraLink'} description="Therapist activity by weekday and hour, in each therapist's practice time." ready empty emptyTitle="No activity recorded in this period" emptyText="Activity is recorded from the first visit after usage tracking was deployed." icon={ClockIcon} />
        ) : (
          <>
            <ChartCard className="admin-analytics__span-8" title={usage?.title ?? 'When therapists use TheraLink'} description="Distinct therapists active in each weekday and hour, summed over the period's dates, in each therapist's practice time." ready={usage != null} empty={false} emptyTitle="No activity recorded yet" emptyText="Usage tracking starts when this release is deployed." icon={ClockIcon}>
              {usage && <Heatmap rows={usage.rows} hours={usage.hours} caption="Therapist activity by weekday and hour" noun={usage.single ? 'days active' : 'therapists active'} singular={usage.single ? 'day active' : 'therapist active'} />}
            </ChartCard>
            <div className="admin-analytics__span-4 admin-analytics__stack-cards">
              <ChartCard title="By hour" description="Therapist-hours per hour of the day." ready={usage != null} empty={false} emptyTitle="No activity" emptyText="Nothing recorded in this period." icon={ClockIcon}>
                <div className="admin-analytics__chart-body is-short"><canvas data-aa-chart="usage-hours" data-section="therapist_usage" role="img" aria-label="Therapist activity by hour of day" /></div>
              </ChartCard>
              <ChartCard title="By weekday" description="Distinct therapists active, summed over each weekday's dates." ready={usage != null} empty={false} emptyTitle="No activity" emptyText="Nothing recorded in this period." icon={CalendarDaysIcon}>
                <div className="admin-analytics__chart-body is-short"><canvas data-aa-chart="usage-days" data-section="therapist_usage" role="img" aria-label="Therapist activity by weekday" /></div>
              </ChartCard>
            </div>
          </>
        )}
      </div>
      {usage && !usage.empty && <p className="admin-analytics__note admin-analytics__usage-summary">{usage.summary}{usage.tracking_started_on ? ` Tracking started on ${usage.tracking_started_on}.` : ''}</p>}
      <div className="admin-analytics__row">
        <ChartCard className="admin-analytics__span-6" title="Patients per therapist" description="Subscribed therapists grouped by how many patients they currently have." ready={distributions != null} empty={distributions?.patients?.total === 0} emptyTitle="No subscribed therapists" emptyText="No subscribed therapist matches these filters." icon={UsersIcon}>
          <div className="admin-analytics__chart-body"><canvas data-aa-chart="hist-patients" data-section="distributions" role="img" aria-label="Histogram of patients per therapist" /></div>
        </ChartCard>
        <ChartCard className="admin-analytics__span-6" title="Sessions per therapist" description="Subscribed therapists grouped by completed sessions in this period." ready={distributions != null} empty={distributions?.sessions?.total === 0} emptyTitle="No subscribed therapists" emptyText="No subscribed therapist matches these filters." icon={CalendarDaysIcon}>
          <div className="admin-analytics__chart-body"><canvas data-aa-chart="hist-sessions" data-section="distributions" role="img" aria-label="Histogram of sessions per therapist" /></div>
        </ChartCard>
      </div>
    </section>
  );
});

const SessionsSection = memo(function SessionsSection({ sessions, heat, chartsReady }: { sessions: any; heat: any; chartsReady: boolean }) {
  return (
    <section className="admin-analytics__section" id="aa-sessions" aria-labelledby="aa-sessions-title">
      <SectionData name="sessions" data={sessions} chartsReady={chartsReady} />
      <SectionData name="sessions_heatmap" data={heat} chartsReady={chartsReady} />
      <header className="admin-analytics__section-head">
        <div>
          <h2 id="aa-sessions-title">Sessions</h2>
          <p>Appointments run through TheraLink and when they happen.</p>
        </div>
      </header>
      <div className="admin-analytics__row">
        <ChartCard className="admin-analytics__span-6" title="Sessions" description="Appointments by date: therapist-confirmed, auto-completed at end time, missed and cancelled." ready={sessions != null} empty={sessions?.series?.empty} emptyTitle="No sessions" emptyText="No appointments fall in this period." icon={CalendarDaysIcon}>
          <div className="admin-analytics__chart-body"><canvas data-aa-chart="sessions" data-section="sessions" role="img" aria-label="Sessions per bucket, stacked by outcome" /></div>
        </ChartCard>
        <ChartCard className="admin-analytics__span-6" title="When sessions happen" description="Sessions by weekday and hour in practice local time, cancelled excluded." ready={heat != null} empty={heat?.heatmap?.empty} emptyTitle="No sessions" emptyText="No appointments fall in this period." icon={ClockIcon}>
          {heat && (
            <>
              <Heatmap rows={heat.heatmap.rows} hours={heat.heatmap.hours} caption="Sessions by weekday and hour" hasOther />
              <p className="admin-analytics__note">{heat.heatmap.busiest}</p>
            </>
          )}
        </ChartCard>
      </div>
    </section>
  );
});

const WhatsappSwitch = memo(function WhatsappSwitch() {
  return <Switcher name="whatsapp" label="Template group" options={WHATSAPP_OPTIONS} />;
});

const ChannelsSection = memo(function ChannelsSection({ data, chartsReady }: { data: any; chartsReady: boolean }) {
  const stats = data?.whatsapp?.stats;
  return (
    <section className="admin-analytics__section" id="aa-channels" aria-labelledby="aa-channels-title">
      <SectionData name="usage" data={data} chartsReady={chartsReady} />
      <header className="admin-analytics__section-head">
        <div>
          <h2 id="aa-channels-title">Messaging & AI</h2>
          <p>WhatsApp messages and AI requests, which are also the main running costs.</p>
        </div>
      </header>
      <div className="admin-analytics__row">
        <ChartCard className="admin-analytics__span-6" title="WhatsApp messages" description="Messages handed to WhatsApp, delivered and failed, by template." ready={data != null} empty={data?.whatsapp?.empty} emptyTitle="No messages" emptyText="No WhatsApp message was sent in this period." icon={ChatBubbleLeftRightIcon} controls={<WhatsappSwitch />}>
          {data && (
            <>
              <div className="admin-analytics__chart-body"><canvas data-aa-chart="whatsapp" data-section="usage" role="img" aria-label="WhatsApp messages sent, delivered and failed over time" /></div>
              {data.whatsapp.delivery_started_on ? <p className="admin-analytics__note">Delivery tracking started on {data.whatsapp.delivery_started_on}.</p> : !data.whatsapp.delivery_tracked ? <p className="admin-analytics__note">Delivery receipts are not tracked yet. Only sent and failed are shown.</p> : null}
              <dl className="admin-analytics__stats">
                <div><dt>Success rate</dt><dd>{stats.success_rate === null ? '—' : `${formatCount(stats.success_rate, 1)}%`} <small className="admin-analytics__vs">{formatCount(stats.total - stats.failed)} of {formatCount(stats.total)}</small></dd></div>
                <div><dt>Failed</dt><dd className={stats.failed > 0 ? 'is-negative' : undefined}>{formatCount(stats.failed)}</dd></div>
              </dl>
            </>
          )}
        </ChartCard>
        <ChartCard className="admin-analytics__span-6" title="AI usage" description="Case-brief requests per bucket (bars, failed in red) and total tokens (line)." ready={data != null} empty={data?.ai?.empty} emptyTitle="No AI requests" emptyText="No AI request was made in this period." icon={CpuChipIcon}>
          <div className="admin-analytics__chart-body"><canvas data-aa-chart="ai" data-section="usage" role="img" aria-label="AI requests and tokens over time" /></div>
        </ChartCard>
      </div>
    </section>
  );
});

const TopSwitch = memo(function TopSwitch() {
  return <Switcher name="top" label="Measure" options={TOP_OPTIONS} />;
});

const TherapistsSection = memo(function TherapistsSection({ top, attention, therapistFiltered, chartsReady }: { top: any; attention: any; therapistFiltered: boolean; chartsReady: boolean }) {
  const hidden = therapistFiltered || top?.hidden;
  const emptyTop = top != null && Object.values(top.metrics ?? {}).every((metric: any) => metric.rows.length === 0);
  return (
    <section className="admin-analytics__section" id="aa-therapists" aria-labelledby="aa-therapists-title">
      <SectionData name="top" data={top} chartsReady={chartsReady} />
      <SectionData name="attention" data={attention} chartsReady={chartsReady} />
      <header className="admin-analytics__section-head">
        <div>
          <h2 id="aa-therapists-title">Therapists</h2>
          <p>Who drives usage, and who needs a follow-up.</p>
        </div>
      </header>
      {!hidden && (
        <div className="admin-analytics__row">
          <ChartCard className="admin-analytics__span-12" title="Top therapists" description="The ten therapists with the highest value for the chosen measure. Open a name to see the therapist." ready={top != null} empty={emptyTop} emptyTitle="No activity" emptyText="No therapist has activity in this period." icon={TrophyIcon} controls={<TopSwitch />}>
            {top && Object.entries(top.metrics).map(([metricKey, metric]: [string, any]) => {
              const max = Math.max(1, ...metric.rows.map((row: any) => Number(row.value)));
              return (
                <div key={metricKey} className="admin-analytics__top-metric" data-aa-top-metric={metricKey} hidden={metricKey !== 'sessions'}>
                  {metric.rows.length === 0 ? <p className="admin-analytics__note">No therapist has {String(metric.label).toLowerCase()} in this period.</p> : (
                    <div className="admin-analytics__table-wrap">
                      <table className="admin-analytics__table">
                        <thead><tr><th scope="col" className="admin-analytics__rank">#</th><th scope="col">Therapist</th><th scope="col" className="is-optional">Plan</th><th scope="col" className="is-share">{metric.label}</th></tr></thead>
                        <tbody>
                          {metric.rows.map((row: any, index: number) => (
                            <tr key={row.therapist_id ?? index}>
                              <td className="admin-analytics__rank">{index + 1}</td>
                              <td>{row.therapist_id ? <PanelLink className="admin-analytics__link" to={`/admin-dashboard/therapist-details?therapist_id=${row.therapist_id}`}>{row.name}</PanelLink> : row.name}</td>
                              <td className="is-optional">{row.plan}</td>
                              <td className="is-share"><div className="admin-analytics__share-cell"><span className="admin-analytics__share"><span style={{ width: `${Math.max(2, Math.round((row.value / max) * 1000) / 10)}%` }} /></span><span className="admin-analytics__share-label">{formatCount(Number(row.value), Number.isInteger(Number(row.value)) ? 0 : 1)}</span></div></td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  )}
                </div>
              );
            })}
          </ChartCard>
        </div>
      )}
      <div className="admin-analytics__row">
        <ChartCard className="admin-analytics__span-12" title="Needs attention" description="Therapists who need a follow-up, with the highest-priority reason first." ready={attention != null} empty={attention?.rows?.length === 0} emptyTitle="Nothing needs attention" emptyText="No therapist matches an attention rule right now." icon={CheckCircleIcon}>
          {attention && (
            <>
              <div className="admin-analytics__table-wrap" role="region" aria-label="Therapists needing attention" tabIndex={0} data-aa-attention="">
                <table className="admin-analytics__table">
                  <thead><tr><th scope="col">Therapist</th><th scope="col">Plan</th><th scope="col">Reason</th><th scope="col">Last seen</th><th scope="col">Subscription ends</th></tr></thead>
                  <tbody>
                    {attention.rows.map((row: any, index: number) => (
                      <tr key={row.therapist_id ?? index} data-reasons={(row.reasons ?? []).join(',')} hidden={index >= 8}>
                        <td>{row.therapist_id ? <PanelLink className="admin-analytics__link" to={`/admin-dashboard/therapist-details?therapist_id=${row.therapist_id}`}>{row.name}</PanelLink> : row.name}</td>
                        <td>{row.plan}</td>
                        <td><span className={`admin-analytics__badge is-${row.reason}`}>{row.reason_label}</span>{row.extra?.length > 0 && <span className="admin-analytics__more" title={row.extra.join(', ')}>+{row.extra.length}</span>}</td>
                        <td>{row.last_seen ?? 'Never'}</td>
                        <td>{row.ends_at ?? '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <footer className="admin-analytics__table-foot">
                <span data-aa-attention-count="" data-total={attention.total}>Showing {Math.min(8, attention.rows.length)} of {formatCount(attention.total)}</span>
                {attention.rows.length > 8 && <button type="button" className="admin-analytics__button admin-analytics__button--secondary" data-aa-attention-toggle="">View all</button>}
                <button type="button" className="admin-analytics__button admin-analytics__button--secondary" data-aa-attention-clear="" hidden>Clear filter</button>
              </footer>
            </>
          )}
        </ChartCard>
      </div>
    </section>
  );
});

function Heatmap({ rows, hours, caption, noun = 'sessions', singular = 'session', hasOther = false }: { rows: any[]; hours: number[]; caption: string; noun?: string; singular?: string; hasOther?: boolean }) {
  const columns = hours.length + (hasOther ? 1 : 0);
  return (
    <>
      <div className="admin-analytics__heat-scroll" tabIndex={0} role="region" aria-label={`${caption}, scrolls sideways on small screens`}>
        <div className="admin-analytics__heat" style={{ ['--aa-cols' as string]: String(columns) }} aria-hidden="true">
          <div className="admin-analytics__heat-row is-head">
            <span className="admin-analytics__heat-day" />
            {hours.map((hour) => <span key={hour} className="admin-analytics__heat-hour">{String(hour).padStart(2, '0')}</span>)}
            {hasOther && <span className="admin-analytics__heat-hour">Other</span>}
          </div>
          {rows.map((row) => (
            <div key={row.day} className="admin-analytics__heat-row">
              <span className="admin-analytics__heat-day">{String(row.day).slice(0, 3)}</span>
              {row.cells.map((cell: any) => <span key={cell.hour} className={`admin-analytics__heat-cell is-l${cell.level}`} title={`${row.day} ${String(cell.hour).padStart(2, '0')}:00, ${formatCount(cell.value)} ${cell.value === 1 ? singular : noun}`} />)}
              {hasOther && <span className={`admin-analytics__heat-cell is-l${row.other.level}`} title={`${row.day} other hours, ${formatCount(row.other.value)} ${noun}`} />}
            </div>
          ))}
        </div>
      </div>
      <table className="admin-analytics__sr-only">
        <caption>{caption}</caption>
        <thead>
          <tr>
            <th scope="col">Day</th>
            {hours.map((hour) => <th key={hour} scope="col">{String(hour).padStart(2, '0')}:00</th>)}
            {hasOther && <th scope="col">Other hours</th>}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row.day}>
              <th scope="row">{row.day}</th>
              {row.cells.map((cell: any) => <td key={cell.hour}>{cell.value}</td>)}
              {hasOther && <td>{row.other.value}</td>}
            </tr>
          ))}
        </tbody>
      </table>
    </>
  );
}
