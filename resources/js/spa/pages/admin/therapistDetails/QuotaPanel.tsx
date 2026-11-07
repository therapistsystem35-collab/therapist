import { useState } from 'react';
import { Icon, Trash2Icon } from '@/components/common/icons';
import { Field } from '@/components/common/Field';
import { Input } from '@/components/common/Input';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { StatCard } from '@/components/common/StatCard';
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
import { type FormParts } from './shared';

type QuotaFields = { nb: string; note: string };
const blankQuota = (): QuotaFields => ({ nb: '', note: '' });

export function QuotaPanel({ id, row }: { id: string; row: TherapistDetail }) {
  const [page, setPage] = useState(1);
  const [pending, setPending] = useState<{ id: string; label: string } | null>(null);
  const query = useTherapistQuota(id, page);
  const quota = useFormModal(useAddQuotaIncrease(id), { empty: blankQuota, variables: (fields) => fields });
  const remove = useRemoveQuotaIncrease(id);

  const rows = query.data?.limits.data ?? [];
  const columns: DataTableColumn<QuotaRow>[] = [
    { key: 'type', header: t('admin.therapist_details.type'), render: (limit) => limit.type_label },
    { key: 'amount', header: t('admin.therapist_details.amount'), render: (limit) => limit.amount },
    { key: 'created', header: t('admin.therapist_details.created'), render: (limit) => limit.created_at },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.therapist_details.actions')}</span>,
      align: 'end',
      render: (limit) => (
        <RowActions label={limit.amount} primary={{ label: t('admin.therapist_details.remove'), icon: <Icon icon={Trash2Icon} />, onSelect: () => setPending({ id: limit.id, label: limit.amount }) }} />
      ),
    },
  ];

  return (
    <div className="flex flex-col gap-4">
      <Card title={t('admin.therapist_details.storage')}>
        <p>{row.storage.used_label}</p>
        <p>{row.storage.file_count}{t('admin.therapist_details.files')}{row.storage.remaining_label}{t('admin.therapist_details.remaining')}</p>
      </Card>

      <Card
        title={t('admin.therapist_details.patient_quota')}
        subtitle={t('admin.therapist_details.manually_increase_the_therapist_s_patient_limit_each')}
        actions={<Button type="button" variant="secondary" onClick={() => quota.openWith()}>{t('admin.therapist_details.add_patients')}</Button>}
      >
        <div className="flex flex-col gap-3">
          <StatCard label={t('admin.therapist_details.patient_limit')} value={row.patient_limit_breakdown} />
          <DataTable
            columns={columns}
            rows={rows}
            rowKey={(limit) => limit.id}
            loading={query.isPending}
            refetching={query.isFetching && !query.isPending}
            error={query.isError && query.data === undefined}
            onRetry={() => void query.refetch()}
            mobile={(limit) => <ListRow title={limit.type_label} meta={`${limit.amount} · ${limit.created_at}`} />}
            pagination={query.data ? { mode: 'cursor', currentPage: query.data.limits.meta.current_page, perPage: query.data.limits.meta.per_page, total: query.data.limits.meta.total, hasPrev: query.data.limits.meta.current_page > 1, hasMore: query.data.limits.meta.current_page < query.data.limits.meta.last_page, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.therapist_details.quota_increases') } : undefined}
          />
        </div>
      </Card>

      <QuotaModal form={quota} />
      <ConfirmModal
        title={t('admin.therapist_details.remove_quota_increase')}
        dialogId="remove-quota-increase"
        open={pending !== null}
        locked={remove.isPending}
        onClose={() => setPending(null)}
        onConfirm={() => { if (pending) remove.mutate(pending.id, { onSuccess: () => setPending(null) }); }}
        confirmLabel={t('admin.therapist_details.remove')}
        busy={remove.isPending}
        busyLabel={t('admin.therapist_details.removing')}
        confirmDisabled={remove.isPending}
        variant="alert"
      >
        <p>{t('admin.therapist_details.remove_the')}<strong>{pending?.label}</strong>{t('admin.therapist_details.increase')}</p>
      </ConfirmModal>
    </div>
  );
}

function QuotaModal({ form }: { form: FormParts<QuotaFields> }) {
  const { fields, set, errors } = form;
  return (
    <FormModal title={t('admin.therapist_details.add_patients')} dialogId="add-quota" submitLabel={t('admin.therapist_details.add_patients')} {...form.modal}>
      <div className="flex flex-col gap-3">
        <Field id="quota-nb" label={t('admin.therapist_details.patients')} required error={errors.nb}>
          <Input id="quota-nb" required invalid={errors.nb !== undefined} placeholder={t('admin.therapist_details.patients_placeholder')} value={fields.nb} onChange={(event) => set({ nb: event.target.value })} />
        </Field>
        <Field id="quota-note" label={t('admin.therapist_details.note')} error={errors.note}>
          <Textarea id="quota-note" rows={3} invalid={errors.note !== undefined} placeholder={t('admin.therapist_details.quota_note_placeholder')} value={fields.note} onChange={(event) => set({ note: event.target.value })} />
        </Field>
      </div>
    </FormModal>
  );
}
