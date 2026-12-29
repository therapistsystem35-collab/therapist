import { useState } from 'react';
import { Text } from '@/components/common/Text';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { EmptyState } from '@/components/common/EmptyState';
import { FormSection } from '@/components/common/FormSection';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { Icon, PlusIcon } from '@/components/common/icons';
import { Stack } from '@/components/common/layout/layout';
import { NoneText } from '@/components/common/admin/StatusBadge';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import {
  useAddTherapistDays,
  useAssignTherapistPlan,
  useSendReferralGift,
  useTherapistFormOptions,
  useTherapistSubscriptions,
  type SubscriptionHistoryRow,
  type EndDateChangeRow, type TherapistDetail,
  type ValidityDayRow,
} from '../../../lib/api/admin/therapists';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { FilterBar } from '@/components/common/FilterBar';
import { ListRow } from '@/components/common/List';
import { t } from '@/lib/i18n/t';
import { Alert } from '@/components/common/Alert';
import { Checkbox } from '@/components/common/Checkbox';
import { TherapistPlanFields, planTermsPayload, type PlanTermsValues } from '../TherapistPlanFields';
import { NotesField } from './NotesField';
import { dateTimeOf, dayOf, endsBadgeLabel, endsTone, isBlank, joinMeta, subTone, textOf, valueOrDash, type FormParts } from './shared';

type PlanFields = PlanTermsValues & { extra_days: string; extra_days_notes: string; keep_remaining_days: string };
type DaysFields = { days: string; notes: string };
type GiftFields = { notes: string };
const blankPlan = (): PlanFields => ({ plan_id: '', duration_months: '', custom_discount_percent: '0', include_discount: '0', extra_days: '', extra_days_notes: '', keep_remaining_days: '0' });
const blankDays = (): DaysFields => ({ days: '', notes: '' });
const blankGift = (): GiftFields => ({ notes: '' });

export function SubscriptionPanel({ id, row }: { id: string; row: TherapistDetail }) {
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('all');
  const [validityPage, setValidityPage] = useState(1);
  const plan = useFormModal(useAssignTherapistPlan(id), {
    empty: blankPlan,
    variables: (fields) => ({
      plan_id: fields.plan_id,
      duration_months: fields.duration_months,
      ...planTermsPayload(fields),
      extra_days: fields.extra_days,
      extra_days_notes: fields.extra_days_notes,
      ...(fields.keep_remaining_days === '1' ? { keep_remaining_days: '1' } : {}),
    }),
  });
  const days = useFormModal(useAddTherapistDays(id), { empty: blankDays, variables: (fields) => fields });
  const gift = useFormModal(useSendReferralGift(id), { empty: blankGift, variables: (fields) => fields });

  const query = useTherapistSubscriptions(id, { page, search: search.trim(), status, validityPage });

  const history = query.data?.history;
  const historyRows = history?.data ?? [];
  const validity = query.data?.validity_days;
  const filtered = search.trim() !== '' || status !== 'all';

  const columns: DataTableColumn<SubscriptionHistoryRow>[] = [
    { key: 'plan', header: t('admin.therapist_details.plan'), render: (item) => <TitledText value={item.plan_name} /> },
    { key: 'duration', header: t('admin.therapist_details.duration'), render: (item) => String(item.duration ?? '') },
    { key: 'price', header: t('admin.therapist_details.total_price'), render: (item) => String(item.total_price ?? '') },
    { key: 'discount', header: t('admin.therapist_details.discount'), render: (item) => <TitledText value={item.discount} /> },
    { key: 'status', header: t('admin.therapist_details.status'), render: (item) => <Badge tone={statusTone(item.status_variant)}>{String(item.status_label ?? '')}</Badge> },
    { key: 'notes', header: t('admin.therapist_details.notes'), render: (item) => <TitledText value={item.notes} /> },
    { key: 'created', header: t('admin.therapist_details.created'), render: (item) => dateTimeOf(String(item.created_at ?? '')) },
  ];

  const validityColumns: DataTableColumn<ValidityDayRow>[] = [
    { key: 'days', header: t('admin.therapist_details.days_added'), render: (item) => <Badge tone="info">{t('admin.therapist_details.plus_days', { days: item.days })}</Badge> },
    { key: 'notes', header: t('admin.therapist_details.notes'), render: (item) => <span title={item.notes.title || undefined}>{item.notes.text}</span> },
    { key: 'created', header: t('admin.therapist_details.created'), render: (item) => dateTimeOf(item.created_at) },
  ];

  const ends = row.subscription_ends_state;
  const tone = endsTone(ends);
  const changeColumns: DataTableColumn<EndDateChangeRow>[] = [
    { key: 'changed', header: t('admin.therapist_details.changed_at'), render: (item) => valueOrDash(item.changed_at) },
    { key: 'old', header: t('admin.therapist_details.old_end_date'), render: (item) => valueOrDash(item.old_ends_at) },
    { key: 'new', header: t('admin.therapist_details.new_end_date'), render: (item) => valueOrDash(item.new_ends_at) },
    { key: 'reason', header: t('admin.therapist_details.change_reason'), render: changeReason },
    { key: 'by', header: t('admin.therapist_details.changed_by'), render: (item) => valueOrDash(item.by ?? '') },
    { key: 'reference', header: t('admin.therapist_details.payment_reference'), render: (item) => valueOrDash(item.reference ?? '') },
  ];
  const endsBadge = endsBadgeLabel(ends, row.subscription_days_remaining);

  return (
    <div className="flex flex-col gap-4">
      <Card
        title={t('admin.therapist_details.current_subscription')}
        headerActions={<Button type="button" variant="primary" touch onClick={() => plan.openWith()}>{t('admin.therapist_details.assign_plan')}</Button>}
        stackHeaderActions
      >
        <DescriptionList
          columns={4}
          wrap
          items={[
            { label: t('admin.therapist_details.plan'), value: isBlank(row.subscription_plan) ? <NoneText>{t('admin.therapist_details.no_plan')}</NoneText> : row.subscription_plan },
            {
              label: t('admin.therapist_details.status'),
              value: isBlank(row.subscription_status) ? '—' : <Badge tone={subTone(row.subscription_status)}>{row.subscription_status}</Badge>,
            },
            { label: t('admin.therapist_details.renewal_date'), value: dayOf(row.renewal_date) },
            {
              label: t('admin.therapist_details.subscription_ends'),
              value: ends === 'none' ? (
                <Stack gap="2">
                  <Text as="span" weight="medium">{t('admin.therapist_details.no_active_subscription')}</Text>
                  <Text as="span" size="caption" tone="muted" weight="regular">{t('admin.therapist_details.assign_a_plan_or_add_days_to_start_the_subscription')}</Text>
                </Stack>
              ) : (
                <Stack gap="2">
                  <Text as="span" weight="medium">{valueOrDash(row.subscription_ends_at)}</Text>
                  {endsBadge !== '' ? <span><Badge tone={tone}>{endsBadge}</Badge></span> : null}
                  <Text as="span" size="caption" tone="muted" weight="regular">
                    {ends === 'expired'
                      ? t('admin.therapist_details.expired_when', { when: row.subscription_ends_at_human })
                      : t('admin.therapist_details.ends_when', { when: row.subscription_ends_at_human })}
                  </Text>
                </Stack>
              ),
            },
          ]}
        />
      </Card>

      <Card
        title={t('admin.therapist_details.day_extensions_title')}
        subtitle={t('admin.therapist_details.add_manual_days_or_send_a_referral_gift_without')}
        headerActions={(
          <>
            <Button type="button" variant="secondary" touch icon={<Icon icon={PlusIcon} />} onClick={() => days.openWith()}>{t('admin.therapist_details.add_days')}</Button>
            <Button type="button" variant="secondary" touch onClick={() => gift.openWith()}>{t('admin.therapist_details.send_gift')}</Button>
          </>
        )}
        stackHeaderActions
      >
        <div className="flex flex-col gap-4">
          <DataTable
            appearance="admin"
            columns={validityColumns}
            rows={validity?.data ?? []}
            rowKey={(item) => item.id}
            loading={query.isPending}
            refetching={query.isFetching && !query.isPending}
            error={query.isError && query.data === undefined}
            onRetry={() => void query.refetch()}
            mobile={(item) => <ListRow title={t('admin.therapist_details.plus_days', { days: item.days })} meta={joinMeta([item.notes.text, dateTimeOf(item.created_at)])} />}
            pagination={validity ? { mode: 'cursor', currentPage: validity.meta.current_page, perPage: validity.meta.per_page, total: validity.meta.total, hasPrev: validity.meta.current_page > 1, hasMore: validity.meta.current_page < validity.meta.last_page, onPrev: () => setValidityPage((current) => Math.max(1, current - 1)), onNext: () => setValidityPage((current) => current + 1), label: t('admin.therapist_details.day_extensions') } : undefined}
            empty={<EmptyState size="compact" title={t('admin.therapist_details.no_day_extensions_yet')} description={t('admin.therapist_details.no_manual_day_extensions_have_been_added_for_this')} />}
          />
        </div>
      </Card>

      <Card
        title={t('admin.therapist_details.subscription_history')}
        subtitle={t('admin.therapist_details.subscription_history_description')}
      >
        <div className="flex flex-col gap-3">
          <FilterBar
            search={{ value: search, onChange: (value) => { setSearch(value); setPage(1); }, placeholder: t('admin.therapist_details.search_by_plan_name'), debounceMs: 300 }}
            filters={
              <FilterSelect
                label={t('admin.therapist_details.status')}
                value={status}
                options={[
                  { value: 'all', label: t('admin.therapist_details.all_statuses') },
                  { value: 'active', label: t('admin.therapist_details.active') },
                  { value: 'cancelled', label: t('admin.therapist_details.cancelled') },
                ]}
                onChange={(value) => { setStatus(value); setPage(1); }}
              />
            }
            active={filtered}
            onClear={() => { setSearch(''); setStatus('all'); setPage(1); }}
            busy={query.isFetching}
          />
          <DataTable
            appearance="admin"
            columns={columns}
            rows={historyRows}
            rowKey={(item) => String(item.id)}
            loading={query.isPending}
            refetching={query.isFetching && !query.isPending}
            error={query.isError && query.data === undefined}
            onRetry={() => void query.refetch()}
            mobile={(item) => (
              <ListRow
                title={textOf(item.plan_name)}
                status={<Badge tone={statusTone(item.status_variant)}>{String(item.status_label ?? '')}</Badge>}
                meta={historyMeta(item)}
              />
            )}
            pagination={history ? { mode: 'cursor', currentPage: history.meta.current_page, perPage: history.meta.per_page, total: history.meta.total, hasPrev: history.meta.current_page > 1, hasMore: history.meta.current_page < history.meta.last_page, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.therapist_details.subscriptions') } : undefined}
            empty={filtered
              ? <EmptyState size="compact" title={t('admin.therapist_details.no_subscriptions_match_the_current_filters')} description={t('admin.therapist_details.try_adjusting_or_clearing_your_filters')} />
              : <EmptyState size="compact" title={t('admin.therapist_details.no_subscriptions_yet')} description={t('admin.therapist_details.no_subscriptions_recorded_for_this_therapist_yet')} />}
          />
        </div>
      </Card>

      <Card title={t('admin.therapist_details.end_date_history')} subtitle={t('admin.therapist_details.end_date_history_description')}>
        <DataTable
          appearance="admin"
          columns={changeColumns}
          rows={query.data?.end_date_changes ?? []}
          rowKey={(item) => `${item.changed_at}-${item.new_ends_at}-${item.reason}`}
          loading={query.isPending}
          mobile={(item) => <ListRow title={changeDates(item)} meta={changeMeta(item)} />}
          empty={<EmptyState size="compact" title={t('admin.therapist_details.no_end_date_changes')} />}
        />
      </Card>

      <PlanModal form={plan} daysLeft={ends === 'expired' || ends === 'none' ? 0 : row.subscription_days_remaining ?? 0} />
      <DaysModal form={days} />
      <GiftModal form={gift} />
    </div>
  );
}

function changeReason(item: EndDateChangeRow): string {
  return t(`admin.therapist_details.reason_${item.reason}`);
}

function changeDates(item: EndDateChangeRow): string {
  return [item.old_ends_at, item.new_ends_at].map((date) => valueOrDash(date)).join(' → ');
}

function changeMeta(item: EndDateChangeRow): string {
  const parts = [changeReason(item), item.by, item.reference, item.changed_at];

  return joinMeta(parts.filter((part): part is string => Boolean(part)));
}

/** The phone row's meta: every column the table has, except the plan and the status. */
function historyMeta(item: SubscriptionHistoryRow): string {
  return joinMeta([String(item.duration ?? ''), String(item.total_price ?? ''), textOf(item.discount), textOf(item.notes), dateTimeOf(String(item.created_at ?? ''))]);
}

/** A `{text, title}` cell of the subscription history: the text, with the full text on hover when it was cut. */
function TitledText({ value }: { value: unknown }) {
  const title = value && typeof value === 'object' && 'title' in value ? String((value as { title: unknown }).title) : '';
  return <span title={title || undefined}>{textOf(value)}</span>;
}

// Not lib/admin/statusTone: Filament draws expired (`gray`) rows in the danger tone here, the shared map keeps gray neutral.
function statusTone(variant: unknown): 'success' | 'danger' | 'info' | 'neutral' {
  if (variant === 'success') return 'success';
  if (variant === 'info') return 'info';
  // Expired rows come as `gray`; Filament draws them in the danger tone like Cancelled.
  return variant === 'danger' || variant === 'gray' ? 'danger' : 'neutral';
}

function PlanModal({ form, daysLeft }: { form: FormParts<PlanFields>; daysLeft: number }) {
  const { fields, set, errors } = form;
  const options = useTherapistFormOptions(form.open);

  return (
    <FormModal
      title={t('admin.therapist_details.assign_subscription_plan')}
      subtitle={t('admin.therapist_details.choose_a_plan_duration_and_optional_discount_for_this_therapist')}
      dialogId="assign-tier-modal"
      submitLabel={t('admin.therapist_details.assign_subscription')}
      busyLabel={t('admin.therapist_details.assigning')}
      {...form.modal}
    >
      <div className="flex flex-col gap-4">
        <TherapistPlanFields
          idPrefix="assign"
          title={t('admin.therapist_details.plan_billing')}
          fields={fields}
          errors={errors}
          set={set}
          plans={options.data?.plans ?? []}
          failed={options.isError && options.data === undefined}
          onRetry={() => void options.refetch()}
          retrying={options.isFetching}
        />
        {daysLeft > 0 ? (
          <Alert tone="warning" title={t('admin.therapist_details.days_will_be_lost', { count: daysLeft })}>
            <Checkbox
              id="assign-keep-days"
              label={t('admin.therapist_details.keep_remaining_days', { count: daysLeft })}
              checked={fields.keep_remaining_days === '1'}
              onCheckedChange={(checked) => set({ keep_remaining_days: checked ? '1' : '0' })}
            />
          </Alert>
        ) : null}
        <FormSection title={t('admin.therapist_details.extra_days')} description={t('admin.therapist_details.optionally_extend_access_further_after_the_plan_duration_is_applied')} columns={2}>
          <Field id="assign-extra" label={t('admin.therapist_details.extra_days')} optional hint={t('admin.therapist_details.adds_days_on_top_of_the_plan_duration_leave_blank')} error={errors.extra_days}>
            <Input type="number" min={1} max={1000} step={1} invalid={errors.extra_days !== undefined} placeholder={t('admin.therapist_details.days_placeholder')} value={fields.extra_days} onChange={(event) => set({ extra_days: event.target.value })} />
          </Field>
          <NotesField id="assign-extra-notes" label={t('admin.therapist_details.notes')} placeholder={t('admin.therapist_details.optional_reason_or_internal_note')} value={fields.extra_days_notes} error={errors.extra_days_notes} onChange={(extra_days_notes) => set({ extra_days_notes })} />
        </FormSection>
      </div>
    </FormModal>
  );
}

function DaysModal({ form }: { form: FormParts<DaysFields> }) {
  const { fields, set, errors } = form;
  return (
    <FormModal
      title={t('admin.therapist_details.add_subscription_days')}
      subtitle={t('admin.therapist_details.extend_access_without_assigning_a_plan_or_discount')}
      dialogId="add-sub-days"
      submitLabel={t('admin.therapist_details.add_days')}
      busyLabel={t('admin.therapist_details.adding')}
      {...form.modal}
    >
      <div className="flex flex-col gap-3">
        <Field id="manual-days" label={t('admin.therapist_details.number_of_days')} required hint={t('admin.therapist_details.adds_days_to_the_therapist_s_current_subscription_end_date')} error={errors.days}>
          <Input type="number" min={1} max={1000} step={1} required invalid={errors.days !== undefined} placeholder={t('admin.therapist_details.days_placeholder')} value={fields.days} onChange={(event) => set({ days: event.target.value })} />
        </Field>
        <NotesField id="manual-notes" label={t('admin.therapist_details.notes')} placeholder={t('admin.therapist_details.optional_reason_or_internal_note')} value={fields.notes} error={errors.notes} onChange={(notes) => set({ notes })} />
      </div>
    </FormModal>
  );
}

function GiftModal({ form }: { form: FormParts<GiftFields> }) {
  const { fields, set, errors } = form;
  return (
    <FormModal
      title={t('admin.therapist_details.send_gift')}
      subtitle={t('admin.therapist_details.grant_1_free_month_for_a_successful_referral')}
      dialogId="referral-gift"
      submitLabel={t('admin.therapist_details.send_gift')}
      busyLabel={t('admin.therapist_details.sending')}
      {...form.modal}
    >
      <div className="flex flex-col gap-3">
        <Text>{t('admin.therapist_details.adds_exactly_1_month_30_days_to_this_therapist_s')}</Text>
        <NotesField id="gift-notes" label={t('admin.therapist_details.notes')} placeholder={t('admin.therapist_details.referred_friend_name_or_email')} value={fields.notes} error={errors.notes} onChange={(notes) => set({ notes })} />
      </div>
    </FormModal>
  );
}
