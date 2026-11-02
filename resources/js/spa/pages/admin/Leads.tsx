import { useEffect, useState } from 'react';
import { PencilIcon, PhoneArrowUpRightIcon, PlusIcon, TrashIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { Checkbox } from '../../components/form/Checkbox';
import { Field } from '../../components/form/Field';
import { FilterSelect } from '../../components/form/FilterSelect';
import { Input } from '../../components/form/Input';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { SearchInput } from '../../components/form/SearchInput';
import { Select } from '../../components/form/Select';
import { Textarea } from '../../components/form/Textarea';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { Badge, type BadgeTone } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { DataTable, type DataTableColumn } from '../../components/ui/DataTable';
import { EmptyState } from '../../components/ui/EmptyState';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { Pagination } from '../../components/ui/Pagination';
import { Toolbar } from '../../components/ui/Toolbar';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';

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
  meta: { current_page: number; last_page: number; per_page: number; total: number };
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
  usePageMeta({ title: 'Leads', breadcrumbs: [{ url: null, label: 'Leads' }] });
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

  useEffect(() => {
    if (editing === null) {
      return;
    }
    setEditFields({
      name: editing.name,
      phone: editing.phone,
      status: editing.status,
      source: editing.source,
      follow_up_date: editing.follow_up_date,
      notes: editing.notes,
    });
  }, [editing]);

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
      toast({ title: body.message ?? 'Lead created', status: 'success' });
      setCreateOpen(false);
      setPage(1);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not create lead', body: messageOf(error, 'An unexpected error occurred while creating the lead. Please try again.'), status: 'danger' }),
  });

  const update = useMutation({
    mutationFn: async () => (await api.put(`/admin/leads/${editing?.id}`, payloadOf(editFields))).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Lead updated', status: 'success' });
      setEditing(null);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not update lead', body: messageOf(error, 'An unexpected error occurred while updating the lead. Please try again.'), status: 'danger' }),
  });

  const remove = useMutation({
    mutationFn: async (id: string) => (await api.delete(`/admin/leads/${id}`)).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Lead deleted', status: 'success' });
      setDeleting(null);
      setPage(1);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not delete lead', body: messageOf(error, 'That lead is no longer available.'), status: 'danger' }),
  });

  const summary = `${total.toLocaleString('en-US')} ${total === 1 ? 'lead' : 'leads'}${search !== '' ? ` matching “${search}”` : ''}${filtered ? ' with active filters' : ''}`;

  const columns: DataTableColumn<Row>[] = [
    {
      key: 'name',
      header: 'Name',
      render: (row) => (
        <span className="flex min-w-0 flex-col gap-1">
          <strong>{row.name}</strong>
          {row.source_label ? <span>{row.source_label}</span> : null}
        </span>
      ),
    },
    { key: 'phone_display', header: 'Phone' },
    {
      key: 'status',
      header: 'Status',
      render: (row) => <Badge tone={badgeTone(row.badge)}>{row.status_label}</Badge>,
    },
    {
      key: 'follow_up',
      header: 'Follow-up',
      render: (row) => (row.follow_up_label ? <Badge tone={row.overdue ? 'danger' : 'neutral'}>{row.follow_up_label}</Badge> : '—'),
    },
    {
      key: 'notes',
      header: 'Notes',
      render: (row) => (row.notes_preview ? <span title={row.notes}>{row.notes_preview}</span> : '—'),
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (row) => (
        <span className="flex items-center gap-2" role="group" aria-label={`Actions for ${row.name}`}>
          <Button variant="ghost" type="button" size="sm" iconOnly icon={<PencilIcon width={16} height={16} aria-hidden="true" />} aria-label={`Edit ${row.name}`} onClick={() => setEditing(row)} />
          <Button variant="danger" type="button" size="sm" iconOnly icon={<TrashIcon width={16} height={16} aria-hidden="true" />} aria-label={`Delete ${row.name}`} onClick={() => setDeleting(row)} />
        </span>
      ),
    },
  ];

  return (
    <Page>
      <PageHeader
        title="Leads"
        subtitle="Track therapists to follow up about subscribing."
        actions={
          <Button variant="primary" type="button" icon={<PlusIcon width={16} height={16} aria-hidden="true" />} onClick={openCreate}>
            Add lead
          </Button>
        }
      />

      <Toolbar
        search={<SearchInput value={draftSearch} placeholder="Name or phone…" onChange={setDraftSearch} onSubmit={apply} />}
        filters={
          <>
            <FilterSelect
              label="Status"
              value={draftStatus}
              options={[{ value: 'all', label: 'All statuses' }, ...statusOptions]}
              onChange={setDraftStatus}
            />
            <FilterSelect
              label="Source"
              value={draftSource}
              options={[{ value: 'all', label: 'All sources' }, ...sourceOptions]}
              onChange={setDraftSource}
            />
            <Checkbox id="leads-overdue" checked={draftOverdue} onChange={(event) => setDraftOverdue(event.target.checked)} label="Overdue only" />
            <Button variant="secondary" type="button" disabled={query.isFetching} onClick={apply}>Apply</Button>
            <Button variant="secondary" type="button" disabled={query.isFetching} onClick={clear}>Clear</Button>
          </>
        }
      />

      <p aria-live="polite">{summary}</p>

      <DataTable
        columns={columns}
        rows={rows}
        rowKey={(row) => row.id}
        loading={query.isFetching}
        empty={
          <EmptyState
            icon={PhoneArrowUpRightIcon}
            title={filtered ? 'No leads match your filters.' : 'Nothing here yet'}
            description={filtered
              ? 'Try adjusting your filters or clear them to see all leads.'
              : 'Add therapists you have talked to or have phone numbers for, then follow up about subscribing.'}
            actions={filtered ? undefined : (
              <Button variant="primary" type="button" icon={<PlusIcon width={16} height={16} aria-hidden="true" />} onClick={openCreate}>Add your first lead</Button>
            )}
          />
        }
      />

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
          label="leads"
          busy={query.isFetching}
        />
      ) : null}

      <FormModal
        title="Add lead"
        subtitle="Track a therapist you have spoken to or have a phone number for."
        dialogId="create-lead-modal"
        open={createOpen}
        locked={create.isPending}
        busy={create.isPending}
        busyLabel="Adding…"
        submitLabel="Add lead"
        onClose={() => { if (!create.isPending) setCreateOpen(false); }}
        onSubmit={() => create.mutate()}
      >
        <LeadForm fields={createFields} setFields={setCreateFields} countries={countries} statusOptions={statusOptions} sourceOptions={sourceOptions} error={create.error} idPrefix="cl" />
      </FormModal>

      <FormModal
        title="Edit lead"
        subtitle="Update contact details, status, and follow-up information."
        dialogId="edit-lead-modal"
        open={editing !== null}
        locked={update.isPending}
        busy={update.isPending}
        busyLabel="Saving…"
        submitLabel="Save changes"
        onClose={() => { if (!update.isPending) setEditing(null); }}
        onSubmit={() => update.mutate()}
      >
        <LeadForm fields={editFields} setFields={setEditFields} countries={countries} statusOptions={statusOptions} sourceOptions={sourceOptions} error={update.error} idPrefix="el" phoneAsInput />
      </FormModal>

      <ConfirmModal
        title="Delete lead?"
        subtitle="Remove this outreach record permanently."
        dialogId="delete-lead-modal"
        open={deleting !== null}
        locked={remove.isPending}
        onClose={() => { if (!remove.isPending) setDeleting(null); }}
        onConfirm={() => deleting && remove.mutate(deleting.id)}
        confirmLabel="Delete lead"
        busy={remove.isPending}
        busyLabel="Deleting…"
        confirmDisabled={remove.isPending}
        variant="danger"
      >
        <p>Are you sure you want to delete <strong>{deleting?.name || 'this lead'}</strong>?</p>
        <p>This only removes the lead record. It does not affect any therapist account.</p>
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
      <Field id={`${idPrefix}-name`} label="Name" required error={firstError(error, 'name')}>
        <Input id={`${idPrefix}-name`} name="name" type="text" invalid={firstError(error, 'name') !== ''} placeholder="Dr. Jane Smith" required minLength={1} maxLength={255} autoComplete="name" value={fields.name} onChange={(event) => setFields({ ...fields, name: event.target.value })} />
      </Field>
      <Field id={`${idPrefix}-phone`} label="Phone" required hint="E.164, e.g. +96170123456" error={firstError(error, 'phone')}>
        {phoneAsInput ? (
          <Input id={`${idPrefix}-phone`} name="phone" type="tel" invalid={firstError(error, 'phone') !== ''} required pattern="\+[1-9]\d{6,14}" value={fields.phone} onChange={(event) => setFields({ ...fields, phone: event.target.value })} />
        ) : (
          <PhoneCountryInput id={`${idPrefix}-phone`} name="phone" options={countries} value={fields.phone} blurSync errorKey="phone" error={firstError(error, 'phone')} onChange={(phone) => setFields({ ...fields, phone })} />
        )}
      </Field>
      <Field id={`${idPrefix}-status`} label="Status" required error={firstError(error, 'status')}>
        <Select id={`${idPrefix}-status`} name="status" required value={fields.status} onChange={(event) => setFields({ ...fields, status: event.target.value })}>
          {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </Select>
      </Field>
      <Field id={`${idPrefix}-source`} label="Source" hint="Optional" error={firstError(error, 'source')}>
        <Select id={`${idPrefix}-source`} name="source" value={fields.source} onChange={(event) => setFields({ ...fields, source: event.target.value })}>
          <option value="">Not specified</option>
          {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
        </Select>
      </Field>
      <Field id={`${idPrefix}-follow-up`} label="Follow-up date" hint="Optional" error={firstError(error, 'follow_up_date')}>
        <Input id={`${idPrefix}-follow-up`} name="follow_up_date" type="date" invalid={firstError(error, 'follow_up_date') !== ''} value={fields.follow_up_date} onChange={(event) => setFields({ ...fields, follow_up_date: event.target.value })} />
      </Field>
      <Field id={`${idPrefix}-notes`} label="Notes" hint="Optional" error={firstError(error, 'notes')}>
        <Textarea id={`${idPrefix}-notes`} name="notes" rows={3} maxLength={5000} placeholder="Conversation summary, next steps…" value={fields.notes} onChange={(event) => setFields({ ...fields, notes: event.target.value })} />
      </Field>
    </div>
  );
}
