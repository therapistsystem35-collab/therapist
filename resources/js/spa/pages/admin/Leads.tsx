import { useEffect, useState } from 'react';
import { PencilIcon, PhoneArrowUpRightIcon, PlusIcon, TrashIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { BusyButton } from '../../components/loading/BusyButton';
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
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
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
  usePageStyles({ page: ['css/filament/Admin/Pages/leads.css'], bundles: adminBundleStyles('Leads') });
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
            <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={openCreate}>
              <PlusIcon className="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
              <span className="pcd-btn__label">Add lead</span>
            </button>
          )}
        />

        <section className="leads-page__panel" aria-label="Therapist leads">
          <div className="leads-page__toolbar" role="search" aria-label="Lead filters">
            <div className="leads-page__filterbar">
              <div className="leads-page__filterbar-left" role="group" aria-label="Filter controls">
                <div className="leads-page__filter leads-page__filterbar-search">
                  <label className="leads-page__label" htmlFor="leads-search">Search</label>
                  <input
                    id="leads-search"
                    type="search"
                    className="leads-page__input"
                    placeholder="Name or phone…"
                    value={draftSearch}
                    onChange={(event) => setDraftSearch(event.target.value)}
                    onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); apply(); } }}
                  />
                </div>
                <div className="leads-page__filter leads-page__filterbar-filter">
                  <label className="leads-page__label" htmlFor="leads-status">Status</label>
                  <select id="leads-status" className="leads-page__select" value={draftStatus} onChange={(event) => setDraftStatus(event.target.value)}>
                    <option value="all">All statuses</option>
                    {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </select>
                </div>
                <div className="leads-page__filter leads-page__filterbar-filter">
                  <label className="leads-page__label" htmlFor="leads-source">Source</label>
                  <select id="leads-source" className="leads-page__select" value={draftSource} onChange={(event) => setDraftSource(event.target.value)}>
                    <option value="all">All sources</option>
                    {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </select>
                </div>
                <div className="leads-page__filter leads-page__filterbar-checkbox">
                  <span className="leads-page__label" id="leads-overdue-label">Follow-up</span>
                  <label className="leads-page__checkbox-control" htmlFor="leads-overdue" aria-labelledby="leads-overdue-label">
                    <input id="leads-overdue" type="checkbox" checked={draftOverdue} onChange={(event) => setDraftOverdue(event.target.checked)} />
                    <span>Overdue only</span>
                  </label>
                </div>
                <div className="leads-page__filter leads-page__filterbar-actions">
                  <span className="leads-page__label leads-page__label--spacer" aria-hidden="true">&nbsp;</span>
                  <div className="leads-page__filter-actions">
                    <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit" disabled={query.isFetching} onClick={apply}>
                      <span className="pcd-btn__label">Apply</span>
                    </button>
                    <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" disabled={query.isFetching} onClick={clear}>
                      <span className="pcd-btn__label">Clear</span>
                    </button>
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
                <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={openCreate}>
                  <PlusIcon className="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                  <span className="pcd-btn__label">Add your first lead</span>
                </button>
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
                          <button type="button" className="pcd-icon-btn pcd-icon-btn--edit" aria-label={`Edit ${row.name}`} onClick={() => setEditing(row)}>
                            <PencilIcon className="pcd-icon size-4" aria-hidden="true" />
                          </button>
                          <button type="button" className="pcd-icon-btn pcd-icon-btn--danger" aria-label={`Delete ${row.name}`} onClick={() => setDeleting(row)}>
                            <TrashIcon className="pcd-icon size-4" aria-hidden="true" />
                          </button>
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
                  <input id="cl-name" name="name" type="text" className={firstError(create.error, 'name') ? 'tm-input is-invalid' : 'tm-input'} placeholder="Dr. Jane Smith" required minLength={1} maxLength={255} autoComplete="name" value={createFields.name} onChange={(event) => setCreateFields({ ...createFields, name: event.target.value })} />
                  {firstError(create.error, 'name') && <span className="tm-error">{firstError(create.error, 'name')}</span>}
                </div>
                <div className="tm-field tm-field--full">
                  <label htmlFor="cl-phone" className="tm-label">Phone <span className="tm-required">*</span> <span className="tm-hint">E.164, e.g. +96170123456</span></label>
                  <PhoneCountryInput id="cl-phone" name="phone" options={countries} value={createFields.phone} blurSync className={firstError(create.error, 'phone') ? 'tm-input is-invalid' : 'tm-input'} errorKey="phone" error={firstError(create.error, 'phone')} onChange={(phone) => setCreateFields({ ...createFields, phone })} />
                </div>
                <div className="tm-field">
                  <label htmlFor="cl-status" className="tm-label">Status <span className="tm-required">*</span></label>
                  <select id="cl-status" name="status" className={firstError(create.error, 'status') ? 'tm-input is-invalid' : 'tm-input'} required value={createFields.status} onChange={(event) => setCreateFields({ ...createFields, status: event.target.value })}>
                    {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </select>
                  {firstError(create.error, 'status') && <span className="tm-error">{firstError(create.error, 'status')}</span>}
                </div>
                <div className="tm-field">
                  <label htmlFor="cl-source" className="tm-label">Source <span className="tm-hint">Optional</span></label>
                  <select id="cl-source" name="source" className={firstError(create.error, 'source') ? 'tm-input is-invalid' : 'tm-input'} value={createFields.source} onChange={(event) => setCreateFields({ ...createFields, source: event.target.value })}>
                    <option value="">Not specified</option>
                    {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </select>
                  {firstError(create.error, 'source') && <span className="tm-error">{firstError(create.error, 'source')}</span>}
                </div>
                <div className="tm-field">
                  <label htmlFor="cl-follow-up" className="tm-label">Follow-up date <span className="tm-hint">Optional</span></label>
                  <input id="cl-follow-up" name="follow_up_date" type="date" className={firstError(create.error, 'follow_up_date') ? 'tm-input is-invalid' : 'tm-input'} value={createFields.follow_up_date} onChange={(event) => setCreateFields({ ...createFields, follow_up_date: event.target.value })} />
                  {firstError(create.error, 'follow_up_date') && <span className="tm-error">{firstError(create.error, 'follow_up_date')}</span>}
                </div>
                <div className="tm-field tm-field--full">
                  <label htmlFor="cl-notes" className="tm-label">Notes <span className="tm-hint">Optional</span></label>
                  <textarea id="cl-notes" name="notes" rows={4} className={firstError(create.error, 'notes') ? 'tm-input is-invalid' : 'tm-input'} maxLength={5000} placeholder="Conversation summary, next steps…" value={createFields.notes} onChange={(event) => setCreateFields({ ...createFields, notes: event.target.value })} />
                  {firstError(create.error, 'notes') && <span className="tm-error">{firstError(create.error, 'notes')}</span>}
                </div>
              </div>
            </section>
          </fieldset>
          <div className="tm-footer">
            <button type="button" className="tm-btn tm-btn--cancel" disabled={create.isPending} onClick={() => setCreateOpen(false)}>Cancel</button>
            <button type="submit" className="tm-btn tm-btn--primary" disabled={create.isPending}>
              <BusyButton busy={create.isPending} idleLabel="Add lead" busyLabel="Adding…" />
            </button>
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
                  <input id="el-name" name="name" type="text" className={firstError(update.error, 'name') ? 'tm-input is-invalid' : 'tm-input'} placeholder="Dr. Jane Smith" required minLength={1} maxLength={255} autoComplete="name" value={editFields.name} onChange={(event) => setEditFields({ ...editFields, name: event.target.value })} />
                  {firstError(update.error, 'name') && <span className="tm-error">{firstError(update.error, 'name')}</span>}
                </div>
                <div className="tm-field tm-field--full">
                  <label htmlFor="el-phone" className="tm-label">Phone <span className="tm-required">*</span> <span className="tm-hint">E.164, e.g. +96170123456</span></label>
                  <input id="el-phone" name="phone" type="tel" className={firstError(update.error, 'phone') ? 'tm-input is-invalid' : 'tm-input'} required pattern="\+[1-9]\d{6,14}" value={editFields.phone} onChange={(event) => setEditFields({ ...editFields, phone: event.target.value })} />
                  {firstError(update.error, 'phone') && <span className="tm-error">{firstError(update.error, 'phone')}</span>}
                </div>
                <div className="tm-field">
                  <label htmlFor="el-status" className="tm-label">Status <span className="tm-required">*</span></label>
                  <select id="el-status" name="status" className={firstError(update.error, 'status') ? 'tm-input is-invalid' : 'tm-input'} required value={editFields.status} onChange={(event) => setEditFields({ ...editFields, status: event.target.value })}>
                    {statusOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </select>
                  {firstError(update.error, 'status') && <span className="tm-error">{firstError(update.error, 'status')}</span>}
                </div>
                <div className="tm-field">
                  <label htmlFor="el-source" className="tm-label">Source <span className="tm-hint">Optional</span></label>
                  <select id="el-source" name="source" className={firstError(update.error, 'source') ? 'tm-input is-invalid' : 'tm-input'} value={editFields.source} onChange={(event) => setEditFields({ ...editFields, source: event.target.value })}>
                    <option value="">Not specified</option>
                    {sourceOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                  </select>
                  {firstError(update.error, 'source') && <span className="tm-error">{firstError(update.error, 'source')}</span>}
                </div>
                <div className="tm-field">
                  <label htmlFor="el-follow-up" className="tm-label">Follow-up date <span className="tm-hint">Optional</span></label>
                  <input id="el-follow-up" name="follow_up_date" type="date" className={firstError(update.error, 'follow_up_date') ? 'tm-input is-invalid' : 'tm-input'} value={editFields.follow_up_date} onChange={(event) => setEditFields({ ...editFields, follow_up_date: event.target.value })} />
                  {firstError(update.error, 'follow_up_date') && <span className="tm-error">{firstError(update.error, 'follow_up_date')}</span>}
                </div>
                <div className="tm-field tm-field--full">
                  <label htmlFor="el-notes" className="tm-label">Notes <span className="tm-hint">Optional</span></label>
                  <textarea id="el-notes" name="notes" rows={4} className={firstError(update.error, 'notes') ? 'tm-input is-invalid' : 'tm-input'} maxLength={5000} placeholder="Conversation summary, next steps…" value={editFields.notes} onChange={(event) => setEditFields({ ...editFields, notes: event.target.value })} />
                  {firstError(update.error, 'notes') && <span className="tm-error">{firstError(update.error, 'notes')}</span>}
                </div>
              </div>
            </section>
          </fieldset>
          <div className="tm-footer">
            <button type="button" className="tm-btn tm-btn--cancel" disabled={update.isPending} onClick={() => setEditing(null)}>Cancel</button>
            <button type="submit" className="tm-btn tm-btn--primary" disabled={update.isPending}>
              <BusyButton busy={update.isPending} idleLabel="Save changes" busyLabel="Saving…" />
            </button>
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
        footer={(
          <>
            <button type="button" className="tm-btn tm-btn--cancel" disabled={remove.isPending} onClick={() => setDeleting(null)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--danger" disabled={remove.isPending} onClick={() => deleting && remove.mutate(deleting.id)}>
              <BusyButton busy={remove.isPending} idleLabel="Delete lead" busyLabel="Deleting…" />
            </button>
          </>
        )}
      >
        <p className="tm-confirm-text">
          Are you sure you want to delete <strong className="tm-confirm-name">{deleting?.name || 'this lead'}</strong>?
        </p>
        <p className="tm-confirm-hint">This only removes the lead record. It does not affect any therapist account.</p>
      </ConfirmModal>
    </PageFrame>
  );
}
