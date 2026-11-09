import { useState } from 'react';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { ErrorState } from '@/components/common/ErrorState';
import {
  useAddTherapistDays,
  useAssignTherapistPlan,
  useSendReferralGift,
  useTherapistFormOptions,
  useTherapistSubscriptions,
  type SubscriptionHistoryRow,
  type TherapistDetail,
} from '../../../lib/api/admin/therapists';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { FilterBar } from '@/components/common/FilterBar';
import { ListRow } from '@/components/common/List';
import { t } from '@/lib/i18n/t';
import { subTone, textOf, type FormParts } from './shared';

type PlanFields = { plan_id: string; duration_months: string; extra_days: string };
type DaysFields = { days: string; notes: string };
type GiftFields = { notes: string };
const blankPlan = (): PlanFields => ({ plan_id: '', duration_months: '', extra_days: '' });
const blankDays = (): DaysFields => ({ days: '', notes: '' });
const blankGift = (): GiftFields => ({ notes: '' });

export function SubscriptionPanel({ id, row }: { id: string; row: TherapistDetail }) {
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('all');
  const plan = useFormModal(useAssignTherapistPlan(id), { empty: blankPlan, variables: (fields) => fields });
  const days = useFormModal(useAddTherapistDays(id), { empty: blankDays, variables: (fields) => fields });
  const gift = useFormModal(useSendReferralGift(id), { empty: blankGift, variables: (fields) => fields });

  const query = useTherapistSubscriptions(id, { page, search: search.trim(), status });

  const history = query.data?.history;
  const historyRows = history?.data ?? [];

  const columns: DataTableColumn<SubscriptionHistoryRow>[] = [
    { key: 'plan', header: t('admin.therapist_details.plan'), render: (item) => textOf(item.plan_name) },
    { key: 'duration', header: t('admin.therapist_details.duration'), render: (item) => String(item.duration ?? '') },
    { key: 'price', header: t('admin.therapist_details.price'), render: (item) => String(item.total_price ?? '') },
    { key: 'status', header: t('admin.therapist_details.status'), render: (item) => String(item.status_label ?? '') },
    { key: 'created', header: t('admin.therapist_details.created'), render: (item) => String(item.created_at ?? '') },
  ];

  return (
    <div className="flex flex-col gap-4">
      <Card title={t('admin.therapist_details.subscription')}>
        <DescriptionList
          columns={4}
          items={[
            { label: t('admin.therapist_details.current_plan'), value: row.subscription_plan || '—' },
            { label: t('admin.therapist_details.renewal_date'), value: row.renewal_date || '—' },
            {
              label: t('admin.therapist_details.status'),
              value: row.subscription_status !== '' ? <Badge tone={subTone(row.subscription_status)}>{row.subscription_status}</Badge> : '—',
            },
            { label: t('admin.therapist_details.ends'), value: row.subscription_ends_at_human || row.subscription_ends_at || '—' },
          ]}
        />
      </Card>

      <div className="flex flex-wrap items-center gap-2">
        <Button type="button" variant="primary" onClick={() => plan.openWith()}>{t('admin.therapist_details.assign_plan')}</Button>
        <Button type="button" variant="secondary" onClick={() => days.openWith()}>{t('admin.therapist_details.add_days')}</Button>
        <Button type="button" variant="secondary" onClick={() => gift.openWith()}>{t('admin.therapist_details.referral_gift')}</Button>
      </div>

      <Card title={t('admin.therapist_details.history')}>
        <div className="flex flex-col gap-3">
          <FilterBar
            search={{ value: search, onChange: (value) => { setSearch(value); setPage(1); }, placeholder: t('admin.therapist_details.search'), debounceMs: 300 }}
            filters={
              <FilterSelect
                label={t('admin.therapist_details.status')}
                value={status}
                options={[
                  { value: 'all', label: t('admin.therapist_details.all_statuses') },
                  { value: 'active', label: t('admin.therapist_details.active') },
                  { value: 'expired', label: t('admin.therapist_details.expired') },
                  { value: 'cancelled', label: t('admin.therapist_details.cancelled') },
                ]}
                onChange={(value) => { setStatus(value); setPage(1); }}
              />
            }
            active={search.trim() !== '' || status !== 'all'}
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
          />
        </div>
      </Card>

      <PlanModal form={plan} />
      <DaysModal form={days} />
      <GiftModal form={gift} />
    </div>
  );
}

function PlanModal({ form }: { form: FormParts<PlanFields> }) {
  const { fields, set, errors } = form;
  const options = useTherapistFormOptions(form.open);
  const tier = options.data?.plans.find((item) => item.id === fields.plan_id);

  return (
    <FormModal
      title={t('admin.therapist_details.assign_plan')}
      dialogId="assign-tier-modal"
      submitLabel={t('admin.therapist_details.assign_plan')}
      {...form.modal}
    >
      <div className="flex flex-col gap-3">
        {options.isError && options.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void options.refetch()} retrying={options.isFetching} />
        ) : (
          <Field id="assign-tier-id" label={t('admin.therapist_details.plan')} required error={errors.plan_id}>
            <Select id="assign-tier-id" required invalid={errors.plan_id !== undefined} value={fields.plan_id} onChange={(event) => set({ plan_id: event.target.value })}>
              <option value="">{t('admin.therapist_details.select_a_plan')}</option>
              {(options.data?.plans ?? []).map((item) => <option key={item.id} value={item.id}>{item.name}</option>)}
            </Select>
          </Field>
        )}
        <Field id="assign-duration" label={t('admin.therapist_details.duration')} required error={errors.duration_months}>
          <Select id="assign-duration" required invalid={errors.duration_months !== undefined} value={fields.duration_months} onChange={(event) => set({ duration_months: event.target.value })}>
            <option value="">{t('admin.therapist_details.select_a_duration')}</option>
            {(tier?.durations ?? []).map((months) => <option key={months} value={String(months)}>{months}{t('admin.therapist_details.months')}</option>)}
            {tier?.duration_days ? <option value={`d:${tier.duration_days}`}>{tier.duration_days}{t('admin.therapist_details.days')}</option> : null}
          </Select>
        </Field>
        <Field id="assign-extra" label={t('admin.therapist_details.extra_days')} error={errors.extra_days}>
          <Input id="assign-extra" inputMode="numeric" invalid={errors.extra_days !== undefined} placeholder={t('admin.therapist_details.extra_days_placeholder')} value={fields.extra_days} onChange={(event) => set({ extra_days: event.target.value })} />
        </Field>
      </div>
    </FormModal>
  );
}

function DaysModal({ form }: { form: FormParts<DaysFields> }) {
  const { fields, set, errors } = form;
  return (
    <FormModal title={t('admin.therapist_details.add_days')} dialogId="add-sub-days" submitLabel={t('admin.therapist_details.add_days')} {...form.modal}>
      <div className="flex flex-col gap-3">
        <Field id="manual-days" label={t('admin.therapist_details.days_2')} required error={errors.days}>
          <Input id="manual-days" required invalid={errors.days !== undefined} placeholder={t('admin.therapist_details.days_placeholder')} value={fields.days} onChange={(event) => set({ days: event.target.value })} />
        </Field>
        <Field id="manual-notes" label={t('admin.therapist_details.notes')} error={errors.notes}>
          <Textarea id="manual-notes" rows={3} invalid={errors.notes !== undefined} placeholder={t('admin.therapist_details.change_note_placeholder')} value={fields.notes} onChange={(event) => set({ notes: event.target.value })} />
        </Field>
      </div>
    </FormModal>
  );
}

function GiftModal({ form }: { form: FormParts<GiftFields> }) {
  const { fields, set, errors } = form;
  return (
    <FormModal title={t('admin.therapist_details.referral_gift')} dialogId="referral-gift" submitLabel={t('admin.therapist_details.send_gift')} {...form.modal}>
      <Field id="gift-notes" label={t('admin.therapist_details.notes')} error={errors.notes}>
        <Textarea id="gift-notes" rows={3} invalid={errors.notes !== undefined} placeholder={t('admin.therapist_details.gift_note_placeholder')} value={fields.notes} onChange={(event) => set({ notes: event.target.value })} />
      </Field>
    </FormModal>
  );
}
