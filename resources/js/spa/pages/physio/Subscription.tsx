import { useMemo, useState } from 'react';
import { CheckCircleIcon, ChevronDownIcon, CircleStackIcon, UsersIcon } from '@heroicons/react/24/outline';
import { RectangleStackIcon, MagnifyingGlassIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BusyButton } from '../../components/loading/BusyButton';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { EmptyState } from '../../components/ui/EmptyState';
import { PaginationNumbered } from '../../components/ui/PaginationNumbered';
import { api } from '../../lib/api/client';
import { axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { physioBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type Period = {
  available?: boolean;
  has_discount?: boolean;
  discount?: { label?: string; expiry_label?: string } | null;
  base_total_label?: string;
  discounted_total_label?: string;
  base_display_label?: string;
  discounted_display_label?: string;
  base_display_total?: number;
  discounted_display_total?: number;
  base_total?: number;
  discounted_total?: number;
  supporting_price_label?: string;
};

type Plan = {
  id: string;
  name: string;
  desc?: string | null;
  tier: 'starter' | 'basic' | 'other';
  max_patients: number;
  max_storage_label: string;
  periods: Record<string, Period>;
  active_discount?: { label?: string; periods_label?: string } | null;
  features: { text: string; tone: 'ok' | 'unavailable' | 'highlight' }[];
};

type Account = {
  has_active_subscription: boolean;
  subscription_ends_at_label: string | null;
  days_remaining: number | null;
  can_cancel_subscription: boolean;
  is_cancelled_grace_period: boolean;
  cancellation_grace_ends_at_label: string;
  current_plan_id: string | null;
  current_plan_name: string | null;
  current_plan: {
    plan_name: string;
    duration_months: number | null;
    display_price_label: string;
    supporting_price_label: string;
  } | null;
};

type UsageSide = { summary_label: string; percent: number | null; is_unlimited: boolean; used_label: string; used?: number; used_bytes?: number };
type PageData = {
  plans_purchase_enabled: boolean;
  subscribe_locked: boolean;
  subscribe_locked_message: string;
  account: Account;
  usage: { patients: UsageSide; storage: UsageSide };
  trends: { patients: { values: number[] } };
  patient_capacity: { base: number | null; extra: number };
  periods: number[];
  plans: Plan[];
  maximum_yearly_saving: number;
  contact_url: string;
  whish_flash: { type: string; message: string } | null;
};

type HistoryRow = {
  id: string;
  record_type: string;
  plan_name: { text: string; title: string };
  duration: string;
  total_price: string;
  discount: { text: string; title: string };
  status_label: string;
  status_variant: string;
  has_notes: boolean;
  notes_full: string;
  date_label: string | null;
  time_label: string | null;
};

type ThankYou = { planName: string; periodLabel: string; totalLabel: string; endsAtLabel: string };

function periodOf(plan: Plan | null, months: number): Period | null {
  return plan?.periods?.[String(months)] ?? null;
}

function periodLabel(months: number): string {
  return months === 1 ? '1 month' : `${months} months`;
}

function displayLabel(period: Period | null, discounted: boolean): string {
  if (!period) return '';
  return discounted ? (period.discounted_display_label || period.discounted_total_label || '') : (period.base_display_label || period.base_total_label || '');
}

function billingSummary(period: Period | null, months: number): string {
  if (!period) return '';
  return months === 12 ? `${period.discounted_total_label || period.base_total_label || ''} billed yearly` : 'Billed monthly';
}

function discountPill(period: Period | null): string {
  const discount = period?.discount;
  if (!discount) return '';
  const expiry = (discount.expiry_label || '').replace(/^Valid until\s+/i, 'until ');
  return [discount.label || '', expiry === 'No expiry date' ? '' : expiry].filter(Boolean).join(' ');
}

function newAccessEnds(months: number): string {
  const end = new Date();
  end.setDate(end.getDate() + months * 30);
  return end.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

export function SubscriptionPage() {
  usePageMeta({ title: 'Subscription', breadcrumbs: [{ url: null, label: 'Subscription' }] });
  usePageStyles({ page: ['css/filament/Physio/Pages/subscription.css'], bundles: physioBundleStyles('Subscription') });
  const queryClient = useQueryClient();
  const [tab, setTab] = useState<'plan' | 'history'>('plan');
  const [months, setMonths] = useState(1);
  const [plansOpen, setPlansOpen] = useState(false);
  const [pending, setPending] = useState<Plan | null>(null);
  const [cancelOpen, setCancelOpen] = useState(false);
  const [manageOpen, setManageOpen] = useState(false);
  const [thankYou, setThankYou] = useState<ThankYou | null>(null);
  const [order, setOrder] = useState('newest');
  const [date, setDate] = useState('all');
  const [recordType, setRecordType] = useState('all');
  const [page, setPage] = useState(1);
  const [note, setNote] = useState<string | null>(null);

  const account = useQuery({
    queryKey: queryKeys.physio.subscription,
    queryFn: async () => (await api.get<{ data: PageData }>('/physio/subscription')).data.data,
  });
  const history = useQuery({
    queryKey: queryKeys.physio.subscriptionHistory(page, order, date, recordType),
    queryFn: async () => (await api.get<{ data: { rows: HistoryRow[]; history_total: number; dates: { value: string; label: string }[]; meta: { current_page: number; last_page: number; per_page: number; total: number } } }>('/physio/subscription/history', { params: { page, order, date, record_type: recordType } })).data.data,
    enabled: tab === 'history',
  });

  const data = account.data;
  const subscribe = useMutation({
    mutationFn: async (plan: Plan) => (await api.post<{ data: { redirect?: string; thank_you?: ThankYou } }>('/physio/subscription', { plan_id: plan.id, duration_months: months })).data.data,
    onSuccess: (result) => {
      if (result.redirect) {
        window.location.assign(result.redirect);
        return;
      }
      setPending(null);
      setThankYou(result.thank_you ?? null);
      toast({ title: 'Subscription active', body: `Your ${result.thank_you?.planName ?? 'plan'} plan is now active.`, status: 'success' });
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.subscription });
      void queryClient.invalidateQueries({ queryKey: ['physio', 'subscription', 'history'] });
    },
    onError: (error) => toast({ title: 'Unable to complete subscription', body: axiosMessage(error), status: 'danger' }),
  });
  const cancel = useMutation({
    mutationFn: async () => (await api.post<{ data: { message: string } }>('/physio/subscription/cancel')).data.data,
    onSuccess: (result) => {
      setCancelOpen(false);
      toast({ title: 'Subscription cancelled', body: result.message, status: 'success' });
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.subscription });
      void queryClient.invalidateQueries({ queryKey: ['physio', 'subscription', 'history'] });
    },
    onError: (error) => toast({ title: 'Unable to cancel subscription', body: axiosMessage(error), status: 'danger' }),
  });

  const current = data?.account.current_plan ?? null;
  const days = data?.account.days_remaining ?? null;
  const termDays = Math.max(1, (current?.duration_months ?? 0) * 30);
  const termUsed = days !== null ? Math.max(0, Math.min(100, Math.round((((termDays - Math.min(termDays, days)) / termDays) * 100) * 10) / 10)) : 100;
  const patients = data?.usage.patients;
  const storage = data?.usage.storage;
  const newPatients = useMemo(() => (data?.trends.patients.values ?? []).reduce((sum, value) => sum + Number(value || 0), 0), [data]);
  const meter = (used: number, percent: number | null) => (used > 0 && percent !== null ? Math.max(2, percent) : (percent ?? 0));

  return (
    <div className="plans-view-mode">
      {data?.whish_flash && (
        <div className={`plans-view-mode__whish-flash plans-view-mode__whish-flash--${data.whish_flash.type || 'info'}`} role={data.whish_flash.type === 'error' ? 'alert' : 'status'}>{data.whish_flash.message}</div>
      )}
      <header className="plans-view-mode__header">
        <div>
          <h1 className="plans-view-mode__title">Subscription</h1>
          <p className="plans-view-mode__subtitle">Manage your plan, usage, and billing history.</p>
        </div>
        {data?.plans_purchase_enabled ? (
          <button type="button" className="plans-view-mode__change-plan-btn" onClick={() => setPlansOpen(true)}>Change plan</button>
        ) : (
          <p className="plans-view-mode__changes-note">Plan changes are unavailable right now.</p>
        )}
      </header>
      <main className="plans-view-mode__shell">
        <div className="plans-view-mode__tabs" role="tablist" aria-label="Subscription sections">
          <button type="button" className={`plans-view-mode__tab${tab === 'plan' ? ' is-active' : ''}`} id="subscription-tab-plan" role="tab" aria-selected={tab === 'plan'} onClick={() => setTab('plan')}>Plan</button>
          <span className="plans-view-mode__tab-sep" aria-hidden="true" />
          <button type="button" className={`plans-view-mode__tab${tab === 'history' ? ' is-active' : ''}`} id="subscription-tab-history" role="tab" aria-selected={tab === 'history'} onClick={() => setTab('history')}>Subscription history</button>
        </div>
        {tab === 'plan' && data && (
          <div id="subscription-panel-plan" role="tabpanel" aria-labelledby="subscription-tab-plan">
            <div className="physio-subscription-overview" aria-label="Subscription overview">
              {current ? (
                <section className="physio-subscription-current" aria-labelledby="physio-current-plan-heading">
                  <div className="physio-subscription-current__head">
                    <div className="physio-subscription-current__identity">
                      <div className="physio-subscription-current__title-row">
                        <h2 id="physio-current-plan-heading" className="physio-subscription-current__title">{current.plan_name}</h2>
                        <span className={`physio-subscription-current__badge physio-subscription-current__badge--${data.account.is_cancelled_grace_period ? 'cancelled' : data.account.has_active_subscription ? 'current' : 'expired'}`}>
                          {data.account.is_cancelled_grace_period ? 'Cancelled' : data.account.has_active_subscription ? 'Current plan' : 'Expired'}
                        </span>
                      </div>
                      <p className="physio-subscription-current__price">{current.display_price_label} <span>/ month</span></p>
                      {current.duration_months === 12 ? <p className="physio-subscription-current__billing-note">{current.supporting_price_label}</p> : (current.duration_months ?? 0) > 0 && <p className="physio-subscription-current__billing-note">billed monthly</p>}
                    </div>
                    {data.account.can_cancel_subscription && (
                      <div className="physio-subscription-manage">
                        <button type="button" className="physio-subscription-manage__trigger" aria-expanded={manageOpen} aria-controls="physio-subscription-manage-menu" onClick={() => setManageOpen((open) => !open)}>
                          <span>Manage</span>
                          <ChevronDownIcon aria-hidden="true" />
                        </button>
                        {manageOpen && (
                          <div id="physio-subscription-manage-menu" className="physio-subscription-manage__menu">
                            <button type="button" className="physio-subscription-manage__danger" onClick={() => { setManageOpen(false); setCancelOpen(true); }}>Cancel subscription</button>
                          </div>
                        )}
                      </div>
                    )}
                  </div>
                  <div className="physio-subscription-current__access">
                    <div>
                      <p className="physio-subscription-current__access-label">Access until</p>
                      <p className="physio-subscription-current__access-date">{data.account.subscription_ends_at_label ?? '—'}</p>
                    </div>
                    {data.account.has_active_subscription && days !== null && <p className="physio-subscription-current__days">{days === 0 ? 'Ends today' : `${days.toLocaleString('en-US')} ${days === 1 ? 'day' : 'days'} left`}</p>}
                  </div>
                  {data.account.has_active_subscription && days !== null && (
                    <div className="physio-subscription-current__term-meter" role="progressbar" aria-label="Subscription term used" aria-valuemin={0} aria-valuemax={100} aria-valuenow={termUsed}>
                      <span style={{ width: `${termUsed}%` }} />
                    </div>
                  )}
                  {data.account.is_cancelled_grace_period && <p className="physio-subscription-current__grace-note">Your plan was cancelled. Access continues through the date above.</p>}
                </section>
              ) : (
                <section className="physio-subscription-current physio-subscription-current--empty" aria-labelledby="physio-current-plan-heading">
                  <h2 id="physio-current-plan-heading" className="physio-subscription-current__title">No active plan</h2>
                  <p className="physio-subscription-current__empty-copy">{data.plans_purchase_enabled ? 'Choose a plan to unlock full account access.' : 'Plan changes are unavailable right now. Please check back soon.'}</p>
                </section>
              )}
              <section className="physio-subscription-usage" aria-labelledby="physio-subscription-usage-heading">
                <div className="physio-subscription-section-heading">
                  <div>
                    <h2 id="physio-subscription-usage-heading" className="physio-subscription-section-heading__title">Usage</h2>
                    <p className="physio-subscription-section-heading__copy">Your current plan capacity at a glance.</p>
                  </div>
                </div>
                <div className="physio-subscription-usage__grid">
                  <article className="physio-subscription-usage__card">
                    <div className="physio-subscription-usage__card-head">
                      <div>
                        <p className="physio-subscription-usage__label">Patients</p>
                        <p className="physio-subscription-usage__value">{patients?.summary_label}</p>
                      </div>
                      <span className="physio-subscription-usage__icon" aria-hidden="true"><UsersIcon /></span>
                    </div>
                    {patients?.is_unlimited ? <p className="physio-subscription-usage__caption">No patient limit on your account.</p> : patients?.percent !== null && patients ? (
                      <>
                        <div className="physio-subscription-usage__meter" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={patients.percent ?? 0} aria-label="Patient capacity used"><span className="physio-subscription-usage__meter-fill" style={{ width: `${meter(patients.used ?? 0, patients.percent)}%` }} /></div>
                        <p className="physio-subscription-usage__caption">{(data.patient_capacity.extra ?? 0) > 0 && data.patient_capacity.base !== null ? `${data.patient_capacity.base.toLocaleString('en-US')} plan + ${data.patient_capacity.extra.toLocaleString('en-US')} extra` : `${patients.percent}% of your patient limit`}</p>
                      </>
                    ) : <p className="physio-subscription-usage__caption">{patients?.used_label} patients on your account.</p>}
                    <p className="physio-subscription-usage__stat"><strong>{newPatients.toLocaleString('en-US')}</strong> new {newPatients === 1 ? 'patient' : 'patients'} in the last 30 days</p>
                  </article>
                  <article className="physio-subscription-usage__card">
                    <div className="physio-subscription-usage__card-head">
                      <div>
                        <p className="physio-subscription-usage__label">Storage</p>
                        <p className="physio-subscription-usage__value">{storage?.summary_label}</p>
                      </div>
                      <span className="physio-subscription-usage__icon" aria-hidden="true"><CircleStackIcon /></span>
                    </div>
                    {storage?.is_unlimited ? <p className="physio-subscription-usage__caption">No storage limit on your account.</p> : storage?.percent !== null && storage ? (
                      <>
                        <div className="physio-subscription-usage__meter" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={storage.percent ?? 0} aria-label="Storage capacity used"><span className="physio-subscription-usage__meter-fill" style={{ width: `${meter(storage.used_bytes ?? 0, storage.percent)}%` }} /></div>
                        <p className="physio-subscription-usage__caption">{storage.percent}% of your storage limit</p>
                      </>
                    ) : <p className="physio-subscription-usage__caption">{storage?.used_label} used.</p>}
                  </article>
                </div>
              </section>
            </div>
          </div>
        )}
        {tab === 'history' && (
          <section id="subscription-panel-history" className="physio-subscription-history" role="tabpanel" aria-labelledby="subscription-tab-history">
            <div className="physio-subscription-history__head">
              <h2 id="physio-subscription-history-heading" className="physio-subscription-history__title">Subscription history</h2>
              <p className="physio-subscription-history__subtitle">Past subscriptions and bonus days recorded on your account.</p>
            </div>
            <div className="physio-subscription-history__table-block">
              {(history.data?.history_total ?? 0) >= 10 && (
                <div className="physio-subscription-history__filters" role="search" aria-label="Filter subscription history">
                  <label className="physio-subscription-history__filter-field"><span className="physio-subscription-history__filter-label">Show</span>
                    <select className="physio-subscription-history__filter-input" value={recordType} onChange={(event) => { setRecordType(event.target.value); setPage(1); }}><option value="all">All records</option><option value="subscriptions">Subscriptions only</option><option value="validity_days">Bonus days only</option></select>
                  </label>
                  <label className="physio-subscription-history__filter-field"><span className="physio-subscription-history__filter-label">Order</span>
                    <select className="physio-subscription-history__filter-input" value={order} onChange={(event) => { setOrder(event.target.value); setPage(1); }}><option value="newest">Newest first</option><option value="oldest">Oldest first</option></select>
                  </label>
                  <label className="physio-subscription-history__filter-field"><span className="physio-subscription-history__filter-label">Date</span>
                    <select className="physio-subscription-history__filter-input" value={date} onChange={(event) => { setDate(event.target.value); setPage(1); }}><option value="all">All dates</option>{history.data?.dates.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</select>
                  </label>
                  <button type="button" className="physio-subscription-history__clear-btn" onClick={() => { setOrder('newest'); setDate('all'); setRecordType('all'); setPage(1); }}>Clear filters</button>
                </div>
              )}
              {history.isFetching && <div className="physio-subscription-history__loading" role="status"><span className="physio-subscription-history__spinner" aria-hidden="true" /><span>Updating history…</span></div>}
              {(history.data?.rows.length ?? 0) === 0 && !history.isLoading ? (
                (history.data?.history_total ?? 0) === 0
                  ? <EmptyState title="No subscription history yet" description="Your plan changes, renewals, and bonus days will appear here." icon={RectangleStackIcon} />
                  : <EmptyState title="No records match" description="Try adjusting or clearing your filters." icon={MagnifyingGlassIcon} />
              ) : (
                <div className="physio-subscription-history__table-wrap">
                  <table className="physio-subscription-history__table">
                    <thead><tr><th>Plan</th><th>Duration</th><th>Total price</th><th>Discount</th><th>Status</th><th>Date</th><th><span className="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                      {history.data?.rows.map((row) => {
                        const bonus = row.record_type === 'validity_days';
                        return (
                          <tr key={`${row.record_type}-${row.id}`}>
                            <td data-label="Plan"><span className="physio-subscription-history__cell-text" title={row.plan_name.title || undefined}>{bonus ? 'Bonus days' : row.plan_name.text}</span></td>
                            <td data-label="Duration"><span className="physio-subscription-history__cell-text">{row.duration}</span></td>
                            <td data-label="Total price"><span className="physio-subscription-history__cell-text">{row.total_price}</span></td>
                            <td data-label="Discount"><span className="physio-subscription-history__cell-text" title={row.discount.title || undefined}>{row.discount.text}</span></td>
                            <td data-label="Status"><span className={`physio-subscription-history__badge physio-subscription-history__badge--${row.status_variant}`}>{row.status_label}</span></td>
                            <td data-label="Date">{row.date_label ? <><span className="physio-subscription-history__date">{row.date_label}</span><span className="physio-subscription-history__time">{row.time_label}</span></> : <span>—</span>}</td>
                            <td data-label="Actions" className="physio-subscription-history__actions">{bonus && row.has_notes && <button type="button" className="physio-subscription-history__note-btn" aria-label="View bonus days note" onClick={() => setNote(row.notes_full)}>Note</button>}</td>
                          </tr>
                        );
                      })}
                    </tbody>
                  </table>
                </div>
              )}
              {history.data && history.data.meta.last_page > 1 && (
                <div className="physio-subscription-history__pagination">
                  <PaginationNumbered total={history.data.meta.total} perPage={history.data.meta.per_page} currentPage={history.data.meta.current_page} lastPage={history.data.meta.last_page} onPage={setPage} label="records" />
                </div>
              )}
            </div>
          </section>
        )}
      </main>

      <FormModal title="Change plan" subtitle="Choose a billing period, then select a plan." dialogId="physio-change-plan" modalClass="physio-change-plan-modal" open={plansOpen} onClose={() => setPlansOpen(false)}>
        <div className="physio-change-plan">
          {data?.subscribe_locked && (
            <div className="plans-view-mode__renew-lock" role="status">
              <div>
                <p className="plans-view-mode__renew-lock-title">Renewal locked</p>
                <p className="plans-view-mode__renew-lock-text">{data.subscribe_locked_message}</p>
                <button type="button" className="plans-view-mode__renew-lock-action" onClick={() => { setPlansOpen(false); setCancelOpen(true); }}>Cancel subscription to change plan</button>
              </div>
            </div>
          )}
          <div className="plans-view-mode__billing-bar">
            <div className="plans-view-mode__billing-toggle" role="group" aria-label="Billing period">
              {(data?.periods ?? [1, 12]).map((value) => (
                <button key={value} type="button" className={`plans-view-mode__billing-toggle-btn${months === value ? ' plans-view-mode__billing-toggle-btn--active' : ''}`} aria-pressed={months === value} onClick={() => setMonths(value)}>
                  <span>{value === 1 ? 'Monthly' : 'Yearly'}</span>
                  {value === 12 && (data?.maximum_yearly_saving ?? 0) > 0 && <span className="plans-view-mode__billing-saving">Save {data?.maximum_yearly_saving}%</span>}
                </button>
              ))}
            </div>
          </div>
          {(data?.plans.length ?? 0) === 0 ? <EmptyState title="No plans available" description="Paid subscription plans will appear here when they are available." icon={RectangleStackIcon} /> : (
            <div className="plans-view-mode__grid" aria-live="polite">
              {data?.plans.map((plan) => {
                const period = periodOf(plan, months);
                const currentPlan = data.account.current_plan_id === plan.id;
                return (
                  <article key={plan.id} className={`plans-view-mode__card${currentPlan ? ' plans-view-mode__card--current' : ''}${!currentPlan && plan.tier === 'basic' ? ' plans-view-mode__card--recommended' : ''}${period?.available ? '' : ' plans-view-mode__card--unavailable'}`} aria-label={`${plan.name} plan card`}>
                    <div className="plans-view-mode__card-top">
                      <h3 className="plans-view-mode__card-name">{plan.name}</h3>
                      {currentPlan ? <span className="plans-view-mode__badge plans-view-mode__badge--current">Current plan</span> : plan.tier === 'basic' && <span className="plans-view-mode__badge plans-view-mode__badge--recommended">Recommended</span>}
                    </div>
                    <div className="plans-view-mode__pricing" aria-label="Price for selected period">
                      {period?.available ? (
                        <div className="plans-view-mode__pricing-inner">
                          <div className="plans-view-mode__price-stack">
                            {period.has_discount && <span className="plans-view-mode__price-original">{displayLabel(period, false)}</span>}
                            <span className="plans-view-mode__price-amount">{displayLabel(period, !!period.has_discount)}</span>
                            <span className="plans-view-mode__price-qualifier">/ month</span>
                          </div>
                          <p className="plans-view-mode__price-period">{billingSummary(period, months)}</p>
                          {period.has_discount && <p className="plans-view-mode__discount-pill">{discountPill(period)}</p>}
                        </div>
                      ) : (
                        <div className="plans-view-mode__pricing-unavailable">
                          <p className="plans-view-mode__pricing-unavailable-title">Not offered</p>
                          <p className="plans-view-mode__pricing-unavailable-copy">This plan is not available for {periodLabel(months)}.</p>
                        </div>
                      )}
                    </div>
                    {period?.available && <button type="button" className={`plans-view-mode__subscribe-btn${currentPlan ? ' plans-view-mode__subscribe-btn--current' : ''}`} disabled={data.subscribe_locked || currentPlan} onClick={() => { if (!data.subscribe_locked && !currentPlan) { setPlansOpen(false); setPending(plan); } }}>{currentPlan ? 'Your current plan' : `Switch to ${plan.name}`}</button>}
                    <div className="plans-view-mode__card-divider" aria-hidden="true" />
                    <ul className="plans-view-mode__features" aria-label={`${plan.name} plan features`}>
                      {plan.features.map((feature) => (
                        <li key={feature.text} className={feature.tone === 'unavailable' ? 'plans-view-mode__feature--unavailable' : feature.tone === 'highlight' ? 'plans-view-mode__feature--highlight' : undefined}>
                          <svg className="plans-view-mode__feature-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">{feature.tone === 'unavailable' ? <path d="m6 6 12 12M18 6 6 18" /> : <path d="m5 12 4 4L19 6" />}</svg>
                          <span>{feature.text}</span>
                        </li>
                      ))}
                    </ul>
                  </article>
                );
              })}
            </div>
          )}
          <p className="physio-change-plan__custom-note">Running a clinic? <a href={data?.contact_url}>Contact us for a custom setup.</a></p>
        </div>
      </FormModal>

      <FormModal title="Confirm subscription" subtitle="Review your plan before continuing." dialogId="physio-subscribe" open={pending !== null} locked={subscribe.isPending} onClose={() => { if (!subscribe.isPending) setPending(null); }}>
        {pending && data && (
          <>
            <div className="tm-form-body">
              <div className="tm-section">
                <p className="tm-section__title">Plan summary</p>
                <Summary plan={pending} months={months} />
                <div className="physio-subscribe-confirmation__notice" role="note">
                  <p className="physio-subscribe-confirmation__notice-title">Before you confirm</p>
                  <ul className="physio-subscribe-confirmation__notice-list">
                    {data.account.has_active_subscription ? (
                      <>
                        <li>Your current plan (<strong>{data.account.current_plan_name ?? 'your current plan'}</strong>) will be <strong>cancelled immediately</strong> when you confirm.</li>
                        <li>Any remaining time on your current subscription <strong>will not carry over</strong>.</li>
                        <li>Your new <strong>{pending.name}</strong> plan starts today; access continues until <strong>{newAccessEnds(months)}</strong>.</li>
                        <li>Patient and storage limits will update to match the new plan.</li>
                      </>
                    ) : (
                      <>
                        <li>Your new plan starts today and runs for <strong>{periodLabel(months)}</strong>.</li>
                        <li>Access continues until <strong>{newAccessEnds(months)}</strong>.</li>
                        <li>Your patient and storage limits will be set to this plan&apos;s caps.</li>
                      </>
                    )}
                    <li>Demo checkout completes instantly — no card required. A real payment gateway can be connected later.</li>
                  </ul>
                </div>
              </div>
            </div>
            <div className="tm-footer">
              <button type="button" className="tm-btn tm-btn--cancel" disabled={subscribe.isPending} onClick={() => setPending(null)}>Cancel</button>
              <button type="button" className="tm-btn tm-btn--primary" disabled={subscribe.isPending} onClick={() => subscribe.mutate(pending)}><BusyButton busy={subscribe.isPending} idleLabel="Confirm & subscribe" busyLabel="Processing…" /></button>
            </div>
          </>
        )}
      </FormModal>

      <FormModal title="Cancel subscription" subtitle="Please review before confirming." dialogId="physio-cancel-subscription" open={cancelOpen} locked={cancel.isPending} onClose={() => { if (!cancel.isPending) setCancelOpen(false); }}>
        <div className="tm-form-body">
          <div className="tm-section">
            <div className="physio-cancel-subscription__warning" role="alert">
              <p className="physio-cancel-subscription__warning-title">What happens when you cancel</p>
              <ul className="physio-cancel-subscription__warning-list">
                <li>You will lose any remaining days from your current paid subscription period.</li>
                <li>Your access will continue for <strong>{data?.account.cancellation_grace_ends_at_label}</strong> (7 days from today) so you can renew or choose another plan.</li>
                <li>This action cannot be undone.</li>
              </ul>
            </div>
          </div>
        </div>
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" disabled={cancel.isPending} onClick={() => setCancelOpen(false)}>Keep subscription</button>
          <button type="button" className="tm-btn tm-btn--danger" disabled={cancel.isPending} onClick={() => cancel.mutate()}><BusyButton busy={cancel.isPending} idleLabel="Confirm cancellation" busyLabel="Cancelling…" /></button>
        </div>
      </FormModal>

      <ConfirmModal title="Thank you!" subtitle="Your subscription is active." dialogId="physio-subscribe-thank-you" variant="celebration" open={thankYou !== null} onClose={() => setThankYou(null)} footer={<button type="button" className="tm-btn tm-btn--primary" onClick={() => setThankYou(null)}>Continue</button>}>
        {thankYou && (
          <div className="physio-subscribe-thank-you">
            <div className="physio-subscribe-thank-you__icon" aria-hidden="true"><CheckCircleIcon className="size-12 text-primary" /></div>
            <p className="tm-confirm-text">Thanks for subscribing to <strong className="tm-confirm-name">{thankYou.planName || 'your plan'}</strong>. Your access is ready to use.</p>
            <div className="physio-subscribe-summary physio-subscribe-thank-you__summary">
              <div className="physio-subscribe-summary__row"><span className="physio-subscribe-summary__label">Plan</span><span className="physio-subscribe-summary__value">{thankYou.planName}</span></div>
              <div className="physio-subscribe-summary__row"><span className="physio-subscribe-summary__label">Billing period</span><span className="physio-subscribe-summary__value">{thankYou.periodLabel}</span></div>
              {thankYou.totalLabel && <div className="physio-subscribe-summary__row"><span className="physio-subscribe-summary__label">Total paid</span><span className="physio-subscribe-summary__value physio-subscribe-summary__value--price">{thankYou.totalLabel}</span></div>}
              {thankYou.endsAtLabel && <div className="physio-subscribe-summary__row"><span className="physio-subscribe-summary__label">Access until</span><span className="physio-subscribe-summary__value">{thankYou.endsAtLabel}</span></div>}
            </div>
            <p className="tm-confirm-hint">Demo checkout completed instantly. A real payment gateway can be connected later — your plan limits and renewal date are already applied.</p>
          </div>
        )}
      </ConfirmModal>

      <ConfirmModal title="Bonus days note" subtitle="Details for these bonus days." dialogId="physio-validity-note" open={note !== null} onClose={() => setNote(null)} footer={<button type="button" className="tm-btn tm-btn--cancel" onClick={() => setNote(null)}>Close</button>}>
        <p className="physio-subscription-history__note-text">{note}</p>
      </ConfirmModal>
    </div>
  );
}

function Summary({ plan, months }: { plan: Plan; months: number }) {
  const period = periodOf(plan, months);
  return (
    <div className="physio-subscribe-summary">
      <div className="physio-subscribe-summary__row"><span className="physio-subscribe-summary__label">Plan</span><span className="physio-subscribe-summary__value">{plan.name}</span></div>
      {plan.desc && <div className="physio-subscribe-summary__row"><span className="physio-subscribe-summary__label">Description</span><span className="physio-subscribe-summary__value physio-subscribe-summary__value--muted">{plan.desc}</span></div>}
      <div className="physio-subscribe-summary__row"><span className="physio-subscribe-summary__label">Billing period</span><span className="physio-subscribe-summary__value">{periodLabel(months)}</span></div>
      <div className="physio-subscribe-summary__row"><span className="physio-subscribe-summary__label">Total due</span><span className="physio-subscribe-summary__value physio-subscribe-summary__value--price">{period?.has_discount ? <><span className="physio-subscribe-summary__price-original">{period.base_total_label}</span> {period.discounted_total_label}</> : period?.base_total_label}</span></div>
      {months === 12 && <div className="physio-subscribe-summary__row"><span className="physio-subscribe-summary__label">Display rate</span><span className="physio-subscribe-summary__value physio-subscribe-summary__value--muted">{period?.has_discount ? <><span className="physio-subscribe-summary__price-original">{displayLabel(period, false)}</span> {displayLabel(period, true)} / month</> : `${displayLabel(period, false)} / month`}</span></div>}
      {plan.active_discount && <div className="physio-subscribe-summary__row"><span className="physio-subscribe-summary__label">Discount</span><span className="physio-subscribe-summary__value physio-subscribe-summary__value--discount">{plan.active_discount.label}{!period?.has_discount && <span className="physio-subscribe-summary__discount-note"> (applies to {plan.active_discount.periods_label || ''})</span>}</span></div>}
      <div className="physio-subscribe-summary__row"><span className="physio-subscribe-summary__label">Max patients</span><span className="physio-subscribe-summary__value">Up to {Number(plan.max_patients || 0).toLocaleString()}</span></div>
      <div className="physio-subscribe-summary__row"><span className="physio-subscribe-summary__label">Storage</span><span className="physio-subscribe-summary__value">{plan.max_storage_label}</span></div>
    </div>
  );
}
