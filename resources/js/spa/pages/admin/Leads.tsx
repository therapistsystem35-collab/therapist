import { ErrorState } from '@/components/common/ErrorState';
import { useState } from 'react';
import { Icon, PencilIcon, PhoneOutgoingIcon, PlusIcon, Trash2Icon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { SearchInput } from '@/components/common/SearchInput';
import { Select } from '@/components/common/Select';
import { Textarea } from '@/components/common/Textarea';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import type { NumberedPageMeta } from '../../lib/api/types';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

type Option = { value: string; label: string };
type Row = {
  id: string;
  name: string;
  phone: string;
  phone_display: string;
  status: string;
  status_label: string;
  badge: string;
  source: string;
  source_label: string | null;
  follow_up_date: string;
  follow_up_label: string | null;
  overdue: boolean;
  notes: string;
  notes_preview: string | null;
};
type Payload = {
  data: {
    rows: Row[];
    status_options: Option[];
    source_options: Option[];
    phone_countries: PhoneCountryOption[];
    filters: { has_active_filters: boolean };
  };
  meta: NumberedPageMeta;
};
type LeadFields = {
  name: string;
  phone: string;
  status: string;
  source: string;
  follow_up_date: string;
  notes: string;
};

const emptyLead = (): LeadFields => ({
  name: '',
  phone: '',
  status: 'not_contacted',
  source: '',
  follow_up_date: '',
  notes: '',
});

function firstError(error: unknown, key: string): string {
  if (!isAxiosError(error)) return '';
  const value = error.response?.data?.errors?.[key];
  return Array.isArray(value) ? String(value[0]) : '';
}

function messageOf(error: unknown, fallback: string): string {
  if (!isAxiosError(error)) return fallback;
  const data = error.response?.data;
  const first = data?.errors ? Object.values(data.errors).flat()[0] : null;
  return typeof first === 'string' ? first : typeof data?.message === 'string' ? data.message : fallback;
}

function payloadOf(fields: LeadFields) {
  return {
    name: fields.name,
    phone: fields.phone,
    status: fields.status,
    source: fields.source || null,
    follow_up_date: fields.follow_up_date || null,
    notes: fields.notes || null,
  };
}

function badgeTone(badge: string): BadgeTone {
  if (badge === 'success') return 'success';
  if (badge === 'warning') return 'warning';
  if (badge === 'danger') return 'danger';
  return 'neutral';
}

export function LeadsPage() {
  usePageMeta({ title: t('admin.leads.leads'), breadcrumbs: [{ url: null, label: t('admin.leads.leads') }] });
  const queryClient = useQueryClient();
  const [draftSearch, setDraftSearch] = useState('');
  const [draftStatus, setDraftStatus] = useState('all');
  const [draftSource, setDraftSource] = useState('all');
  const [draftOverdue, setDraftOverdue] = useState(false);
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('all');
  const [source, setSource] = useState('all');
  const [overdue, setOverdue] = useState(false);
  const [page, setPage] = useState(1);
  const [createOpen, setCreateOpen] = useState(false);
  const [createFields, setCreateFields] = useState<LeadFields>(emptyLead);
  const [editing, setEditing] = useState<Row | null>(null);
  const [editFields, setEditFields] = useState<LeadFields>(emptyLead);
  const [deleting, setDeleting] = useState<Row | null>(null);

  const query = useQuery({
    queryKey: queryKeys.admin.leads({ search, status, source, overdue, page }),
    queryFn: async () => (await api.get<Payload>('/admin/leads', { params: { search, status, source, overdue: overdue ? 1 : 0, page } })).data,
  });

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['admin', 'leads'] });
  const rows = query.data?.data.rows ?? [];
  const meta = query.data?.meta;
  const statusOptions = query.data?.data.status_options ?? [];
  const sourceOptions = query.data?.data.source_options ?? [];
  const countries = query.data?.data.phone_countries ?? [];
  const filtered = query.data?.data.filters.has_active_filters ?? (search !== '' || status !== 'all' || source !== 'all' || overdue);
  const total = meta?.total ?? 0;

  const [editingShown, setEditingShown] = useState<Row | null>(null);
  if (editing !== editingShown) {
    setEditingShown(editing);
    if (editing !== null) {
      setEditFields({
        name: editing.name,
        phone: editing.phone,
        status: editing.status,
        source: editing.source,
        follow_up_date: editing.follow_up_date,
        notes: editing.notes,
      });
    }
  }

  const apply = () => {
    setSearch(draftSearch.trim());
    setStatus(draftStatus);
    setSource(draftSource);
    setOverdue(draftOverdue);
    setPage(1);
  };

  const clear = () => {
    setDraftSearch('');
    setDraftStatus('all');
    setDraftSource('all');
    setDraftOverdue(false);
    setSearch('');
    setStatus('all');
    setSource('all');
    setOverdue(false);
    setPage(1);
  };

  const openCreate = () => {
    setCreateFields(emptyLead());
    setCreateOpen(true);
  };

  const create = useMutation({
    mutationFn: async () => (await api.post('/admin/leads', payloadOf(createFields))).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? t('admin.leads.lead_created'), status: 'success' });
      setCreateOpen(false);
      setPage(1);
      refresh();
    },
    onError: (error) => toast({ title: t('admin.leads.could_not_create_lead'), body: messageOf(error, 'An unexpected error occurred while creating the lead. Please try again.'), status: 'danger' }),
  });

  const update = useMutation({
    mutationFn: async () => (await api.put(`/admin/leads/${editing?.id}`, payloadOf(editFields))).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? t('admin.leads.lead_updated'), status: 'success' });
      setEditing(null);
      refresh();
    },
    onError: (error) => toast({ title: t('admin.leads.could_not_update_lead'), body: messageOf(error, 'An unexpected error occurred while updating the lead. Please try again.'), status: 'danger' }),
  });

  const remove = useMutation({
    mutationFn: async (id: string) => (await api.delete(`/admin/leads/${id}`)).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? t('admin.leads.lead_deleted'), status: 'success' });
      setDeleting(null);
      setPage(1);
      refresh();
    },
    onError: (error) => toast({ title: t('admin.leads.could_not_delete_lead'), body: messageOf(error, 'That lead is no longer available.'), status: 'danger' }),
  });

  const summary = `${total.toLocaleString('en-US')} ${total === 1 ? 'lead' : 'leads'}${search !== '' ? ` matching “${search}”` : ''}${filtered ? ' with active filters' : ''}`;

  const columns: DataTableColumn<Row>[] = [
    {
      key: 'name',
      header: t('admin.leads.name'),
      render: (row) => (
        <span className="flex min-w-0 flex-col gap-1">
          <strong>{row.name}</strong>
          {row.source_label ? <span>{row.source_label}</span> : null}
        </span>
      ),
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
      header: t('admin.leads.actions'),
      render: (row) => (
        <span className="flex items-center gap-2" role="group" aria-label={t('admin.leads.actions_for_name', { name: row.name })}>
          <Button variant="ghost" type="button" size="sm" iconOnly icon={<Icon icon={PencilIcon} />} aria-label={t('admin.leads.edit_name', { name: row.name })} onClick={() => setEditing(row)} />
          <Button variant="danger" type="button" size="sm" iconOnly icon={<Icon icon={Trash2Icon} />} aria-label={t('admin.leads.delete_name', { name: row.name })} onClick={() => setDeleting(row)} />
        </span>
      ),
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

      <Toolbar
        search={<SearchInput value={draftSearch} placeholder={t('admin.leads.name_or_phone')} onChange={setDraftSearch} onSubmit={apply} />}
        filters={
          <>
            <FilterSelect
              label={t('admin.leads.status')}
              value={draftStatus}
              options={[{ value: 'all', label: t('admin.leads.all_statuses') }, ...statusOptions]}
              onChange={setDraftStatus}
            />
            <FilterSelect
              label={t('admin.leads.source')}
              value={draftSource}
              options={[{ value: 'all', label: t('admin.leads.all_sources') }, ...sourceOptions]}
              onChange={setDraftSource}
            />
            <Checkbox id="leads-overdue" checked={draftOverdue} onCheckedChange={(checked) => setDraftOverdue(checked)} label={t('admin.leads.overdue_only')} />
            <Button variant="secondary" type="button" disabled={query.isFetching} onClick={apply}>{t('admin.leads.apply')}</Button>
            <Button variant="secondary" type="button" disabled={query.isFetching} onClick={clear}>{t('admin.leads.clear')}</Button>
          </>
        }
      />

      <p aria-live="polite">{summary}</p>

      {query.isError && query.data === undefined ? (
        <ErrorState onRetry={() => void query.refetch()} retrying={query.isFetching} />
      ) : (
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id}
          loading={query.isFetching}
          empty={
            <EmptyState
              icon={PhoneOutgoingIcon}
              title={filtered ? t('admin.leads.no_leads_match_your_filters') : t('admin.leads.nothing_here_yet')}
              description={filtered
                ? t('admin.leads.try_adjusting_your_filters_or_clear_them_to')
                : t('admin.leads.add_therapists_you_have_talked_to_or_have')}
              actions={filtered ? undefined : (
                <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>{t('admin.leads.add_your_first_lead')}</Button>
              )}
            />
          }
        />
      )}

      {rows.length > 0 && meta ? (
        <Pagination
          variant="footer"
          total={meta.total}
          perPage={meta.per_page}
          currentPage={meta.current_page}
          hasPrev={meta.current_page > 1}
          hasMore={meta.current_page < meta.last_page}
          onPrev={() => setPage((current) => Math.max(1, current - 1))}
          onNext={() => setPage((current) => current + 1)}
          label={t('admin.leads.leads_2')}
          busy={query.isFetching}
        />
      ) : null}

      <FormModal
        title={t('admin.leads.add_lead')}
        subtitle={t('admin.leads.track_a_therapist_you_have_spoken_to_or')}
        dialogId="create-lead-modal"
        open={createOpen}
        locked={create.isPending}
        busy={create.isPending}
        busyLabel={t('admin.leads.adding')}
        submitLabel={t('admin.leads.add_lead')}
        onClose={() => { if (!create.isPending) setCreateOpen(false); }}
        onSubmit={() => create.mutate()}
      >
        <LeadForm fields={createFields} setFields={setCreateFields} countries={countries} statusOptions={statusOptions} sourceOptions={sourceOptions} error={create.error} idPrefix="cl" />
      </FormModal>

      <FormModal
        title={t('admin.leads.edit_lead')}
        subtitle={t('admin.leads.update_contact_details_status_and_follow_up_information')}
        dialogId="edit-lead-modal"
        open={editing !== null}
        locked={update.isPending}
        busy={update.isPending}
        busyLabel={t('admin.leads.saving')}
        submitLabel={t('admin.leads.save_changes')}
        onClose={() => { if (!update.isPending) setEditing(null); }}
        onSubmit={() => update.mutate()}
      >
        <LeadForm fields={editFields} setFields={setEditFields} countries={countries} statusOptions={statusOptions} sourceOptions={sourceOptions} error={update.error} idPrefix="el" phoneAsInput />
      </FormModal>

      <ConfirmModal
        title={t('admin.leads.delete_lead')}
        subtitle={t('admin.leads.remove_this_outreach_record_permanently')}
        dialogId="delete-lead-modal"
        open={deleting !== null}
        locked={remove.isPending}
        onClose={() => { if (!remove.isPending) setDeleting(null); }}
        onConfirm={() => deleting && remove.mutate(deleting.id)}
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
  setFields,
  countries,
  statusOptions,
  sourceOptions,
  error,
  idPrefix,
  phoneAsInput = false,
}: {
  fields: LeadFields;
  setFields: (fields: LeadFields) => void;
  countries: PhoneCountryOption[];
  statusOptions: Option[];
  sourceOptions: Option[];
  error: unknown;
  idPrefix: string;
  phoneAsInput?: boolean;
}) {
  return (
    <div className="grid gap-3 md:grid-cols-2">
      <Field id={`${idPrefix}-name`} label={t('admin.leads.name')} required error={firstError(error, 'name')}>
        <Input id={`${idPrefix}-name`} name="name" type="text" invalid={firstError(error, 'name') !== ''} placeholder={t('admin.leads.dr_jane_smith')} required minLength={1} maxLength={255} autoComplete="name" value={fields.name} onChange={(event) => setFields({ ...fields, name: event.target.value })} />
      </Field>
      <Field id={`${idPrefix}-phone`} label={t('admin.leads.phone')} required hint={t('admin.leads.e_164_e_g_96170123456')} error={firstError(error, 'phone')}>
        {phoneAsInput ? (
          <Input id={`${idPrefix}-phone`} name="phone" type="tel" invalid={firstError(error, 'phone') !== ''} required pattern="\+[1-9]\d{6,14}" value={fields.phone} onChange={(event) => setFields({ ...fields, phone: event.target.value })} />
        ) : (
          <PhoneCountryInput id={`${idPrefix}-phone`} name="phone" options={countries} value={fields.phone} blurSync errorKey="phone" error={firstError(error, 'phone')} onChange={(phone) => setFields({ ...fields, phone })} />
        )}
      </Field>
      <Field id={`${idPrefix}-status`} label={t('admin.leads.status')} required error={firstError(error, 'status')}>
        <Select id={`${idPrefix}-status`} name="status" required value={fields.status} onChange={(event) => setFields({ ...fields, status: event.target.value })}>
          {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </Select>
      </Field>
      <Field id={`${idPrefix}-source`} label={t('admin.leads.source')} hint={t('admin.leads.optional')} error={firstError(error, 'source')}>
        <Select id={`${idPrefix}-source`} name="source" value={fields.source} onChange={(event) => setFields({ ...fields, source: event.target.value })}>
          <option value="">{t('admin.leads.not_specified')}</option>
          {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </Select>
      </Field>
      <Field id={`${idPrefix}-follow-up`} label={t('admin.leads.follow_up_date')} hint={t('admin.leads.optional')} error={firstError(error, 'follow_up_date')}>
        <DatePicker id={`${idPrefix}-follow-up`} name="follow_up_date" invalid={firstError(error, 'follow_up_date') !== ''} value={fields.follow_up_date} onChange={(value) => setFields({ ...fields, follow_up_date: value })} />
      </Field>
      <Field id={`${idPrefix}-notes`} label={t('admin.leads.notes')} hint={t('admin.leads.optional')} error={firstError(error, 'notes')}>
        <Textarea id={`${idPrefix}-notes`} name="notes" rows={3} maxLength={5000} placeholder={t('admin.leads.conversation_summary_next_steps')} value={fields.notes} onChange={(event) => setFields({ ...fields, notes: event.target.value })} />
      </Field>
    </div>
  );
}
