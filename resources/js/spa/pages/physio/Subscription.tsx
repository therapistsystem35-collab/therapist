import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Alert } from '@/components/common/Alert';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { FilterSelect } from '@/components/common/FilterSelect';
import { InlineLink } from '@/components/common/InlineLink';
import { Meter } from '@/components/common/Meter';
import { Pagination } from '@/components/common/Pagination';
import { PricingCard } from '@/components/common/PricingCard';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Tabs } from '@/components/common/Tabs';
import { Text } from '@/components/common/Text';
import { ChevronDownIcon, LayersIcon, SearchIcon } from '@/components/common/icons';
import { Cluster, Grid, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { api } from '../../lib/api/client';
import { axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { usePageMeta } from '../../lib/shell/pageMeta';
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
  const queryClient = useQueryClient();
  const [tab, setTab] = useState<'plan' | 'history'>('plan');
  const [months, setMonths] = useState(1);
  const [plansOpen, setPlansOpen] = useState(false);
  const [pending, setPending] = useState<Plan | null>(null);
  const [cancelOpen, setCancelOpen] = useState(false);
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

  const statusTone = (variant: string): BadgeTone => (variant === 'success' ? 'success' : variant === 'danger' ? 'danger' : 'neutral');
  const accountStatus = data?.account.is_cancelled_grace_period ? 'Cancelled' : data?.account.has_active_subscription ? 'Current plan' : 'Expired';
  const historyColumns: DataTableColumn<HistoryRow>[] = [
    { key: 'plan', header: 'Plan', render: (row) => <span title={row.plan_name.title || undefined}>{row.record_type === 'validity_days' ? 'Bonus days' : row.plan_name.text}</span> },
    { key: 'duration', header: 'Duration' },
    { key: 'total_price', header: 'Total price', align: 'end' },
    { key: 'discount', header: 'Discount', hideBelow: 'lg', render: (row) => <span title={row.discount.title || undefined}>{row.discount.text}</span> },
    { key: 'status', header: 'Status', render: (row) => <Badge tone={statusTone(row.status_variant)}>{row.status_label}</Badge> },
    {
      key: 'date',
      header: 'Date',
      render: (row) => (row.date_label ? (
        <span className="flex flex-col">
          <span>{row.date_label}</span>
          <Text as="span" tone="muted" size="label">{row.time_label}</Text>
        </span>
      ) : '—'),
    },
    {
      key: 'actions',
      header: <span className="sr-only">Actions</span>,
      align: 'end',
      render: (row) => (row.record_type === 'validity_days' && row.has_notes ? (
        <Button variant="ghost" size="sm" type="button" aria-label="View bonus days note" onClick={() => setNote(row.notes_full)}>Note</Button>
      ) : null),
    },
  ];

  return (
    <Page>
      <PageHeader
        title="Subscription"
        subtitle="Manage your plan, usage, and billing history."
        actions={
          data?.plans_purchase_enabled ? (
            <Button variant="secondary" type="button" onClick={() => setPlansOpen(true)}>Change plan</Button>
          ) : (
            <Text tone="muted">Plan changes are unavailable right now.</Text>
          )
        }
      />
      {data?.whish_flash ? (
        <Alert tone={data.whish_flash.type === 'error' ? 'danger' : 'success'}>{data.whish_flash.message}</Alert>
      ) : null}

      <Tabs
        label="Subscription sections"
        value={tab}
        onChange={(id) => setTab(id as 'plan' | 'history')}
        tabs={[{ id: 'plan', label: 'Plan' }, { id: 'history', label: 'Subscription history' }]}
      >
        {tab === 'plan' && data ? (
          <Stack gap="6">
            {current ? (
              <Card
                title={current.plan_name}
                subtitle={current.duration_months === 12 ? current.supporting_price_label : (current.duration_months ?? 0) > 0 ? 'Billed monthly' : undefined}
                actions={data.account.can_cancel_subscription ? (
                  <DropdownMenu
                    label="Manage subscription"
                    trigger={<Button variant="secondary" type="button" icon={<ChevronDownIcon aria-hidden="true" />}>Manage</Button>}
                  >
                    <DropdownMenuItem tone="danger" onSelect={() => setCancelOpen(true)}>Cancel subscription</DropdownMenuItem>
                  </DropdownMenu>
                ) : undefined}
              >
                <Stack gap="4">
                  <Cluster>
                    <Badge tone={data.account.has_active_subscription && !data.account.is_cancelled_grace_period ? 'success' : data.account.is_cancelled_grace_period ? 'warning' : 'danger'}>{accountStatus}</Badge>
                    <Text weight="semibold">{current.display_price_label} <Text as="span" tone="muted" weight="regular">/ month</Text></Text>
                  </Cluster>
                  <DescriptionList
                    columns={2}
                    items={[
                      { label: 'Access until', value: data.account.subscription_ends_at_label ?? '—' },
                      ...(data.account.has_active_subscription && days !== null
                        ? [{ label: 'Time left', value: days === 0 ? 'Ends today' : `${days.toLocaleString('en-US')} ${days === 1 ? 'day' : 'days'}` }]
                        : []),
                    ]}
                  />
                  {data.account.has_active_subscription && days !== null ? <Meter value={termUsed} label="Subscription term used" /> : null}
                  {data.account.is_cancelled_grace_period ? (
                    <Alert tone="warning">Your plan was cancelled. Access continues through the date above.</Alert>
                  ) : null}
                </Stack>
              </Card>
            ) : (
              <EmptyState
                title="No active plan"
                description={data.plans_purchase_enabled ? 'Choose a plan to unlock full account access.' : 'Plan changes are unavailable right now. Please check back soon.'}
                icon={LayersIcon}
                action={data.plans_purchase_enabled ? <Button variant="primary" type="button" onClick={() => setPlansOpen(true)}>Choose a plan</Button> : undefined}
              />
            )}

            <Stack gap="3">
              <div>
                <Text as="h2" size="base" weight="semibold">Usage</Text>
                <Text tone="muted" size="sm">Your current plan capacity at a glance.</Text>
              </div>
              <Grid>
                <Card title="Patients" subtitle={patients?.summary_label}>
                  <Stack gap="2">
                    {patients?.is_unlimited ? (
                      <Text tone="muted" size="sm">No patient limit on your account.</Text>
                    ) : patients?.percent !== null && patients ? (
                      <>
                        <Meter value={meter(patients.used ?? 0, patients.percent)} label="Patient capacity used" />
                        <Text tone="muted" size="sm">{(data.patient_capacity.extra ?? 0) > 0 && data.patient_capacity.base !== null ? `${data.patient_capacity.base.toLocaleString('en-US')} plan + ${data.patient_capacity.extra.toLocaleString('en-US')} extra` : `${patients.percent}% of your patient limit`}</Text>
                      </>
                    ) : (
                      <Text tone="muted" size="sm">{patients?.used_label} patients on your account.</Text>
                    )}
                    <Text size="sm"><strong>{newPatients.toLocaleString('en-US')}</strong> new {newPatients === 1 ? 'patient' : 'patients'} in the last 30 days</Text>
                  </Stack>
                </Card>
                <Card title="Storage" subtitle={storage?.summary_label}>
                  <Stack gap="2">
                    {storage?.is_unlimited ? (
                      <Text tone="muted" size="sm">No storage limit on your account.</Text>
                    ) : storage?.percent !== null && storage ? (
                      <>
                        <Meter value={meter(storage.used_bytes ?? 0, storage.percent)} label="Storage capacity used" />
                        <Text tone="muted" size="sm">{storage.percent}% of your storage limit</Text>
                      </>
                    ) : (
                      <Text tone="muted" size="sm">{storage?.used_label} used.</Text>
                    )}
                  </Stack>
                </Card>
              </Grid>
            </Stack>
          </Stack>
        ) : null}

        {tab === 'history' ? (
          <Stack gap="4">
            <div>
              <Text as="h2" size="base" weight="semibold">Subscription history</Text>
              <Text tone="muted" size="sm">Past subscriptions and bonus days recorded on your account.</Text>
            </div>
            {(history.data?.history_total ?? 0) >= 10 ? (
              <Toolbar
                filters={
                  <>
                    <FilterSelect label="Show" value={recordType} onChange={(value) => { setRecordType(value); setPage(1); }} options={[{ value: 'all', label: 'All records' }, { value: 'subscriptions', label: 'Subscriptions only' }, { value: 'validity_days', label: 'Bonus days only' }]} />
                    <FilterSelect label="Order" value={order} onChange={(value) => { setOrder(value); setPage(1); }} options={[{ value: 'newest', label: 'Newest first' }, { value: 'oldest', label: 'Oldest first' }]} />
                    <FilterSelect label="Date" value={date} onChange={(value) => { setDate(value); setPage(1); }} options={[{ value: 'all', label: 'All dates' }, ...(history.data?.dates ?? [])]} />
                  </>
                }
                actions={<Button variant="ghost" type="button" onClick={() => { setOrder('newest'); setDate('all'); setRecordType('all'); setPage(1); }}>Clear filters</Button>}
              />
            ) : null}
            {(history.data?.rows.length ?? 0) === 0 && !history.isLoading ? (
              (history.data?.history_total ?? 0) === 0
                ? <EmptyState title="No subscription history yet" description="Your plan changes, renewals, and bonus days will appear here." icon={LayersIcon} />
                : <EmptyState title="No records match" description="Try adjusting or clearing your filters." icon={SearchIcon} />
            ) : (
              <DataTable
                columns={historyColumns}
                rows={history.data?.rows ?? []}
                loading={history.isFetching}
                rowKey={(row) => `${row.record_type}-${row.id}`}
              />
            )}
            {history.data && history.data.meta.last_page > 1 ? (
              <Pagination variant="numbered" total={history.data.meta.total} perPage={history.data.meta.per_page} currentPage={history.data.meta.current_page} lastPage={history.data.meta.last_page} onPage={setPage} label="records" />
            ) : null}
          </Stack>
        ) : null}
      </Tabs>

      <FormModal title="Change plan" subtitle="Choose a billing period, then select a plan." dialogId="change-plan" size="wide" open={plansOpen} onClose={() => setPlansOpen(false)}>
        {data?.subscribe_locked ? (
          <Alert tone="warning" title="Renewal locked">
            <Stack gap="2">
              <span>{data.subscribe_locked_message}</span>
              <div>
                <Button variant="secondary" type="button" onClick={() => { setPlansOpen(false); setCancelOpen(true); }}>Cancel subscription to change plan</Button>
              </div>
            </Stack>
          </Alert>
        ) : null}
        <SegmentedControl
          label="Billing period"
          value={String(months)}
          onChange={(value) => setMonths(Number(value))}
          options={(data?.periods ?? [1, 12]).map((value) => ({
            value: String(value),
            label: value === 12 && (data?.maximum_yearly_saving ?? 0) > 0 ? `Yearly · save ${data?.maximum_yearly_saving}%` : value === 1 ? 'Monthly' : 'Yearly',
          }))}
        />
        {(data?.plans.length ?? 0) === 0 ? (
          <EmptyState title="No plans available" description="Paid subscription plans will appear here when they are available." icon={LayersIcon} />
        ) : (
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3" aria-live="polite">
            {data?.plans.map((plan) => {
              const period = periodOf(plan, months);
              const currentPlan = data.account.current_plan_id === plan.id;
              return (
                <PricingCard
                  key={plan.id}
                  name={plan.name}
                  current={currentPlan}
                  badge={plan.tier === 'basic' ? 'Recommended' : undefined}
                  price={period?.available ? (
                    <>
                      {period.has_discount ? <><s>{displayLabel(period, false)}</s>{' '}</> : null}
                      {displayLabel(period, !!period.has_discount)} <Text as="span" tone="muted" size="sm" weight="regular">/ month</Text>
                    </>
                  ) : 'Not offered'}
                  priceNote={period?.available ? (
                    <>
                      <span>{billingSummary(period, months)}</span>
                      {period.has_discount ? <span>{discountPill(period)}</span> : null}
                    </>
                  ) : <span>This plan is not available for {periodLabel(months)}.</span>}
                  features={plan.features.map((feature) => ({ label: feature.text, included: feature.tone !== 'unavailable' }))}
                  action={period?.available ? (
                    <Button variant={currentPlan ? 'secondary' : 'primary'} type="button" disabled={data.subscribe_locked || currentPlan} onClick={() => { if (!data.subscribe_locked && !currentPlan) { setPlansOpen(false); setPending(plan); } }}>
                      {currentPlan ? 'Your current plan' : `Switch to ${plan.name}`}
                    </Button>
                  ) : undefined}
                />
              );
            })}
          </div>
        )}
        <Text tone="muted" size="sm">Running a clinic? <InlineLink href={data?.contact_url ?? '#'}>Contact us for a custom setup.</InlineLink></Text>
      </FormModal>

      <FormModal
        title="Confirm subscription"
        subtitle="Review your plan before continuing."
        dialogId="subscribe"
        open={pending !== null}
        locked={subscribe.isPending}
        busy={subscribe.isPending}
        busyLabel="Processing…"
        submitLabel="Confirm & subscribe"
        cancelLabel="Cancel"
        onSubmit={() => { if (pending) subscribe.mutate(pending); }}
        onClose={() => { if (!subscribe.isPending) setPending(null); }}
      >
        {pending && data ? (
          <>
            <Summary plan={pending} months={months} />
            <Alert tone="neutral" title="Before you confirm">
              <ul className="flex flex-col gap-1">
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
            </Alert>
          </>
        ) : null}
      </FormModal>

      <ConfirmModal
        title="Cancel subscription"
        subtitle="Please review before confirming."
        dialogId="cancel-subscription"
        variant="danger"
        open={cancelOpen}
        locked={cancel.isPending}
        busy={cancel.isPending}
        busyLabel="Cancelling…"
        confirmLabel="Confirm cancellation"
        cancelLabel="Keep subscription"
        onConfirm={() => cancel.mutate()}
        onClose={() => { if (!cancel.isPending) setCancelOpen(false); }}
      >
        <Alert tone="danger" title="What happens when you cancel">
          <ul className="flex flex-col gap-1">
            <li>You will lose any remaining days from your current paid subscription period.</li>
            <li>Your access will continue for <strong>{data?.account.cancellation_grace_ends_at_label}</strong> (7 days from today) so you can renew or choose another plan.</li>
            <li>This action cannot be undone.</li>
          </ul>
        </Alert>
      </ConfirmModal>

      <ConfirmModal title="Thank you!" subtitle="Your subscription is active." dialogId="subscribe-thank-you" variant="celebration" open={thankYou !== null} onClose={() => setThankYou(null)} onConfirm={() => setThankYou(null)}>
        {thankYou ? (
          <Stack gap="3">
            <Text>Thanks for subscribing to <strong>{thankYou.planName || 'your plan'}</strong>. Your access is ready to use.</Text>
            <DescriptionList
              items={[
                { label: 'Plan', value: thankYou.planName },
                { label: 'Billing period', value: thankYou.periodLabel },
                ...(thankYou.totalLabel ? [{ label: 'Total paid', value: thankYou.totalLabel }] : []),
                ...(thankYou.endsAtLabel ? [{ label: 'Access until', value: thankYou.endsAtLabel }] : []),
              ]}
            />
            <Text tone="muted" size="sm">Demo checkout completed instantly. A real payment gateway can be connected later — your plan limits and renewal date are already applied.</Text>
          </Stack>
        ) : null}
      </ConfirmModal>

      <ConfirmModal title="Bonus days note" subtitle="Details for these bonus days." dialogId="validity-note" open={note !== null} onClose={() => setNote(null)} onConfirm={() => setNote(null)}>
        <Text preWrap>{note}</Text>
      </ConfirmModal>
    </Page>
  );
}

function Summary({ plan, months }: { plan: Plan; months: number }) {
  const period = periodOf(plan, months);
  return (
    <DescriptionList
      items={[
        { label: 'Plan', value: plan.name },
        ...(plan.desc ? [{ label: 'Description', value: plan.desc }] : []),
        { label: 'Billing period', value: periodLabel(months) },
        { label: 'Total due', value: period?.has_discount ? <><s>{period.base_total_label}</s> {period.discounted_total_label}</> : period?.base_total_label },
        ...(months === 12
          ? [{ label: 'Display rate', value: period?.has_discount ? <><s>{displayLabel(period, false)}</s> {displayLabel(period, true)} / month</> : `${displayLabel(period, false)} / month` }]
          : []),
        ...(plan.active_discount
          ? [{ label: 'Discount', value: <>{plan.active_discount.label}{!period?.has_discount ? ` (applies to ${plan.active_discount.periods_label || ''})` : ''}</> }]
          : []),
        { label: 'Max patients', value: `Up to ${Number(plan.max_patients || 0).toLocaleString()}` },
        { label: 'Storage', value: plan.max_storage_label },
      ]}
    />
  );
}
