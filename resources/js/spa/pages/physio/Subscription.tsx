import { useMemo, useState } from 'react';
import { useSearchParams } from 'react-router-dom';
import { Alert } from '@/components/common/Alert';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button, ButtonAnchor } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { DropdownMenu, DropdownMenuItem } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { FilterBar } from '@/components/common/FilterBar';
import { FilterSelect } from '@/components/common/FilterSelect';
import { InlineLink } from '@/components/common/InlineLink';
import { LabelledRowCard } from '@/components/common/LabelledRowCard';
import { Meter } from '@/components/common/Meter';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { PlanBanner } from '@/components/common/PlanBanner';
import { PricingCard } from '@/components/common/PricingCard';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Text } from '@/components/common/Text';
import { ChevronDownIcon, LayersIcon, SearchIcon } from '@/components/common/icons';
import { Grid, Stack } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import {
  isRefusal,
  paymentInProgress,
  useCancelSubscription,
  useSubscribeToPlan,
  useSubscriptionHistory,
  useSubscriptionOverview,
  type PaymentInProgress,
  type PlanPeriod as Period,
  type SubscriptionHistoryRow,
  type SubscriptionOverview,
  type SubscriptionPlan as Plan,
  type ThankYou,
} from '@/lib/api/physio/subscription';
import { formatClockLabel, formatDay, formatServerDay } from '@/lib/dates/format';
import { formatNumber } from '@/lib/format';
import { Ltr, ltrText } from '@/components/common/Ltr';
import { useLocale } from '@/lib/i18n/I18nProvider';
import type { Locale } from '@/lib/i18n/translator';
import { t, tChoice } from '@/lib/i18n/t';
import { usePageMeta } from '../../lib/shell/pageMeta';

function periodOf(plan: Plan | null, months: number): Period | null {
  return plan?.periods?.[String(months)] ?? null;
}

function periodLabel(months: number): string {
  return tChoice('physio.subscription.period_months', months);
}

function displayLabel(period: Period | null, discounted: boolean): string {
  if (!period) return '';
  return discounted ? (period.discounted_display_label || period.discounted_total_label || '') : (period.base_display_label || period.base_total_label || '');
}

function billingSummary(period: Period | null, months: number): string {
  if (!period) return '';
  return months === 12 ? t('physio.subscription.billed_yearly_total', { total: ltrText(period.discounted_total_label || period.base_total_label || '') }) : t('physio.subscription.billed_monthly');
}

function discountPill(period: Period | null, locale: Locale): string {
  const discount = period?.discount;
  if (!discount) return '';
  const expiry = discount.expiry_date ? t('physio.subscription.discount_until', { date: formatDay(discount.expiry_date, locale) ?? discount.expiry_label }) : '';
  return [discount.label || '', expiry].filter(Boolean).join(' ');
}

const isAhead = (iso: string | null): boolean => iso !== null && Date.parse(iso) > Date.now();

/** The day of an ISO date in the zone it was written in (the server's). */
function isoDay(iso: string | undefined, locale: Locale): string {
  const ymd = (iso ?? '').slice(0, 10);
  return formatDay(ymd, locale) ?? ymd;
}

const HISTORY_STATUS_KEYS: Record<string, string> = {
  success: 'physio.subscription.status_active',
  danger: 'physio.subscription.status_cancelled',
  gray: 'physio.subscription.status_expired',
  info: 'physio.subscription.status_granted',
};

/** The history status in the page language: the server label is English, so it only backs up an unknown variant. */
function historyStatusLabel(row: SubscriptionHistoryRow): string {
  const key = HISTORY_STATUS_KEYS[row.status_variant];
  return key ? t(key) : row.status_label;
}

type TabId = 'plan' | 'history';

/** The `Y-m-d` day of a history `created_at` (`Y-m-d H:i`, or `—`), null when it has none. */
function dayOf(createdAt: string | null | undefined): string | null {
  return /^\d{4}-\d{2}-\d{2}/.test(createdAt ?? '') ? (createdAt as string).slice(0, 10) : null;
}

export function SubscriptionPage() {
  usePageMeta({ title: t('physio.subscription.subscription'), breadcrumbs: [{ url: null, label: t('physio.subscription.subscription') }] });
  const { locale, dir } = useLocale();
  const [params, setParams] = useSearchParams();
  const tab: TabId = params.get('tab') === 'history' ? 'history' : 'plan';
  const setTab = (id: TabId) => setParams((current) => { const next = new URLSearchParams(current); next.set('tab', id); return next; }, { replace: true });
  const [months, setMonths] = useState(1);
  const [plansOpen, setPlansOpen] = useState(false);
  const [pending, setPending] = useState<{ plan: Plan; months: number } | null>(null);
  const [openPayment, setOpenPayment] = useState<PaymentInProgress | null>(null);
  const [flash, setFlash] = useState<SubscriptionOverview['whish_flash']>(null);
  const [cancelOpen, setCancelOpen] = useState(false);
  const [thankYou, setThankYou] = useState<ThankYou | null>(null);
  const [order, setOrder] = useState('newest');
  const [date, setDate] = useState('all');
  const [recordType, setRecordType] = useState('all');
  const [page, setPage] = useState(1);
  const [note, setNote] = useState<string | null>(null);

  const account = useSubscriptionOverview();
  const history = useSubscriptionHistory({ page, order, date, recordType }, tab === 'history');

  const data = account.data;
  const subscribe = useSubscribeToPlan();
  const cancel = useCancelSubscription();

  // The server sends the Whish result once: keep it when a later read of the account answers null.
  if (data?.whish_flash && data.whish_flash !== flash) setFlash(data.whish_flash);

  const current = data?.account.current_plan ?? null;
  const days = data?.account.days_remaining ?? null;
  const termDays = Math.max(1, (current?.duration_months ?? 0) * 30);
  const termUsed = days !== null ? Math.max(0, Math.min(100, Math.round((((termDays - Math.min(termDays, days)) / termDays) * 100) * 10) / 10)) : 100;
  const patients = data?.usage.patients;
  const storage = data?.usage.storage;
  const newPatients = useMemo(() => (data?.trends.patients.values ?? []).reduce((sum, value) => sum + Number(value || 0), 0), [data]);
  const meter = (used: number, percent: number | null) => (used > 0 && percent !== null ? Math.max(2, percent) : (percent ?? 0));

  const statusTone = (variant: string): BadgeTone => (variant === 'success' || variant === 'danger' || variant === 'info' ? variant : 'neutral');
  const contactOnly = data?.checkout_mode === 'contact';
  const contactAction = data ? <ButtonAnchor href={data.contact_url}>{t('physio.subscription.contact_us')}</ButtonAnchor> : null;
  const ownPlan = data?.plans.find((plan) => plan.is_current) ?? null;
  // Renew keeps the running billing period, or takes the first one the plan still offers.
  const renewMonths = ownPlan ? [current?.duration_months ?? 1, ...(data?.periods ?? [])].find((value) => periodOf(ownPlan, value)?.available) : undefined;
  const opensAt = data?.account.renewal_opens_at_label;
  const opensOn = data?.subscribe_locked && !contactOnly && opensAt ? t('physio.subscription.renewal_opens_on', { date: formatServerDay(opensAt, locale), time: formatClockLabel(data.account.renewal_opens_at_time_label ?? '', locale) }) : null;
  const startCheckout = (plan: Plan, period: number) => {
    setOpenPayment(null);
    setPlansOpen(false);
    setPending({ plan, months: period });
  };
  const renewAction = contactOnly ? contactAction : ownPlan && renewMonths !== undefined ? (
    <Button touch variant="primary" type="button" disabled={data?.subscribe_locked} onClick={() => startCheckout(ownPlan, renewMonths)}>{t('physio.subscription.renew')}</Button>
  ) : null;
  const accountStatus = data?.account.is_cancelled_grace_period ? t('physio.subscription.status_cancelled') : data?.account.has_active_subscription ? t('physio.subscription.status_current_plan') : t('physio.subscription.status_expired');
  const planCell = (row: SubscriptionHistoryRow) => <span title={row.plan_name.title || undefined}>{row.record_type === 'validity_days' ? t('physio.subscription.bonus_days') : row.plan_name.text}</span>;
  const discountCell = (row: SubscriptionHistoryRow) => <span title={row.discount.title || undefined}>{row.discount.text}</span>;
  const statusCell = (row: SubscriptionHistoryRow) => <Badge tone={statusTone(row.status_variant)}>{historyStatusLabel(row)}</Badge>;
  const dateCell = (row: SubscriptionHistoryRow) => (row.date_label ? (
    <span className="flex flex-col">
      <span>{formatServerDay(row.date_label, locale, dayOf(row.created_at))}</span>
      <Text as="span" tone="muted" size="label">{row.time_label ? formatClockLabel(row.time_label, locale) : null}</Text>
    </span>
  ) : '—');
  const actionsCell = (row: SubscriptionHistoryRow) => (row.record_type === 'validity_days' && row.has_notes ? (
    <Button touch variant="ghost" size="sm" type="button" aria-label={t('physio.subscription.view_bonus_days_note')} onClick={() => setNote(row.notes_full)}>{t('kit.view')}</Button>
  ) : row.receipt_url ? (
    <ButtonAnchor variant="ghost" size="sm" href={row.receipt_url} download>{t('physio.subscription.receipt')}</ButtonAnchor>
  ) : null);
  const historyColumns: DataTableColumn<SubscriptionHistoryRow>[] = [
    { key: 'plan', header: t('physio.subscription.plan'), render: planCell },
    { key: 'duration', header: t('physio.subscription.duration'), render: (row) => <Ltr>{row.duration}</Ltr> },
    { key: 'total_price', header: t('physio.subscription.total_price'), align: 'end' },
    { key: 'discount', header: t('physio.subscription.discount'), hideBelow: 'lg', render: discountCell },
    { key: 'status', header: t('physio.subscription.status'), render: statusCell },
    {
      key: 'date',
      header: t('physio.subscription.date'),
      render: dateCell,
    },
    {
      key: 'actions',
      header: <span className="sr-only">{t('physio.subscription.actions')}</span>,
      align: 'end',
      render: actionsCell,
    },
  ];

  const tabToggle = (
    <SegmentedControl
      label={t('physio.subscription.subscription_sections')}
      value={tab}
      onChange={(id) => setTab(id as TabId)}
      options={[
        { value: 'plan', label: t('physio.subscription.plan') },
        { value: 'history', label: t('physio.subscription.subscription_history') },
      ]}
    />
  );
  const planAction = data === undefined ? null : data.plans_purchase_enabled ? (
    <Button touch variant="primary" type="button" onClick={() => setPlansOpen(true)}>{t('physio.subscription.change_plan')}</Button>
  ) : (
    <Text tone="muted">{t('physio.subscription.plan_changes_are_unavailable_right_now')}</Text>
  );

  if (account.isError && data === undefined) {
    return (
      <Page>
        <PageHeader title={t('physio.subscription.subscription')} actions={tabToggle} />
        <ErrorState onRetry={() => void account.refetch()} retrying={account.isFetching} />
      </Page>
    );
  }

  return (
    <Page>
      <PageHeader
        title={t('physio.subscription.subscription')}
        actions={(
          <>
            {tabToggle}
            {planAction}
          </>
        )}
      />
      {flash ? (
        <Alert tone={flash.type === 'error' ? 'danger' : 'success'}>{flash.message}</Alert>
      ) : null}
      {openPayment ? (
        <Alert tone="warning">
          <Stack gap="2">
            <span>{openPayment.message}</span>
            <div>
              <ButtonAnchor href={openPayment.collectUrl}>{t('physio.subscription.continue_payment')}</ButtonAnchor>
            </div>
          </Stack>
        </Alert>
      ) : null}

      <div dir={dir}>
        {tab === 'plan' && data === undefined ? <PageSkeleton variant="detail" /> : null}
        {tab === 'plan' && data ? (
          <Stack gap="6">
            {current ? (
              <PlanBanner
                title={current.plan_name}
                subtitle={current.duration_months === 12 ? t('physio.subscription.billed_annually_total', { total: ltrText(current.total_price_label ?? '') }) : (current.duration_months ?? 0) > 0 ? t('physio.subscription.billed_monthly') : undefined}
                status={<Badge tone={data.account.is_cancelled_grace_period ? 'danger' : data.account.has_active_subscription ? 'success' : 'neutral'}>{accountStatus}</Badge>}
                price={<Ltr>{current.display_price_label}</Ltr>}
                priceNote={t('physio.subscription.month')}
                details={[
                  { label: t('physio.subscription.access_until'), value: formatServerDay(data.account.subscription_ends_at_label, locale, dayOf(data.account.subscription_ends_at)) || '—' },
                  ...(data.account.has_active_subscription && days !== null
                    ? [{ label: t('physio.subscription.time_left'), value: tChoice('physio.subscription.days_left', days, { count: formatNumber(days) }) }]
                    : []),
                ]}
                meterValue={data.account.has_active_subscription && days !== null ? termUsed : undefined}
                meterLabel={data.account.has_active_subscription && days !== null ? t('physio.subscription.subscription_term_used') : undefined}
                alert={data.account.is_cancelled_grace_period || opensOn ? (
                  <Stack gap="2">
                    {data.account.is_cancelled_grace_period ? <Alert tone="warning">{t('physio.subscription.your_plan_was_cancelled_access_continues')}</Alert> : null}
                    {opensOn ? <Alert tone="neutral">{opensOn}</Alert> : null}
                  </Stack>
                ) : undefined}
                actions={renewAction || data.account.can_cancel_subscription ? (
                  <div className="flex flex-wrap items-center justify-end gap-2">
                    {renewAction}
                    {data.account.can_cancel_subscription ? (
                      <DropdownMenu
                        label={t('physio.subscription.manage_subscription')}
                        trigger={<Button touch variant="secondary" type="button" icon={<ChevronDownIcon aria-hidden="true" />}>{t('physio.subscription.manage')}</Button>}
                      >
                        <DropdownMenuItem tone="danger" onSelect={() => setCancelOpen(true)}>{t('physio.subscription.cancel_subscription')}</DropdownMenuItem>
                      </DropdownMenu>
                    ) : null}
                  </div>
                ) : undefined}
              />
            ) : (
              <EmptyState
                title={data.account.admin_granted ? t('physio.subscription.days_granted_by_admin') : t('physio.subscription.no_active_plan')}
                description={data.account.admin_granted
                  ? t('physio.subscription.days_granted_by_admin_body', { date: formatServerDay(data.account.subscription_ends_at_label, locale, dayOf(data.account.subscription_ends_at)) || '—' })
                  : data.plans_purchase_enabled ? t('physio.subscription.choose_a_plan_to_unlock_full_account_access') : t('physio.subscription.plan_changes_are_unavailable_right_now_please_check')}
                icon={LayersIcon}
                action={contactOnly ? contactAction : data.plans_purchase_enabled ? <Button touch variant="primary" type="button" onClick={() => setPlansOpen(true)}>{t('physio.subscription.choose_a_plan')}</Button> : undefined}
              />
            )}

            <Stack gap="3">
              <div>
                <Text as="h2" size="base" weight="semibold">{t('physio.subscription.usage')}</Text>
                <Text tone="muted" size="sm">{t('physio.subscription.your_current_plan_capacity_at_a_glance')}</Text>
              </div>
              <Grid>
                <Card title={t('physio.subscription.patients')} subtitle={patients?.summary_label ? <Ltr>{patients.summary_label}</Ltr> : undefined}>
                  <Stack gap="2">
                    {patients?.is_unlimited ? (
                      <Text tone="muted" size="sm">{t('physio.subscription.no_patient_limit_on_your_account')}</Text>
                    ) : patients?.percent !== null && patients ? (
                      <>
                        <Meter value={meter(patients.used ?? 0, patients.percent)} label={t('physio.subscription.patient_capacity_used')} />
                        <Text tone="muted" size="sm">{(data.patient_capacity.extra ?? 0) > 0 && data.patient_capacity.base !== null ? t('physio.subscription.base_plan_extra_extra', { base: formatNumber(data.patient_capacity.base), extra: formatNumber(data.patient_capacity.extra) }) : t('physio.subscription.percent_of_your_patient_limit', { percent: patients.percent })}</Text>
                      </>
                    ) : (
                      <Text tone="muted" size="sm">{tChoice('physio.subscription.patients_on_account', patients?.used ?? 0, { count: patients?.used_label ?? '0' })}</Text>
                    )}
                    <Text size="sm">{tChoice('physio.subscription.new_patients_last_30_days', newPatients, { count: formatNumber(newPatients) })}</Text>
                  </Stack>
                </Card>
                <Card title={t('physio.subscription.storage')} subtitle={storage?.summary_label ? <Ltr>{storage.summary_label}</Ltr> : undefined}>
                  <Stack gap="2">
                    {storage?.is_unlimited ? (
                      <Text tone="muted" size="sm">{t('physio.subscription.no_storage_limit_on_your_account')}</Text>
                    ) : storage?.percent !== null && storage ? (
                      <>
                        <Meter value={meter(storage.used_bytes ?? 0, storage.percent)} label={t('physio.subscription.storage_capacity_used')} />
                        <Text tone="muted" size="sm">{t('physio.subscription.percent_of_your_storage_limit', { percent: storage.percent })}</Text>
                      </>
                    ) : (
                      <Text tone="muted" size="sm">{t('physio.subscription.storage_used_sentence', { used: ltrText(storage?.used_label ?? '') })}</Text>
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
              <FilterBar
                filters={
                  <>
                    <FilterSelect label={t('physio.subscription.show')} value={recordType} onChange={(value) => { setRecordType(value); setPage(1); }} options={[{ value: 'all', label: t('physio.subscription.all_records') }, { value: 'subscriptions', label: t('physio.subscription.subscriptions_only') }, { value: 'validity_days', label: t('physio.subscription.bonus_days_only') }]} />
                    <FilterSelect label={t('physio.subscription.order')} value={order} onChange={(value) => { setOrder(value); setPage(1); }} options={[{ value: 'newest', label: t('physio.subscription.newest_first') }, { value: 'oldest', label: t('physio.subscription.oldest_first') }]} />
                    <FilterSelect label={t('physio.subscription.date')} value={date} onChange={(value) => { setDate(value); setPage(1); }} options={[{ value: 'all', label: t('physio.subscription.all_dates') }, ...(history.data?.dates ?? [])]} />
                  </>
                }
                active={order !== 'newest' || date !== 'all' || recordType !== 'all'}
                onClear={() => { setOrder('newest'); setDate('all'); setRecordType('all'); setPage(1); }}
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
                loading={history.isPending}
                refetching={history.isFetching && !history.isPending}
                rowKey={(row) => `${row.record_type}-${row.id}`}
                mobileBelow="lg"
                mobile={(row) => (
                  <LabelledRowCard
                    fields={[
                      { label: t('physio.subscription.plan'), value: planCell(row) },
                      { label: t('physio.subscription.duration'), value: <Ltr>{row.duration}</Ltr> },
                      { label: t('physio.subscription.total_price'), value: row.total_price },
                      { label: t('physio.subscription.discount'), value: discountCell(row) },
                      { label: t('physio.subscription.status'), value: statusCell(row) },
                      { label: t('physio.subscription.date'), value: dateCell(row) },
                    ]}
                    actions={actionsCell(row) ?? undefined}
                  />
                )}
                pagination={history.data && history.data.meta.last_page > 1 ? { page: history.data.meta.current_page, lastPage: history.data.meta.last_page, onPage: setPage } : undefined}
              />
            )}
          </Stack>
        ) : null}
      </div>

      <FormModal title={t('physio.subscription.change_plan')} subtitle={t('physio.subscription.choose_a_billing_period_then_select_a_plan')} dialogId="change-plan" size="lg" open={plansOpen} onClose={() => setPlansOpen(false)}>
        {contactOnly ? (
          <Alert tone="neutral">{t('physio.subscription.online_payment_unavailable')}</Alert>
        ) : data?.subscribe_locked ? (
          <Alert tone="warning" title={t('physio.subscription.renewal_locked')}>{opensOn ?? data.subscribe_locked_message}</Alert>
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
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2" aria-live="polite">
            {data?.plans.map((plan) => {
              const period = periodOf(plan, months);
              return (
                <PricingCard
                  key={plan.id}
                  name={plan.name}
                  current={plan.is_current}
                  badge={plan.tier === 'basic' ? t('physio.subscription.recommended') : undefined}
                  price={period?.available ? (
                    <>
                      {period.has_discount ? <><s>{displayLabel(period, false)}</s>{' '}</> : null}
                      {displayLabel(period, !!period.has_discount)} <Text as="span" tone="muted" size="sm" weight="regular">{t('physio.subscription.month')}</Text>
                    </>
                  ) : t('physio.subscription.not_offered')}
                  priceNote={period?.available ? (
                    <>
                      <span>{billingSummary(period, months)}</span>
                      {period.has_discount ? <span>{discountPill(period, locale)}</span> : null}
                    </>
                  ) : <span>{t('physio.subscription.plan_not_available_for_period', { period: periodLabel(months) })}</span>}
                  features={plan.features.map((feature) => ({ label: feature.text, included: feature.tone !== 'unavailable' }))}
                  action={contactOnly ? contactAction : period?.available ? (
                    <Button touch variant="primary" type="button" disabled={data.subscribe_locked} onClick={() => startCheckout(plan, months)}>
                      {plan.is_current ? t('physio.subscription.renew') : t('physio.subscription.switch_to_name', { name: plan.name })}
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
        onSubmit={() => {
          if (pending) {
            subscribe.mutate(pending, {
              onSuccess: (thanks) => { setPending(null); setThankYou(thanks); },
              onError: (error) => {
                if (!isRefusal(error)) return;
                setPending(null);
                const open = paymentInProgress(error);
                if (open) setOpenPayment(open);
                else void account.refetch();
              },
            });
          }
        }}
        onClose={() => { if (!subscribe.isPending) setPending(null); }}
      >
        {pending && data ? (
          <>
            <Summary plan={pending.plan} months={pending.months} />
            <ConfirmNotes plan={pending.plan} months={pending.months} data={data} />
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
        onConfirm={() => cancel.mutate(undefined, { onSuccess: () => setCancelOpen(false) })}
        onClose={() => { if (!cancel.isPending) setCancelOpen(false); }}
      >
        <Alert tone="danger" title={t('physio.subscription.what_happens_when_you_cancel')}>
          <ul className="flex flex-col gap-1">
            <li>{t('physio.subscription.access_continues_until')}<strong>{formatServerDay(data?.account.cancellation_grace_ends_at_label, locale)}</strong>.</li>
            <li>{t('physio.subscription.no_days_added_or_removed')}</li>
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
                ...(thankYou.endsAtLabel ? [{ label: t('physio.subscription.access_until'), value: formatServerDay(thankYou.endsAtLabel, locale) }] : []),
              ]}
            />
            {data?.checkout_mode === 'demo' ? <Text tone="muted" size="sm">{t('physio.subscription.demo_checkout_completed_instantly_a_real')}</Text> : null}
          </Stack>
        ) : null}
      </ConfirmModal>

      <ConfirmModal title={t('physio.subscription.bonus_days_note')} subtitle={t('physio.subscription.details_for_these_bonus_days')} dialogId="validity-note" open={note !== null} onClose={() => setNote(null)} onConfirm={() => setNote(null)}>
        <Text preWrap>{note}</Text>
      </ConfirmModal>
    </Page>
  );
}

/** What buying `plan` does to the access window: the same plan adds to it, another one restarts it today. */
function ConfirmNotes({ plan, months, data }: { plan: Plan; months: number; data: SubscriptionOverview }) {
  const { locale } = useLocale();
  const { subscription_ends_at: endsAt, days_remaining: daysRemaining } = data.account;
  // Time left is read from the end date: a cancelled account can report no active subscription and still have days.
  const hasTimeLeft = isAhead(endsAt);
  const extend = plan.adds_to_current_end;
  const days = daysRemaining ?? 0;

  return (
    <>
      {hasTimeLeft && !plan.is_current ? (
        <Alert tone="danger" title={t('physio.subscription.you_will_lose_your_remaining_days')}>
          {tChoice('physio.subscription.remaining_days_will_be_lost', days, { count: formatNumber(days) })}
        </Alert>
      ) : null}
      <Alert tone="neutral" title={t('physio.subscription.before_you_confirm')}>
        <ul className="flex flex-col gap-1">
          {extend ? (
            <li>{t('physio.subscription.new_period_added_after_current_end')}</li>
          ) : (
            <li>{t('physio.subscription.your_new_plan_starts_today_and_runs_for')}<strong>{periodLabel(months)}</strong>.</li>
          )}
          <li>{t('physio.subscription.access_continues_until')}<strong>{isoDay(plan.new_ends_at[String(months)], locale)}</strong>.</li>
          <li>{hasTimeLeft ? t('physio.subscription.patient_and_storage_limits_will_update_to') : t('physio.subscription.your_patient_and_storage_limits_will_be_set')}</li>
          <li>{data.checkout_mode === 'demo' ? t('physio.subscription.demo_checkout_completes_instantly_no_card') : t('physio.subscription.you_will_be_taken_to_whish')}</li>
        </ul>
      </Alert>
    </>
  );
}

/** The checkout's order summary: a plan header (name, description, discount), the plan's facts, then the total due. */
function Summary({ plan, months }: { plan: Plan; months: number }) {
  const period = periodOf(plan, months);
  const discounted = !!period?.has_discount;
  return (
    <section aria-label={t('physio.subscription.plan')} className="overflow-hidden rounded-xl border border-border bg-card">
      <div className="flex items-start justify-between gap-3 bg-muted/50 px-4 py-3.5">
        <div className="min-w-0">
          <p className="m-0 text-label text-muted-foreground">{t('physio.subscription.plan')}</p>
          <p className="m-0 mt-0.5 text-base font-semibold text-foreground">{plan.name}</p>
          {plan.desc ? <p dir="auto" className="m-0 mt-1 text-sm leading-snug text-muted-foreground break-words">{plan.desc}</p> : null}
        </div>
        {plan.active_discount && discounted ? <span className="shrink-0"><Badge tone="success">{plan.active_discount.label}</Badge></span> : null}
      </div>
      <div className="border-t border-border px-4 py-3.5">
        <DescriptionList
          columns={2}
          wrap
          items={[
            { label: t('physio.subscription.billing_period'), value: periodLabel(months) },
            ...(months === 12
              ? [{ label: t('physio.subscription.display_rate'), value: discounted ? <><s className="text-muted-foreground"><Ltr>{displayLabel(period, false)}</Ltr></s> <Ltr>{displayLabel(period, true)}</Ltr>{t('physio.subscription.month_2')}</> : <><Ltr>{displayLabel(period, false)}</Ltr>{t('physio.subscription.month_2')}</> }]
              : []),
            { label: t('physio.subscription.max_patients'), value: t('physio.subscription.up_to_patients', { count: formatNumber(Number(plan.max_patients || 0)) }) },
            { label: t('physio.subscription.storage'), value: plan.max_storage_label },
            // A discount on another period only: say where it applies (a discount on this one is the header's badge).
            ...(plan.active_discount && !discounted
              ? [{ label: t('physio.subscription.discount'), value: <>{plan.active_discount.label}{t('physio.subscription.applies_to_value', { value: plan.active_discount.periods_label || '' })}</> }]
              : []),
          ]}
        />
      </div>
      <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 border-t border-border bg-muted/50 px-4 py-3">
        <span className="text-sm font-medium text-foreground">{t('physio.subscription.total_due')}</span>
        <span className="flex items-baseline gap-2 tabular-nums">
          {discounted ? <s className="text-sm text-muted-foreground">{period?.base_total_label}</s> : null}
          <strong className="text-lg font-semibold text-foreground">{discounted ? period?.discounted_total_label : period?.base_total_label}</strong>
        </span>
      </div>
    </section>
  );
}
