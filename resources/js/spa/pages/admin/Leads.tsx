import { useState } from 'react';
import { Icon, PencilIcon, PhoneOutgoingIcon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { FilterBar } from '@/components/common/FilterBar';
import { FormSection } from '@/components/common/FormSection';
import { Stack } from '@/components/common/layout/layout';
import { IdentityCell } from '@/components/common/IdentityCell';
import { ListRow } from '@/components/common/List';
import { Page } from '@/components/common/layout/Page';
import { RowActions } from '@/components/common/RowActions';
import { SummaryStrip } from '@/components/common/SummaryStrip';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { useCreateLead, useDeleteLead, useLeads, useUpdateLead, type Lead, type LeadFields } from '../../lib/api/admin/leads';
import type { FieldErrors } from '../../lib/api/mutation';
import type { Option } from '../../lib/api/types';
import { useFormModal } from '../../lib/hooks/useFormModal';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

type Row = Lead;

const emptyLead = (): LeadFields => ({
  name: '',
  phone: '',
  status: 'not_contacted',
  source: '',
  follow_up_date: '',
  notes: '',
});

const fieldsOf = (lead: Lead): LeadFields => ({
  name: lead.name,
  phone: lead.phone,
  status: lead.status,
  source: lead.source,
  follow_up_date: lead.follow_up_date,
  notes: lead.notes,
});

function badgeTone(badge: string): BadgeTone {
  if (badge === 'success') return 'success';
  if (badge === 'warning') return 'warning';
  if (badge === 'danger') return 'danger';
  return 'neutral';
}

function initialsOf(name: string): string {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((word) => word[0].toUpperCase()).join('');
}

function summaryOf(total: number, search: string, filtered: boolean): string {
  return `${total.toLocaleString('en-US')} ${total === 1 ? 'lead' : 'leads'}${search.trim() !== '' ? ` matching “${search.trim()}”` : ''}${filtered ? ' with active filters' : ''}`;
}

export function LeadsPage() {
  usePageMeta({ title: t('admin.leads.leads'), breadcrumbs: [{ url: null, label: t('admin.leads.leads') }] });
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('all');
  const [source, setSource] = useState('all');
  const [overdue, setOverdue] = useState(false);
  const [page, setPage] = useState(1);
  const [deleting, setDeleting] = useState<Row | null>(null);

  const query = useLeads({ search: search.trim(), status, source, overdue, page });
  const create = useFormModal(useCreateLead(), { empty: emptyLead, variables: (fields) => fields, onSaved: () => setPage(1) });
  const edit = useFormModal(useUpdateLead(), {
    empty: emptyLead,
    variables: (fields, lead: Lead | null) => ({ ...fields, id: lead?.id ?? '' }),
  });
  const remove = useDeleteLead();

  const rows = query.data?.data.rows ?? [];
  const meta = query.data?.meta;
  const statusOptions = query.data?.data.status_options ?? [];
  const sourceOptions = query.data?.data.source_options ?? [];
  const countries = query.data?.data.phone_countries ?? [];
  const filtered = query.data?.data.filters.has_active_filters ?? (search !== '' || status !== 'all' || source !== 'all' || overdue);
  const total = meta?.total ?? 0;

  // Every filter applies at once, and a new filter starts again at page one.
  const clear = () => {
    setSearch('');
    setStatus('all');
    setSource('all');
    setOverdue(false);
    setPage(1);
  };

  const openCreate = () => create.openWith();

  const confirmDelete = (id: string) => remove.mutate(id, {
    onSuccess: () => { setDeleting(null); setPage(1); },
  });

  const actionsFor = (row: Row) => (
    <RowActions
      label={row.name}
      primary={{ label: t('admin.leads.edit'), icon: <Icon icon={PencilIcon} />, onSelect: () => edit.openWith(fieldsOf(row), row) }}
      items={[{ label: t('admin.leads.delete'), icon: <Icon icon={Trash2Icon} />, tone: 'danger', onSelect: () => setDeleting(row) }]}
    />
  );

  const columns: DataTableColumn<Row>[] = [
    {
      key: 'name',
      header: t('admin.leads.name'),
      render: (row) => <IdentityCell name={row.name} subtitle={row.source_label} initials={initialsOf(row.name)} />,
    },
    { key: 'phone_display', header: t('admin.leads.phone') },
    {
      key: 'status',
      header: t('admin.leads.status'),
      render: (row) => <Badge tone={badgeTone(row.badge)}>{row.status_label}</Badge>,
    },
    {
      key: 'follow_up',
      header: t('admin.leads.follow_up'),
      render: (row) => (row.follow_up_label ? <Badge tone={row.overdue ? 'danger' : 'neutral'}>{row.follow_up_label}</Badge> : '—'),
    },
    {
      key: 'notes',
      header: t('admin.leads.notes'),
      render: (row) => (row.notes_preview ? <span title={row.notes}>{row.notes_preview}</span> : '—'),
    },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.leads.actions')}</span>,
      align: 'end',
      render: actionsFor,
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.leads.leads')}
        subtitle={t('admin.leads.track_therapists_to_follow_up_about_subscribing')}
        actions={
          <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>{t('admin.leads.add_lead')}</Button>
        }
      />

      <SummaryStrip label={t('admin.leads.leads')} loading={query.isPending} items={[{ label: t('admin.leads.leads'), value: total.toLocaleString('en-US') }]} />
      <p className="sr-only" aria-live="polite">{summaryOf(total, search, filtered)}</p>

      <FilterBar
        search={{ value: search, onChange: (value) => { setSearch(value); setPage(1); }, placeholder: t('admin.leads.name_or_phone'), debounceMs: 300 }}
        filters={
          <>
            <FilterSelect label={t('admin.leads.status')} value={status} options={[{ value: 'all', label: t('admin.leads.all_statuses') }, ...statusOptions]} onChange={(value) => { setStatus(value); setPage(1); }} />
            <FilterSelect label={t('admin.leads.source')} value={source} options={[{ value: 'all', label: t('admin.leads.all_sources') }, ...sourceOptions]} onChange={(value) => { setSource(value); setPage(1); }} />
            <Checkbox id="leads-overdue" checked={overdue} onCheckedChange={(checked) => { setOverdue(checked); setPage(1); }} label={t('admin.leads.overdue_only')} />
          </>
        }
        active={filtered}
        onClear={clear}
        busy={query.isFetching}
      />

      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        loading={query.isPending}
        refetching={query.isFetching && !query.isPending}
        error={query.isError && query.data === undefined}
        onRetry={() => void query.refetch()}
        mobile={(row) => <ListRow title={row.name} meta={`${row.phone_display} · ${row.status_label}`} actions={actionsFor(row)} />}
        pagination={meta && rows.length > 0 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.current_page < meta.last_page, onPrev: () => setPage((current) => Math.max(1, current - 1)), onNext: () => setPage((current) => current + 1), label: t('admin.leads.leads_2') } : undefined}
        empty={
          <EmptyState
            icon={PhoneOutgoingIcon}
            title={filtered ? t('admin.leads.no_leads_match_your_filters') : t('admin.leads.nothing_here_yet')}
            description={filtered
              ? t('admin.leads.try_adjusting_your_filters_or_clear_them_to')
              : t('admin.leads.add_therapists_you_have_talked_to_or_have')}
            action={filtered ? undefined : (
              <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>{t('admin.leads.add_your_first_lead')}</Button>
            )}
          />
        }
      />

      <FormModal
        title={t('admin.leads.add_lead')}
        subtitle={t('admin.leads.track_a_therapist_you_have_spoken_to_or')}
        dialogId="create-lead-modal"
        busyLabel={t('admin.leads.adding')}
        submitLabel={t('admin.leads.add_lead')}
        {...create.modal}
      >
        <LeadForm fields={create.fields} set={create.set} countries={countries} statusOptions={statusOptions} sourceOptions={sourceOptions} errors={create.errors} idPrefix="cl" />
      </FormModal>

      <FormModal
        title={t('admin.leads.edit_lead')}
        subtitle={t('admin.leads.update_contact_details_status_and_follow_up_information')}
        dialogId="edit-lead-modal"
        busyLabel={t('admin.leads.saving')}
        submitLabel={t('admin.leads.save_changes')}
        {...edit.modal}
      >
        <LeadForm fields={edit.fields} set={edit.set} countries={countries} statusOptions={statusOptions} sourceOptions={sourceOptions} errors={edit.errors} idPrefix="el" phoneAsInput />
      </FormModal>

      <ConfirmModal
        title={t('admin.leads.delete_lead')}
        subtitle={t('admin.leads.remove_this_outreach_record_permanently')}
        dialogId="delete-lead-modal"
        open={deleting !== null}
        locked={remove.isPending}
        onClose={() => { if (!remove.isPending) setDeleting(null); }}
        onConfirm={() => deleting && confirmDelete(deleting.id)}
        confirmLabel={t('admin.leads.delete_lead_2')}
        busy={remove.isPending}
        busyLabel={t('admin.leads.deleting')}
        confirmDisabled={remove.isPending}
        variant="danger"
      >
        <p>{t('admin.leads.are_you_sure_you_want_to_delete')}<strong>{deleting?.name || t('admin.leads.this_lead')}</strong>?</p>
        <p>{t('admin.leads.this_only_removes_the_lead_record_it_does')}</p>
      </ConfirmModal>
    </Page>
  );
}

function LeadForm({
  fields,
  set,
  countries,
  statusOptions,
  sourceOptions,
  errors,
  idPrefix,
  phoneAsInput = false,
}: {
  fields: LeadFields;
  set: (patch: Partial<LeadFields>) => void;
  countries: PhoneCountryOption[];
  statusOptions: Option[];
  sourceOptions: Option[];
  errors: FieldErrors;
  idPrefix: string;
  phoneAsInput?: boolean;
}) {
  return (
    <Stack gap="4">
      <FormSection title={t('admin.leads.contact_details')} columns={2}>
      <Field id={`${idPrefix}-name`} label={t('admin.leads.name')} required error={errors.name}>
        <Input id={`${idPrefix}-name`} name="name" type="text" invalid={errors.name !== undefined} placeholder={t('admin.leads.dr_jane_smith')} required minLength={1} maxLength={255} autoComplete="name" value={fields.name} onChange={(event) => set({ name: event.target.value })} />
      </Field>
      <Field id={`${idPrefix}-phone`} label={t('admin.leads.phone')} required hint={t('admin.leads.e_164_e_g_96170123456')} error={errors.phone}>
        {phoneAsInput ? (
          <Input id={`${idPrefix}-phone`} name="phone" type="tel" invalid={errors.phone !== undefined} required pattern="\+[1-9]\d{6,14}" placeholder={t('admin.leads.phone_placeholder')} value={fields.phone} onChange={(event) => set({ phone: event.target.value })} />
        ) : (
          <PhoneCountryInput id={`${idPrefix}-phone`} name="phone" options={countries} value={fields.phone} blurSync errorKey="phone" error={errors.phone ?? ''} onChange={(phone) => set({ phone })} />
        )}
      </Field>
      </FormSection>
      <FormSection title={t('admin.leads.follow_up')} columns={2}>
      <Field id={`${idPrefix}-status`} label={t('admin.leads.status')} required error={errors.status}>
        <Select id={`${idPrefix}-status`} name="status" required value={fields.status} onChange={(event) => set({ status: event.target.value })}>
          {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </Select>
      </Field>
      <Field id={`${idPrefix}-source`} label={t('admin.leads.source')} hint={t('admin.leads.optional')} error={errors.source}>
        <Select id={`${idPrefix}-source`} name="source" value={fields.source} onChange={(event) => set({ source: event.target.value })}>
          <option value="">{t('admin.leads.not_specified')}</option>
          {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </Select>
      </Field>
      <Field id={`${idPrefix}-follow-up`} label={t('admin.leads.follow_up_date')} hint={t('admin.leads.optional')} error={errors.follow_up_date}>
        <DatePicker id={`${idPrefix}-follow-up`} name="follow_up_date" invalid={errors.follow_up_date !== undefined} value={fields.follow_up_date} onChange={(value) => set({ follow_up_date: value })} />
      </Field>
      <Field id={`${idPrefix}-notes`} full label={t('admin.leads.notes')} hint={t('admin.leads.optional')} error={errors.notes}>
        <Textarea id={`${idPrefix}-notes`} name="notes" rows={3} maxLength={5000} placeholder={t('admin.leads.conversation_summary_next_steps')} value={fields.notes} onChange={(event) => set({ notes: event.target.value })} />
      </Field>
      </FormSection>
    </Stack>
  );
}
