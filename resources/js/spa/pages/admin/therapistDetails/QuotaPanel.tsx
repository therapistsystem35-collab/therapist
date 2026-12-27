import { useState } from 'react';
import { Icon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { EmptyState } from '@/components/common/EmptyState';
import { Meter } from '@/components/common/Meter';
import { Badge } from '@/components/common/Badge';
import { ErrorState } from '@/components/common/ErrorState';
import { SplitPanels, Stack } from '@/components/common/layout/layout';
import { Text } from '@/components/common/Text';
import {
  useAddQuotaIncrease,
  useRemoveQuotaIncrease,
  useTherapistQuota,
  type QuotaRow,
  type TherapistDetail,
} from '../../../lib/api/admin/therapists';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { t } from '@/lib/i18n/t';
import { NotesField } from './NotesField';
import { dateTimeOf, joinMeta, valueOrDash, type FormParts } from './shared';
import { formatCount } from '@/lib/admin/format';

type QuotaFields = { nb: string; note: string };
const blankQuota = (): QuotaFields => ({ nb: '', note: '' });

export function QuotaPanel({ id, row }: { id: string; row: TherapistDetail }) {
  const [page, setPage] = useState(1);
  const [pending, setPending] = useState<{ id: string; label: string } | null>(null);
  const query = useTherapistQuota(id, page);
  const quota = useFormModal(useAddQuotaIncrease(id), { empty: blankQuota, variables: (fields) => fields });
  const remove = useRemoveQuotaIncrease(id);

  const rows = query.data?.limits.data ?? [];
  const removeActions = (limit: QuotaRow) => (
    <RowActions
      label={limit.amount}
      size="md"
      touch
      primary={{ label: t('admin.therapist_details.remove'), icon: <Icon icon={Trash2Icon} />, onSelect: () => setPending({ id: limit.id, label: limit.amount }) }}
    />
  );
  const columns: DataTableColumn<QuotaRow>[] = [
    { key: 'type', header: t('admin.therapist_details.type'), render: (limit) => limit.type_label },
    { key: 'amount', header: t('admin.therapist_details.amount'), render: (limit) => limit.amount },
    { key: 'note', header: t('admin.therapist_details.note'), render: (limit) => <span title={limit.note.title || undefined}>{limit.note.text}</span> },
    { key: 'created', header: t('admin.therapist_details.created'), render: (limit) => dateTimeOf(limit.created_at) },
    { key: 'actions', header: <span className="sr-only">{t('admin.therapist_details.actions')}</span>, align: 'end', render: (limit) => removeActions(limit) },
  ];

  const storage = row.storage;
  const storageTone = storage.status === 'full' ? 'danger' : storage.status === 'warning' ? 'warning' : 'success';
  const usage = query.data;

  const hasLimit = usage !== undefined && usage.max_patients !== null && !usage.plan_max_patients_unlimited;
  const usedPercent = hasLimit && usage.max_patients ? Math.round((usage.total_patients / usage.max_patients) * 100) : 0;
  const slotsLeft = hasLimit ? usage.max_patients! - usage.total_patients : 1;
  const usageFailed = query.isError && query.data === undefined;

  return (
    <div className="flex flex-col gap-4">
      <SplitPanels>
        <Card title={t('admin.therapist_details.storage')} headerActions={<Badge tone={storageTone}>{t(`admin.storage.status_${storage.status}`)}</Badge>} stackHeaderActions>
          <div className="flex flex-col gap-4">
            <div className="flex flex-col gap-2">
              <div className="flex items-baseline justify-between gap-2">
                <Text as="strong" size="xl" tone="inherit" weight="semibold" tabular>{storage.used_percent}%</Text>
                <Text as="span" tone="muted">{storage.used_label}</Text>
              </div>
              <Meter size="lg" value={storage.used_percent} tone={storageTone} label={t('admin.therapist_details.storage')} valueText={storage.used_label} />
            </div>
            <DescriptionList
              columns={3}
              items={[
                { label: t('admin.therapist_details.storage_limit'), value: valueOrDash(storage.quota_label) },
                { label: t('admin.therapist_details.files'), value: formatCount(storage.file_count) },
                { label: t('admin.therapist_details.remaining'), value: valueOrDash(storage.remaining_label) },
              ]}
            />
          </div>
        </Card>

        <Card
          title={t('admin.therapist_details.patient_quota')}
          subtitle={t('admin.therapist_details.manually_increase_the_therapist_s_patient_limit_each')}
          headerActions={<Button type="button" variant="secondary" touch icon={<Icon icon={PlusIcon} />} onClick={() => quota.openWith()}>{t('admin.therapist_details.add_patients')}</Button>}
          stackHeaderActions
        >
          {usageFailed ? (
            <ErrorState size="compact" onRetry={() => void query.refetch()} retrying={query.isFetching} />
          ) : (
            <div className="flex flex-col gap-4">
              {hasLimit ? (
                <div className="flex flex-col gap-2">
                  <Text as="strong" weight="semibold">{t('admin.therapist_details.patients_used_of', { used: formatCount(usage.total_patients), limit: formatCount(usage.max_patients) })}</Text>
                  <Meter value={usedPercent} tone={slotsLeft <= 0 ? 'danger' : 'primary'} label={t('admin.therapist_details.patient_usage')} valueText={t('admin.therapist_details.patients_used_of', { used: formatCount(usage.total_patients), limit: formatCount(usage.max_patients) })} />
                </div>
              ) : null}
              <DescriptionList
                columns={3}
                wrap
                items={[
                  {
                    label: t('admin.therapist_details.patient_limit'),
                    value: (
                      <Stack gap="2">
                        <Text as="span" tone="inherit">{usage?.patient_limit_breakdown ?? '—'}</Text>
                        {usage && usage.extra_patients > 0 && !usage.plan_max_patients_unlimited && usage.plan_max_patients !== null ? (
                          <Text as="span" size="caption" tone="muted" weight="regular">
                            {usage.max_patients !== null
                              ? t('admin.therapist_details.plan_extra_total', { plan: formatCount(usage.plan_max_patients), extra: formatCount(usage.extra_patients), total: formatCount(usage.max_patients) })
                              : t('admin.therapist_details.plan_extra', { plan: formatCount(usage.plan_max_patients), extra: formatCount(usage.extra_patients) })}
                          </Text>
                        ) : null}
                      </Stack>
                    ),
                  },
                  { label: t('admin.therapist_details.patients_in_use'), value: usage ? formatCount(usage.total_patients) : '—' },
                  { label: t('admin.therapist_details.remaining_slots'), value: usage?.remaining_patients_label ?? '—' },
                ]}
              />
            </div>
          )}
        </Card>
      </SplitPanels>

      <Card title={t('admin.therapist_details.quota_increases_title')}>
        <DataTable
          appearance="admin"
          columns={columns}
          rows={rows}
          rowKey={(limit) => limit.id}
          loading={query.isPending}
          refetching={query.isFetching && !query.isPending}
          error={query.isError && query.data === undefined}
          onRetry={() => void query.refetch()}
          mobile={(limit) => <ListRow title={limit.type_label} trailing={limit.amount} meta={joinMeta([limit.note.text, dateTimeOf(limit.created_at)])} actions={removeActions(limit)} />}
          pagination={query.data ? { mode: 'cursor', currentPage: query.data.limits.meta.current_page, perPage: query.data.limits.meta.per_page, total: query.data.limits.meta.total, hasPrev: query.data.limits.meta.current_page > 1, hasMore: query.data.limits.meta.current_page < query.data.limits.meta.last_page, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.therapist_details.quota_increases') } : undefined}
          empty={<EmptyState size="compact" title={t('admin.therapist_details.no_quota_increases_yet')} description={t('admin.therapist_details.no_manual_quota_increases_have_been_recorded_for_this')} />}
        />
      </Card>

      <QuotaModal form={quota} />
      <ConfirmModal
        title={t('admin.therapist_details.remove_quota_increase')}
        subtitle={t('admin.therapist_details.this_will_lower_the_therapist_s_limit')}
        dialogId="remove-quota-increase"
        open={pending !== null}
        locked={remove.isPending}
        onClose={() => setPending(null)}
        onConfirm={() => { if (pending) remove.mutate(pending.id, { onSuccess: () => setPending(null) }); }}
        confirmLabel={t('admin.therapist_details.remove_increase')}
        busy={remove.isPending}
        busyLabel={t('admin.therapist_details.removing')}
        confirmDisabled={remove.isPending}
        variant="danger"
      >
        <Text>{t('admin.therapist_details.are_you_sure_you_want_to_remove', { label: pending?.label ?? '' })}</Text>
        <Text>{t('admin.therapist_details.removal_is_blocked_if_the_therapist_s_current_usage')}</Text>
      </ConfirmModal>
    </div>
  );
}

function QuotaModal({ form }: { form: FormParts<QuotaFields> }) {
  const { fields, set, errors } = form;
  return (
    <FormModal
      title={t('admin.therapist_details.add_quota_increase')}
      subtitle={t('admin.therapist_details.record_a_manual_increase_to_this_therapist_s_limits')}
      dialogId="add-quota"
      submitLabel={t('admin.therapist_details.add_quota')}
      busyLabel={t('admin.therapist_details.adding')}
      {...form.modal}
    >
      <div className="flex flex-col gap-3">
        <Field id="quota-nb" label={t('admin.therapist_details.patients_to_add')} required hint={t('admin.therapist_details.adds_patients_to_the_therapist_limit_1_1000_per')} error={errors.nb}>
          <Input id="quota-nb" type="number" min={1} max={1000} step={1} required invalid={errors.nb !== undefined} placeholder={t('admin.therapist_details.patients_placeholder')} value={fields.nb} onChange={(event) => set({ nb: event.target.value })} />
        </Field>
        <NotesField id="quota-note" label={t('admin.therapist_details.note')} placeholder={t('admin.therapist_details.optional_reason_or_internal_note')} value={fields.note} error={errors.note} onChange={(note) => set({ note })} />
      </div>
    </FormModal>
  );
}
