import { Button } from '../../components/ui/Button';
import { Checkbox } from '../../components/form/Checkbox';
import { Input } from '../../components/form/Input';
import { Select } from '../../components/form/Select';
import { Textarea } from '../../components/form/Textarea';
import { useEffect, useState } from 'react';
import { PencilIcon, PhoneArrowUpRightIcon, PlusIcon, TrashIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { PageFrame } from '../../components/ui/PageFrame';
import { PaginationFooter } from '../../components/ui/PaginationFooter';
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

  return (
    <PageFrame>
      <div className="leads-page">
        <AdminPageHeader
          title="Leads - react"
          subtitle="Track therapists to follow up about subscribing."
          actions={(
            <Button variant="primary" type="button" icon={<PlusIcon className="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />} onClick={openCreate}>Add lead</Button>
          )}
        />

        <section className="leads-page__panel" aria-label="Therapist leads">
          <div className="leads-page__toolbar" role="search" aria-label="Lead filters">
            <div className="leads-page__filterbar">
              <div className="leads-page__filterbar-left" role="group" aria-label="Filter controls">
                <div className="leads-page__filter leads-page__filterbar-search">
                  <label className="leads-page__label" htmlFor="leads-search">Search</label>
                  <Input
                    id="leads-search"
                    type="search"
                    placeholder="Name or phone…"
                    value={draftSearch}
                    onChange={(event) => setDraftSearch(event.target.value)}
                    onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); apply(); } }}
                  />
                </div>
                <div className="leads-page__filter leads-page__filterbar-filter">
                  <label className="leads-page__label" htmlFor="leads-status">Status</label>
                  <Select id="leads-status" value={draftStatus} onChange={(event) => setDraftStatus(event.target.value)}>
                    <option value="all">All statuses</option>
                    {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </Select>
                </div>
                <div className="leads-page__filter leads-page__filterbar-filter">
                  <label className="leads-page__label" htmlFor="leads-source">Source</label>
                  <Select id="leads-source" value={draftSource} onChange={(event) => setDraftSource(event.target.value)}>
                    <option value="all">All sources</option>
                    {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </Select>
                </div>
                <div className="leads-page__filter leads-page__filterbar-checkbox">
                  <span className="leads-page__label" id="leads-overdue-label">Follow-up</span>
                  <Checkbox id="leads-overdue" checked={draftOverdue} onChange={(event) => setDraftOverdue(event.target.checked)} label="Overdue only" aria-labelledby="leads-overdue-label" />
                </div>
                <div className="leads-page__filter leads-page__filterbar-actions">
                  <span className="leads-page__label leads-page__label--spacer" aria-hidden="true">&nbsp;</span>
                  <div className="leads-page__filter-actions">
                    <Button variant="secondary" type="button" disabled={query.isFetching} onClick={apply}>Apply</Button>
                    <Button variant="secondary" type="button" disabled={query.isFetching} onClick={clear}>Clear</Button>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <p className="leads-page__summary" aria-live="polite">{summary}</p>

          {query.isSuccess && rows.length === 0 ? (
            <EmptyState
              icon={PhoneArrowUpRightIcon}
              title={filtered ? 'No leads match your filters.' : 'Nothing here yet'}
              description={filtered
                ? 'Try adjusting your filters or clear them to see all leads.'
                : 'Add therapists you have talked to or have phone numbers for, then follow up about subscribing.'}
              actions={filtered ? undefined : (
                <Button variant="primary" type="button" icon={<PlusIcon className="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />} onClick={openCreate}>Add your first lead</Button>
              )}
            />
          ) : (
            <div className="leads-page__table-wrap tl-loading-table-anchor">
              <TableOverlay show={query.isFetching} />
              <table className="leads-page__table">
                <thead>
                  <tr>
                    <th className="leads-page__col-name">Name</th>
                    <th>Phone</th>
                    <th>Status</th>
                    <th>Follow-up</th>
                    <th className="leads-page__col-notes">Notes</th>
                    <th className="leads-page__actions-col"><span className="sr-only">Actions</span></th>
                  </tr>
                </thead>
                <tbody>
                  {rows.map((row) => (
                    <tr key={row.id} className={row.overdue ? 'leads-page__row--overdue' : undefined}>
                      <td className="leads-page__col-name" data-label="Name">
                        <strong>{row.name}</strong>
                        {row.source_label && <span className="leads-page__source">{row.source_label}</span>}
                      </td>
                      <td data-label="Phone"><span className="leads-page__phone">{row.phone_display}</span></td>
                      <td data-label="Status"><span className={`leads-page__badge leads-page__badge--${row.badge}`}>{row.status_label}</span></td>
                      <td data-label="Follow-up">
                        {row.follow_up_label
                          ? <span className={row.overdue ? 'leads-page__follow-up leads-page__follow-up--overdue' : 'leads-page__follow-up'}>{row.follow_up_label}</span>
                          : <span className="leads-page__muted">—</span>}
                      </td>
                      <td className="leads-page__col-notes" data-label="Notes">
                        {row.notes_preview
                          ? <span className="leads-page__notes" title={row.notes}>{row.notes_preview}</span>
                          : <span className="leads-page__muted">—</span>}
                      </td>
                      <td className="leads-page__actions-col" data-label="Actions">
                        <div className="leads-page__row-actions" role="group" aria-label={`Actions for ${row.name}`}>
                          <Button variant="ghost" type="button" icon={<PencilIcon className="pcd-icon size-4" aria-hidden="true" />} aria-label={`Edit ${row.name}`} onClick={() => setEditing(row)} />
                          <Button variant="danger" type="button" icon={<TrashIcon className="pcd-icon size-4" aria-hidden="true" />} aria-label={`Delete ${row.name}`} onClick={() => setDeleting(row)} />
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>

        {rows.length > 0 && meta && (
          <section className="leads-page__pagination" aria-label="Pagination">
            <PaginationFooter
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
          </section>
        )}
      </div>

      <FormModal title="Add lead" subtitle="Track a therapist you have spoken to or have a phone number for." dialogId="create-lead-modal" open={createOpen} locked={create.isPending} onClose={() => { if (!create.isPending) setCreateOpen(false); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) create.mutate(); }}>
          <fieldset className="tm-form-body" disabled={create.isPending}>
            <section className="tm-section">
              <h3 className="tm-section__title">Lead details</h3>
              <div className="tm-grid">
                <div className="tm-field tm-field--full">
                  <label htmlFor="cl-name" className="tm-label">Name <span className="tm-required">*</span></label>
                  <Input id="cl-name" name="name" type="text" invalid={firstError(create.error, 'name') !== ''} placeholder="Dr. Jane Smith" required minLength={1} maxLength={255} autoComplete="name" value={createFields.name} onChange={(event) => setCreateFields({ ...createFields, name: event.target.value })} />
                  {firstError(create.error, 'name') && <span className="tm-error">{firstError(create.error, 'name')}</span>}
                </div>
                <div className="tm-field tm-field--full">
                  <label htmlFor="cl-phone" className="tm-label">Phone <span className="tm-required">*</span> <span className="tm-hint">E.164, e.g. +96170123456</span></label>
                  <PhoneCountryInput id="cl-phone" name="phone" options={countries} value={createFields.phone} blurSync errorKey="phone" error={firstError(create.error, 'phone')} onChange={(phone) => setCreateFields({ ...createFields, phone })} />
                </div>
                <div className="tm-field">
                  <label htmlFor="cl-status" className="tm-label">Status <span className="tm-required">*</span></label>
                  <Select id="cl-status" name="status" required value={createFields.status} onChange={(event) => setCreateFields({ ...createFields, status: event.target.value })}>
                    {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </Select>
                  {firstError(create.error, 'status') && <span className="tm-error">{firstError(create.error, 'status')}</span>}
                </div>
                <div className="tm-field">
                  <label htmlFor="cl-source" className="tm-label">Source <span className="tm-hint">Optional</span></label>
                  <Select id="cl-source" name="source" value={createFields.source} onChange={(event) => setCreateFields({ ...createFields, source: event.target.value })}>
                    <option value="">Not specified</option>
                    {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </Select>
                  {firstError(create.error, 'source') && <span className="tm-error">{firstError(create.error, 'source')}</span>}
                </div>
                <div className="tm-field">
                  <label htmlFor="cl-follow-up" className="tm-label">Follow-up date <span className="tm-hint">Optional</span></label>
                  <Input id="cl-follow-up" name="follow_up_date" type="date" invalid={firstError(create.error, 'follow_up_date') !== ''} value={createFields.follow_up_date} onChange={(event) => setCreateFields({ ...createFields, follow_up_date: event.target.value })} />
                  {firstError(create.error, 'follow_up_date') && <span className="tm-error">{firstError(create.error, 'follow_up_date')}</span>}
                </div>
                <div className="tm-field tm-field--full">
                  <label htmlFor="cl-notes" className="tm-label">Notes <span className="tm-hint">Optional</span></label>
                  <Textarea id="cl-notes" name="notes" rows={3} maxLength={5000} placeholder="Conversation summary, next steps…" value={createFields.notes} onChange={(event) => setCreateFields({ ...createFields, notes: event.target.value })} />
                  {firstError(create.error, 'notes') && <span className="tm-error">{firstError(create.error, 'notes')}</span>}
                </div>
              </div>
            </section>
          </fieldset>
          <div className="tm-footer">
            <Button variant="secondary" type="button" disabled={create.isPending} onClick={() => setCreateOpen(false)}>Cancel</Button>
            <Button variant="primary" type="submit" disabled={create.isPending} busy={create.isPending} busyLabel="Adding…">Add lead</Button>
          </div>
        </form>
      </FormModal>

      <FormModal title="Edit lead" subtitle="Update contact details, status, and follow-up information." dialogId="edit-lead-modal" open={editing !== null} locked={update.isPending} onClose={() => { if (!update.isPending) setEditing(null); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) update.mutate(); }}>
          <fieldset className="tm-form-body" disabled={update.isPending}>
            <section className="tm-section">
              <h3 className="tm-section__title">Lead details</h3>
              <div className="tm-grid">
                <div className="tm-field tm-field--full">
                  <label htmlFor="el-name" className="tm-label">Name <span className="tm-required">*</span></label>
                  <Input id="el-name" name="name" type="text" invalid={firstError(update.error, 'name') !== ''} placeholder="Dr. Jane Smith" required minLength={1} maxLength={255} autoComplete="name" value={editFields.name} onChange={(event) => setEditFields({ ...editFields, name: event.target.value })} />
                  {firstError(update.error, 'name') && <span className="tm-error">{firstError(update.error, 'name')}</span>}
                </div>
                <div className="tm-field tm-field--full">
                  <label htmlFor="el-phone" className="tm-label">Phone <span className="tm-required">*</span> <span className="tm-hint">E.164, e.g. +96170123456</span></label>
                  <Input id="el-phone" name="phone" type="tel" invalid={firstError(update.error, 'phone') !== ''} required pattern="\+[1-9]\d{6,14}" value={editFields.phone} onChange={(event) => setEditFields({ ...editFields, phone: event.target.value })} />
                  {firstError(update.error, 'phone') && <span className="tm-error">{firstError(update.error, 'phone')}</span>}
                </div>
                <div className="tm-field">
                  <label htmlFor="el-status" className="tm-label">Status <span className="tm-required">*</span></label>
                  <Select id="el-status" name="status" required value={editFields.status} onChange={(event) => setEditFields({ ...editFields, status: event.target.value })}>
                    {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </Select>
                  {firstError(update.error, 'status') && <span className="tm-error">{firstError(update.error, 'status')}</span>}
                </div>
                <div className="tm-field">
                  <label htmlFor="el-source" className="tm-label">Source <span className="tm-hint">Optional</span></label>
                  <Select id="el-source" name="source" value={editFields.source} onChange={(event) => setEditFields({ ...editFields, source: event.target.value })}>
                    <option value="">Not specified</option>
                    {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </Select>
                  {firstError(update.error, 'source') && <span className="tm-error">{firstError(update.error, 'source')}</span>}
                </div>
                <div className="tm-field">
                  <label htmlFor="el-follow-up" className="tm-label">Follow-up date <span className="tm-hint">Optional</span></label>
                  <Input id="el-follow-up" name="follow_up_date" type="date" invalid={firstError(update.error, 'follow_up_date') !== ''} value={editFields.follow_up_date} onChange={(event) => setEditFields({ ...editFields, follow_up_date: event.target.value })} />
                  {firstError(update.error, 'follow_up_date') && <span className="tm-error">{firstError(update.error, 'follow_up_date')}</span>}
                </div>
                <div className="tm-field tm-field--full">
                  <label htmlFor="el-notes" className="tm-label">Notes <span className="tm-hint">Optional</span></label>
                  <Textarea id="el-notes" name="notes" rows={3} maxLength={5000} placeholder="Conversation summary, next steps…" value={editFields.notes} onChange={(event) => setEditFields({ ...editFields, notes: event.target.value })} />
                  {firstError(update.error, 'notes') && <span className="tm-error">{firstError(update.error, 'notes')}</span>}
                </div>
              </div>
            </section>
          </fieldset>
          <div className="tm-footer">
            <Button variant="secondary" type="button" disabled={update.isPending} onClick={() => setEditing(null)}>Cancel</Button>
            <Button variant="primary" type="submit" disabled={update.isPending} busy={update.isPending} busyLabel="Saving…">Save changes</Button>
          </div>
        </form>
      </FormModal>

      <ConfirmModal
        title="Delete lead?"
        subtitle="Remove this outreach record permanently."
        dialogId="delete-lead-modal"
        open={deleting !== null}
        locked={remove.isPending}
        onClose={() => { if (!remove.isPending) setDeleting(null); }}
         onConfirm={() => deleting && remove.mutate(deleting.id)} confirmLabel="Delete lead" busy={remove.isPending} busyLabel="Deleting…" confirmDisabled={remove.isPending} variant="danger"
      >
        <p className="tm-confirm-text">
          Are you sure you want to delete <strong className="tm-confirm-name">{deleting?.name || 'this lead'}</strong>?
        </p>
        <p className="tm-confirm-hint">This only removes the lead record. It does not affect any therapist account.</p>
      </ConfirmModal>
    </PageFrame>
  );
}
