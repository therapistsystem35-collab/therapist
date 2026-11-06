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
import { ErrorState } from '@/components/common/ErrorState';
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
import type { NumberedPageMeta } from '../../lib/api/types';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { t } from '@/lib/i18n/t';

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
  usePageMeta({ title: t('physio.subscription.subscription'), breadcrumbs: [{ url: null, label: t('physio.subscription.subscription') }] });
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
    queryFn: async () => (await api.get<{ data: { rows: HistoryRow[]; history_total: number; dates: { value: string; label: string }[]; meta: NumberedPageMeta } }>('/physio/subscription/history', { params: { page, order, date, record_type: recordType } })).data.data,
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
      toast({ title: t('physio.subscription.subscription_active'), body: t('physio.subscription.your_value_plan_is_now_active', { value: result.thank_you?.planName ?? 'plan' }), status: 'success' });
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.subscription });
      void queryClient.invalidateQueries({ queryKey: ['physio', 'subscription', 'history'] });
    },
    onError: (error) => toast({ title: t('physio.subscription.unable_to_complete_subscription'), body: axiosMessage(error), status: 'danger' }),
  });
  const cancel = useMutation({
    mutationFn: async () => (await api.post<{ data: { message: string } }>('/physio/subscription/cancel')).data.data,
    onSuccess: (result) => {
      setCancelOpen(false);
      toast({ title: t('physio.subscription.subscription_cancelled'), body: result.message, status: 'success' });
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.subscription });
      void queryClient.invalidateQueries({ queryKey: ['physio', 'subscription', 'history'] });
    },
    onError: (error) => toast({ title: t('physio.subscription.unable_to_cancel_subscription'), body: axiosMessage(error), status: 'danger' }),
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
    { key: 'plan', header: t('physio.subscription.plan'), render: (row) => <span title={row.plan_name.title || undefined}>{row.record_type === 'validity_days' ? t('physio.subscription.bonus_days') : row.plan_name.text}</span> },
    { key: 'duration', header: t('physio.subscription.duration') },
    { key: 'total_price', header: t('physio.subscription.total_price'), align: 'end' },
    { key: 'discount', header: t('physio.subscription.discount'), hideBelow: 'lg', render: (row) => <span title={row.discount.title || undefined}>{row.discount.text}</span> },
    { key: 'status', header: t('physio.subscription.status'), render: (row) => <Badge tone={statusTone(row.status_variant)}>{row.status_label}</Badge> },
    {
      key: 'date',
      header: t('physio.subscription.date'),
      render: (row) => (row.date_label ? (
        <span className="flex flex-col">
          <span>{row.date_label}</span>
          <Text as="span" tone="muted" size="label">{row.time_label}</Text>
        </span>
      ) : '—'),
    },
    {
      key: 'actions',
      header: <span className="sr-only">{t('physio.subscription.actions')}</span>,
      align: 'end',
      render: (row) => (row.record_type === 'validity_days' && row.has_notes ? (
        <Button variant="ghost" size="sm" type="button" aria-label={t('physio.subscription.view_bonus_days_note')} onClick={() => setNote(row.notes_full)}>{t('physio.subscription.note')}</Button>
      ) : null),
    },
  ];

  if (account.isError && data === undefined) {
    return (
      <Page>
        <PageHeader title={t('physio.subscription.subscription')} subtitle={t('physio.subscription.manage_your_plan_usage_and_billing_history')} />
        <ErrorState onRetry={() => void account.refetch()} retrying={account.isFetching} />
      </Page>
    );
  }

  return (
    <Page>
      <PageHeader
        title={t('physio.subscription.subscription')}
        subtitle={t('physio.subscription.manage_your_plan_usage_and_billing_history')}
        actions={
          data?.plans_purchase_enabled ? (
            <Button variant="secondary" type="button" onClick={() => setPlansOpen(true)}>{t('physio.subscription.change_plan')}</Button>
          ) : (
            <Text tone="muted">{t('physio.subscription.plan_changes_are_unavailable_right_now')}</Text>
          )
        }
      />
      {data?.whish_flash ? (
        <Alert tone={data.whish_flash.type === 'error' ? 'danger' : 'success'}>{data.whish_flash.message}</Alert>
      ) : null}

      <Tabs
        label={t('physio.subscription.subscription_sections')}
        value={tab}
        onChange={(id) => setTab(id as 'plan' | 'history')}
        tabs={[{ id: 'plan', label: t('physio.subscription.plan') }, { id: 'history', label: t('physio.subscription.subscription_history') }]}
      >
        {tab === 'plan' && data ? (
          <Stack gap="6">
            {current ? (
              <Card
                title={current.plan_name}
                subtitle={current.duration_months === 12 ? current.supporting_price_label : (current.duration_months ?? 0) > 0 ? t('physio.subscription.billed_monthly') : undefined}
                actions={data.account.can_cancel_subscription ? (
                  <DropdownMenu
                    label={t('physio.subscription.manage_subscription')}
                    trigger={<Button variant="secondary" type="button" icon={<ChevronDownIcon aria-hidden="true" />}>{t('physio.subscription.manage')}</Button>}
                  >
                    <DropdownMenuItem tone="danger" onSelect={() => setCancelOpen(true)}>{t('physio.subscription.cancel_subscription')}</DropdownMenuItem>
                  </DropdownMenu>
                ) : undefined}
              >
                <Stack gap="4">
                  <Cluster>
                    <Badge tone={data.account.has_active_subscription && !data.account.is_cancelled_grace_period ? 'success' : data.account.is_cancelled_grace_period ? 'warning' : 'danger'}>{accountStatus}</Badge>
                    <Text weight="semibold">{current.display_price_label} <Text as="span" tone="muted" weight="regular">{t('physio.subscription.month')}</Text></Text>
                  </Cluster>
                  <DescriptionList
                    columns={2}
                    items={[
                      { label: t('physio.subscription.access_until'), value: data.account.subscription_ends_at_label ?? '—' },
                      ...(data.account.has_active_subscription && days !== null
                        ? [{ label: t('physio.subscription.time_left'), value: days === 0 ? 'Ends today' : `${days.toLocaleString('en-US')} ${days === 1 ? 'day' : 'days'}` }]
                        : []),
                    ]}
                  />
                  {data.account.has_active_subscription && days !== null ? <Meter value={termUsed} label={t('physio.subscription.subscription_term_used')} /> : null}
                  {data.account.is_cancelled_grace_period ? (
                    <Alert tone="warning">{t('physio.subscription.your_plan_was_cancelled_access_continues')}</Alert>
                  ) : null}
                </Stack>
              </Card>
            ) : (
              <EmptyState
                title={t('physio.subscription.no_active_plan')}
                description={data.plans_purchase_enabled ? t('physio.subscription.choose_a_plan_to_unlock_full_account_access') : t('physio.subscription.plan_changes_are_unavailable_right_now_please_check')}
                icon={LayersIcon}
                action={data.plans_purchase_enabled ? <Button variant="primary" type="button" onClick={() => setPlansOpen(true)}>{t('physio.subscription.choose_a_plan')}</Button> : undefined}
              />
            )}

            <Stack gap="3">
              <div>
                <Text as="h2" size="base" weight="semibold">{t('physio.subscription.usage')}</Text>
                <Text tone="muted" size="sm">{t('physio.subscription.your_current_plan_capacity_at_a_glance')}</Text>
              </div>
              <Grid>
                <Card title={t('physio.subscription.patients')} subtitle={patients?.summary_label}>
                  <Stack gap="2">
                    {patients?.is_unlimited ? (
                      <Text tone="muted" size="sm">{t('physio.subscription.no_patient_limit_on_your_account')}</Text>
                    ) : patients?.percent !== null && patients ? (
                      <>
                        <Meter value={meter(patients.used ?? 0, patients.percent)} label={t('physio.subscription.patient_capacity_used')} />
                        <Text tone="muted" size="sm">{(data.patient_capacity.extra ?? 0) > 0 && data.patient_capacity.base !== null ? t('physio.subscription.base_plan_extra_extra', { base: data.patient_capacity.base.toLocaleString('en-US'), extra: data.patient_capacity.extra.toLocaleString('en-US') }) : t('physio.subscription.percent_of_your_patient_limit', { percent: patients.percent })}</Text>
                      </>
                    ) : (
                      <Text tone="muted" size="sm">{patients?.used_label}{t('physio.subscription.patients_on_your_account')}</Text>
                    )}
                    <Text size="sm"><strong>{newPatients.toLocaleString('en-US')}</strong>{t('physio.subscription.new')}{newPatients === 1 ? 'patient' : 'patients'}{t('physio.subscription.in_the_last_30_days')}</Text>
                  </Stack>
                </Card>
                <Card title={t('physio.subscription.storage')} subtitle={storage?.summary_label}>
                  <Stack gap="2">
                    {storage?.is_unlimited ? (
                      <Text tone="muted" size="sm">{t('physio.subscription.no_storage_limit_on_your_account')}</Text>
                    ) : storage?.percent !== null && storage ? (
                      <>
                        <Meter value={meter(storage.used_bytes ?? 0, storage.percent)} label={t('physio.subscription.storage_capacity_used')} />
                        <Text tone="muted" size="sm">{storage.percent}{t('physio.subscription.of_your_storage_limit')}</Text>
                      </>
                    ) : (
                      <Text tone="muted" size="sm">{storage?.used_label}{t('physio.subscription.used')}</Text>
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
              <Text as="h2" size="base" weight="semibold">{t('physio.subscription.subscription_history')}</Text>
              <Text tone="muted" size="sm">{t('physio.subscription.past_subscriptions_and_bonus_days_recorded')}</Text>
            </div>
            {(history.data?.history_total ?? 0) >= 10 ? (
              <Toolbar
                filters={
                  <>
                    <FilterSelect label={t('physio.subscription.show')} value={recordType} onChange={(value) => { setRecordType(value); setPage(1); }} options={[{ value: 'all', label: t('physio.subscription.all_records') }, { value: 'subscriptions', label: t('physio.subscription.subscriptions_only') }, { value: 'validity_days', label: t('physio.subscription.bonus_days_only') }]} />
                    <FilterSelect label={t('physio.subscription.order')} value={order} onChange={(value) => { setOrder(value); setPage(1); }} options={[{ value: 'newest', label: t('physio.subscription.newest_first') }, { value: 'oldest', label: t('physio.subscription.oldest_first') }]} />
                    <FilterSelect label={t('physio.subscription.date')} value={date} onChange={(value) => { setDate(value); setPage(1); }} options={[{ value: 'all', label: t('physio.subscription.all_dates') }, ...(history.data?.dates ?? [])]} />
                  </>
                }
                actions={<Button variant="ghost" type="button" onClick={() => { setOrder('newest'); setDate('all'); setRecordType('all'); setPage(1); }}>{t('physio.subscription.clear_filters')}</Button>}
              />
            ) : null}
            {history.isError && history.data === undefined ? (
              <ErrorState size="compact" onRetry={() => void history.refetch()} retrying={history.isFetching} />
            ) : (history.data?.rows.length ?? 0) === 0 && !history.isLoading ? (
              (history.data?.history_total ?? 0) === 0
                ? <EmptyState title={t('physio.subscription.no_subscription_history_yet')} description={t('physio.subscription.your_plan_changes_renewals_and_bonus_days')} icon={LayersIcon} />
                : <EmptyState title={t('physio.subscription.no_records_match')} description={t('physio.subscription.try_adjusting_or_clearing_your_filters')} icon={SearchIcon} />
            ) : (
              <DataTable
                columns={historyColumns}
                rows={history.data?.rows ?? []}
                loading={history.isFetching}
                rowKey={(row) => `${row.record_type}-${row.id}`}
              />
            )}
            {history.data && history.data.meta.last_page > 1 ? (
              <Pagination variant="numbered" total={history.data.meta.total} perPage={history.data.meta.per_page} currentPage={history.data.meta.current_page} lastPage={history.data.meta.last_page} onPage={setPage} label={t('physio.subscription.records')} />
            ) : null}
          </Stack>
        ) : null}
      </Tabs>

      <FormModal title={t('physio.subscription.change_plan')} subtitle={t('physio.subscription.choose_a_billing_period_then_select_a_plan')} dialogId="change-plan" size="wide" open={plansOpen} onClose={() => setPlansOpen(false)}>
        {data?.subscribe_locked ? (
          <Alert tone="warning" title={t('physio.subscription.renewal_locked')}>
            <Stack gap="2">
              <span>{data.subscribe_locked_message}</span>
              <div>
                <Button variant="secondary" type="button" onClick={() => { setPlansOpen(false); setCancelOpen(true); }}>{t('physio.subscription.cancel_subscription_to_change_plan')}</Button>
              </div>
            </Stack>
          </Alert>
        ) : null}
        <SegmentedControl
          label={t('physio.subscription.billing_period')}
          value={String(months)}
          onChange={(value) => setMonths(Number(value))}
          options={(data?.periods ?? [1, 12]).map((value) => ({
            value: String(value),
            label: value === 12 && (data?.maximum_yearly_saving ?? 0) > 0 ? t('physio.subscription.yearly_save_maximum_yearly_saving', { maximum_yearly_saving: data?.maximum_yearly_saving ?? 0 }) : value === 1 ? t('physio.subscription.monthly') : t('physio.subscription.yearly'),
          }))}
        />
        {(data?.plans.length ?? 0) === 0 ? (
          <EmptyState title={t('physio.subscription.no_plans_available')} description={t('physio.subscription.paid_subscription_plans_will_appear_here')} icon={LayersIcon} />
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
                      {displayLabel(period, !!period.has_discount)} <Text as="span" tone="muted" size="sm" weight="regular">{t('physio.subscription.month')}</Text>
                    </>
                  ) : 'Not offered'}
                  priceNote={period?.available ? (
                    <>
                      <span>{billingSummary(period, months)}</span>
                      {period.has_discount ? <span>{discountPill(period)}</span> : null}
                    </>
                  ) : <span>{t('physio.subscription.this_plan_is_not_available_for')}{periodLabel(months)}.</span>}
                  features={plan.features.map((feature) => ({ label: feature.text, included: feature.tone !== 'unavailable' }))}
                  action={period?.available ? (
                    <Button variant={currentPlan ? 'secondary' : 'primary'} type="button" disabled={data.subscribe_locked || currentPlan} onClick={() => { if (!data.subscribe_locked && !currentPlan) { setPlansOpen(false); setPending(plan); } }}>
                      {currentPlan ? t('physio.subscription.your_current_plan_2') : t('physio.subscription.switch_to_name', { name: plan.name })}
                    </Button>
                  ) : undefined}
                />
              );
            })}
          </div>
        )}
        <Text tone="muted" size="sm">{t('physio.subscription.running_a_clinic')}<InlineLink href={data?.contact_url ?? '#'}>{t('physio.subscription.contact_us_for_a_custom_setup')}</InlineLink></Text>
      </FormModal>

      <FormModal
        title={t('physio.subscription.confirm_subscription')}
        subtitle={t('physio.subscription.review_your_plan_before_continuing')}
        dialogId="subscribe"
        open={pending !== null}
        locked={subscribe.isPending}
        busy={subscribe.isPending}
        busyLabel={t('physio.subscription.processing')}
        submitLabel={t('physio.subscription.confirm_subscribe')}
        cancelLabel={t('physio.subscription.cancel')}
        onSubmit={() => { if (pending) subscribe.mutate(pending); }}
        onClose={() => { if (!subscribe.isPending) setPending(null); }}
      >
        {pending && data ? (
          <>
            <Summary plan={pending} months={months} />
            <Alert tone="neutral" title={t('physio.subscription.before_you_confirm')}>
              <ul className="flex flex-col gap-1">
                {data.account.has_active_subscription ? (
                  <>
                    <li>{t('physio.subscription.your_current_plan')}<strong>{data.account.current_plan_name ?? t('physio.subscription.your_current_plan_3')}</strong>{t('physio.subscription.will_be')}<strong>{t('physio.subscription.cancelled_immediately')}</strong>{t('physio.subscription.when_you_confirm')}</li>
                    <li>{t('physio.subscription.any_remaining_time_on_your_current')}<strong>{t('physio.subscription.will_not_carry_over')}</strong>.</li>
                    <li>{t('physio.subscription.your_new')}<strong>{pending.name}</strong>{t('physio.subscription.plan_starts_today_access_continues_until')}<strong>{newAccessEnds(months)}</strong>.</li>
                    <li>{t('physio.subscription.patient_and_storage_limits_will_update_to')}</li>
                  </>
                ) : (
                  <>
                    <li>{t('physio.subscription.your_new_plan_starts_today_and_runs_for')}<strong>{periodLabel(months)}</strong>.</li>
                    <li>{t('physio.subscription.access_continues_until')}<strong>{newAccessEnds(months)}</strong>.</li>
                    <li>{t('physio.subscription.your_patient_and_storage_limits_will_be_set')}</li>
                  </>
                )}
                <li>{t('physio.subscription.demo_checkout_completes_instantly_no_card')}</li>
              </ul>
            </Alert>
          </>
        ) : null}
      </FormModal>

      <ConfirmModal
        title={t('physio.subscription.cancel_subscription')}
        subtitle={t('physio.subscription.please_review_before_confirming')}
        dialogId="cancel-subscription"
        variant="danger"
        open={cancelOpen}
        locked={cancel.isPending}
        busy={cancel.isPending}
        busyLabel={t('physio.subscription.cancelling')}
        confirmLabel={t('physio.subscription.confirm_cancellation')}
        cancelLabel={t('physio.subscription.keep_subscription')}
        onConfirm={() => cancel.mutate()}
        onClose={() => { if (!cancel.isPending) setCancelOpen(false); }}
      >
        <Alert tone="danger" title={t('physio.subscription.what_happens_when_you_cancel')}>
          <ul className="flex flex-col gap-1">
            <li>{t('physio.subscription.you_will_lose_any_remaining_days_from_your')}</li>
            <li>{t('physio.subscription.your_access_will_continue_for')}<strong>{data?.account.cancellation_grace_ends_at_label}</strong>{t('physio.subscription.n7_days_from_today_so_you_can_renew_or_choose')}</li>
            <li>{t('physio.subscription.this_action_cannot_be_undone')}</li>
          </ul>
        </Alert>
      </ConfirmModal>

      <ConfirmModal title={t('physio.subscription.thank_you')} subtitle={t('physio.subscription.your_subscription_is_active')} dialogId="subscribe-thank-you" variant="celebration" open={thankYou !== null} onClose={() => setThankYou(null)} onConfirm={() => setThankYou(null)}>
        {thankYou ? (
          <Stack gap="3">
            <Text>{t('physio.subscription.thanks_for_subscribing_to')}<strong>{thankYou.planName || t('physio.subscription.your_plan')}</strong>{t('physio.subscription.your_access_is_ready_to_use')}</Text>
            <DescriptionList
              items={[
                { label: t('physio.subscription.plan'), value: thankYou.planName },
                { label: t('physio.subscription.billing_period'), value: thankYou.periodLabel },
                ...(thankYou.totalLabel ? [{ label: t('physio.subscription.total_paid'), value: thankYou.totalLabel }] : []),
                ...(thankYou.endsAtLabel ? [{ label: t('physio.subscription.access_until'), value: thankYou.endsAtLabel }] : []),
              ]}
            />
            <Text tone="muted" size="sm">{t('physio.subscription.demo_checkout_completed_instantly_a_real')}</Text>
          </Stack>
        ) : null}
      </ConfirmModal>

      <ConfirmModal title={t('physio.subscription.bonus_days_note')} subtitle={t('physio.subscription.details_for_these_bonus_days')} dialogId="validity-note" open={note !== null} onClose={() => setNote(null)} onConfirm={() => setNote(null)}>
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
        { label: t('physio.subscription.plan'), value: plan.name },
        ...(plan.desc ? [{ label: t('physio.subscription.description'), value: plan.desc }] : []),
        { label: t('physio.subscription.billing_period'), value: periodLabel(months) },
        { label: t('physio.subscription.total_due'), value: period?.has_discount ? <><s>{period.base_total_label}</s> {period.discounted_total_label}</> : period?.base_total_label },
        ...(months === 12
          ? [{ label: t('physio.subscription.display_rate'), value: period?.has_discount ? <><s>{displayLabel(period, false)}</s> {displayLabel(period, true)}{t('physio.subscription.month_2')}</> : `${displayLabel(period, false)} / month` }]
          : []),
        ...(plan.active_discount
          ? [{ label: t('physio.subscription.discount'), value: <>{plan.active_discount.label}{!period?.has_discount ? t('physio.subscription.applies_to_value', { value: plan.active_discount.periods_label || '' }) : ''}</> }]
          : []),
        { label: t('physio.subscription.max_patients'), value: `Up to ${Number(plan.max_patients || 0).toLocaleString()}` },
        { label: t('physio.subscription.storage'), value: plan.max_storage_label },
      ]}
    />
  );
}
