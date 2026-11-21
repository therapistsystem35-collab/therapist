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
import { BoxList, BoxRow } from '@/components/common/BoxList';
import { Card } from '@/components/common/Card';
import { Grid } from '@/components/common/layout/layout';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import {
  useAddTherapistDays,
  useAssignTherapistPlan,
  useSendReferralGift,
  useTherapistFormOptions,
  useTherapistSubscriptions,
  type SubscriptionHistoryRow,
  type TherapistDetail,
  type ValidityDayRow,
} from '../../../lib/api/admin/therapists';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { FilterBar } from '@/components/common/FilterBar';
import { ListRow } from '@/components/common/List';
import { t } from '@/lib/i18n/t';
import { TherapistPlanFields, planTermsPayload, type PlanTermsValues } from '../TherapistPlanFields';
import { NotesField } from './NotesField';
import { subTone, textOf, type FormParts } from './shared';

type PlanFields = PlanTermsValues & { extra_days: string; extra_days_notes: string };
type DaysFields = { days: string; notes: string };
type GiftFields = { notes: string };
const blankPlan = (): PlanFields => ({ plan_id: '', duration_months: '', custom_discount_percent: '0', include_discount: '0', extra_days: '', extra_days_notes: '' });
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
    { key: 'created', header: t('admin.therapist_details.created'), render: (item) => String(item.created_at ?? '') },
  ];

  const validityColumns: DataTableColumn<ValidityDayRow>[] = [
    { key: 'days', header: t('admin.therapist_details.days_added'), render: (item) => <Badge tone="info">{t('admin.therapist_details.plus_days', { days: item.days })}</Badge> },
    { key: 'notes', header: t('admin.therapist_details.notes'), render: (item) => <span title={item.notes.title || undefined}>{item.notes.text}</span> },
    { key: 'created', header: t('admin.therapist_details.created'), render: (item) => item.created_at },
  ];

  const ends = row.subscription_ends_state;
  const endsTone = ends === 'expired' ? 'danger' : ends === 'expiring' ? 'warning' : ends === 'active' ? 'success' : 'neutral';
  const daysLeft = row.subscription_days_remaining;
  const endsBadge = ends === 'expired'
    ? t('admin.therapist_details.expired')
    : daysLeft === 0
      ? t('admin.therapist_details.ends_today')
      : daysLeft === 1
        ? t('admin.therapist_details.1_day_left')
        : daysLeft !== null
          ? t('admin.therapist_details.n_days_left', { count: daysLeft })
          : '';

  return (
    <div className="flex flex-col gap-4">
      <Card title={t('admin.therapist_details.subscription')}>
        <div className="flex flex-col gap-4">
          <DescriptionList
            columns={3}
            items={[
              { label: t('admin.therapist_details.current_plan'), value: row.subscription_plan || '—' },
              { label: t('admin.therapist_details.renewal_date'), value: row.renewal_date || '—' },
              {
                label: t('admin.therapist_details.status'),
                value: row.subscription_status !== '' ? <Badge tone={subTone(row.subscription_status)}>{row.subscription_status}</Badge> : '—',
              },
            ]}
          />
          <BoxList label={t('admin.therapist_details.subscription_end_date')}>
            <BoxRow trailing={ends !== 'none' && endsBadge !== '' ? <Badge tone={endsTone}>{endsBadge}</Badge> : null}>
              <Text tone="muted" size="label">{t('admin.therapist_details.subscription_ends')}</Text>
              {ends === 'none' ? (
                <>
                  <Text weight="medium">{t('admin.therapist_details.no_active_subscription')}</Text>
                  <Text tone="muted" size="label">{t('admin.therapist_details.assign_a_plan_or_add_days_to_start_the_subscription')}</Text>
                </>
              ) : (
                <>
                  <Text weight="medium">{row.subscription_ends_at}</Text>
                  <Text tone="muted" size="label">
                    {ends === 'expired'
                      ? t('admin.therapist_details.expired_when', { when: row.subscription_ends_at_human })
                      : t('admin.therapist_details.ends_when', { when: row.subscription_ends_at_human })}
                  </Text>
                </>
              )}
            </BoxRow>
          </BoxList>
        </div>
      </Card>

      <Card title={t('admin.therapist_details.extend_subscription')} subtitle={t('admin.therapist_details.add_manual_days_or_send_a_referral_gift_without')}>
        <div className="flex flex-col gap-4">
          <Grid>
            <BoxList>
              <BoxRow trailing={<Button type="button" variant="secondary" onClick={() => days.openWith()}>{t('admin.therapist_details.add_days')}</Button>}>
                <Text as="h3" weight="semibold">{t('admin.therapist_details.add_subscription_days')}</Text>
                <Text tone="muted" size="label">{t('admin.therapist_details.extend_access_by_a_custom_number_of_days')}</Text>
              </BoxRow>
            </BoxList>
            <BoxList>
              <BoxRow trailing={<Button type="button" variant="secondary" onClick={() => gift.openWith()}>{t('admin.therapist_details.send_gift')}</Button>}>
                <Text as="h3" weight="semibold">{t('admin.therapist_details.send_gift')}</Text>
                <Text tone="muted" size="label">{t('admin.therapist_details.grant_1_free_month_for_a_successful_referral')}</Text>
              </BoxRow>
            </BoxList>
          </Grid>
          <DataTable
            columns={validityColumns}
            rows={validity?.data ?? []}
            rowKey={(item) => item.id}
            loading={query.isPending}
            refetching={query.isFetching && !query.isPending}
            error={query.isError && query.data === undefined}
            onRetry={() => void query.refetch()}
            mobile={(item) => <ListRow title={t('admin.therapist_details.plus_days', { days: item.days })} meta={`${item.notes.text} · ${item.created_at}`} />}
            pagination={validity ? { mode: 'cursor', currentPage: validity.meta.current_page, perPage: validity.meta.per_page, total: validity.meta.total, hasPrev: validity.meta.current_page > 1, hasMore: validity.meta.current_page < validity.meta.last_page, onPrev: () => setValidityPage((current) => Math.max(1, current - 1)), onNext: () => setValidityPage((current) => current + 1), label: t('admin.therapist_details.day_extensions') } : undefined}
            empty={<EmptyState size="compact" title={t('admin.therapist_details.no_day_extensions_yet')} description={t('admin.therapist_details.no_manual_day_extensions_have_been_added_for_this')} />}
          />
        </div>
      </Card>

      <Card
        title={t('admin.therapist_details.subscription_history')}
        subtitle={t('admin.therapist_details.view_past_subscriptions_or_assign_a_new_plan_for')}
        headerActions={<Button type="button" variant="primary" onClick={() => plan.openWith()}>{t('admin.therapist_details.assign_plan')}</Button>}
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
            columns={columns}
            rows={historyRows}
            rowKey={(item) => String(item.id)}
            loading={query.isPending}
            refetching={query.isFetching && !query.isPending}
            error={query.isError && query.data === undefined}
            onRetry={() => void query.refetch()}
            mobile={(item) => <ListRow title={textOf(item.plan_name)} meta={`${String(item.duration ?? '')} · ${String(item.status_label ?? '')}`} />}
            pagination={history ? { mode: 'cursor', currentPage: history.meta.current_page, perPage: history.meta.per_page, total: history.meta.total, hasPrev: history.meta.current_page > 1, hasMore: history.meta.current_page < history.meta.last_page, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.therapist_details.subscriptions') } : undefined}
            empty={filtered
              ? <EmptyState size="compact" title={t('admin.therapist_details.no_subscriptions_match_the_current_filters')} description={t('admin.therapist_details.try_adjusting_or_clearing_your_filters')} />
              : <EmptyState size="compact" title={t('admin.therapist_details.no_subscriptions_yet')} description={t('admin.therapist_details.no_subscriptions_recorded_for_this_therapist_yet')} />}
          />
        </div>
      </Card>

      <PlanModal form={plan} />
      <DaysModal form={days} />
      <GiftModal form={gift} />
    </div>
  );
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

function PlanModal({ form }: { form: FormParts<PlanFields> }) {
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
