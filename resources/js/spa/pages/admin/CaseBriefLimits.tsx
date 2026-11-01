import { useState } from 'react';
import { PlusIcon, SparklesIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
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
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type Row = {
  id: string;
  therapist_name: string;
  therapist_email: string;
  used: number;
  request_limit: number;
  status: string;
  status_label: string;
  min_limit: number;
};
type Option = { id: string; label: string };
type Payload = {
  data: {
    rows: Row[];
    eligible_therapists: Option[];
    default_limit: number;
    max_limit: number;
    filters: { has_active_filters: boolean };
  };
  meta: { current_page: number; last_page: number; per_page: number; total: number };
};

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

export function CaseBriefLimitsPage() {
  usePageMeta({ title: 'AI Brief Limits', breadcrumbs: [{ url: null, label: 'AI Brief Limits' }] });
  usePageStyles({ page: ['css/filament/Admin/Pages/ai-brief-limits.css'], bundles: adminBundleStyles('CaseBriefLimits') });
  const queryClient = useQueryClient();
  const [draftSearch, setDraftSearch] = useState('');
  const [draftStatus, setDraftStatus] = useState('all');
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('all');
  const [page, setPage] = useState(1);
  const [createOpen, setCreateOpen] = useState(false);
  const [therapistId, setTherapistId] = useState('');
  const [requestLimit, setRequestLimit] = useState('');
  const [editing, setEditing] = useState<Row | null>(null);
  const [editLimit, setEditLimit] = useState('');
  const [toggling, setToggling] = useState<Row | null>(null);

  const query = useQuery({
    queryKey: queryKeys.admin.aiBriefLimits({ search, status, page }),
    queryFn: async () => (await api.get<Payload>('/admin/ai-brief-limits', { params: { search, status, page } })).data,
  });

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['admin', 'ai-brief-limits'] });
  const rows = query.data?.data.rows ?? [];
  const meta = query.data?.meta;
  const maxLimit = query.data?.data.max_limit ?? 500;
  const filtered = query.data?.data.filters.has_active_filters ?? (search !== '' || status !== 'all');
  const total = meta?.total ?? 0;

  const openCreate = () => {
    setTherapistId('');
    setRequestLimit(String(query.data?.data.default_limit ?? 40));
    setCreateOpen(true);
  };

  const create = useMutation({
    mutationFn: async () => (await api.post('/admin/ai-brief-limits', { therapist_id: therapistId, request_limit: Number(requestLimit) })).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Case brief access added.', status: 'success' });
      setCreateOpen(false);
      setPage(1);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not add access', body: messageOf(error, 'Please correct the errors and try again.'), status: 'danger' }),
  });

  const update = useMutation({
    mutationFn: async () => (await api.put(`/admin/ai-brief-limits/${editing?.id}`, { request_limit: Number(editLimit) })).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Request limit updated.', status: 'success' });
      setEditing(null);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not update the limit', body: messageOf(error, 'Please correct the errors and try again.'), status: 'danger' }),
  });

  const toggle = useMutation({
    mutationFn: async (id: string) => (await api.post(`/admin/ai-brief-limits/${id}/toggle`)).data,
    onSuccess: (body) => {
      toast({ title: body.message ?? 'Case brief access updated.', status: 'success' });
      setToggling(null);
      refresh();
    },
    onError: (error) => toast({ title: 'Could not change access', body: messageOf(error, 'That limit could not be found.'), status: 'danger' }),
  });

  return (
    <PageFrame>
      <div className="ai-brief-limits">
        <AdminPageHeader
          title="AI Brief Limits - react"
          subtitle="Grant case brief access, set a request limit, and turn it on or off per therapist."
          actions={(
            <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={openCreate}>
              <PlusIcon className="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
              <span className="pcd-btn__label">Add access</span>
            </button>
          )}
        />

        <section className="ai-brief-limits__panel tl-loading-table-anchor" aria-label="Case brief limits">
          <div className="ai-brief-limits__toolbar" role="search" aria-label="Limit filters">
            <div className="ai-brief-limits__filterbar">
              <div className="ai-brief-limits__filterbar-left">
                <div className="ai-brief-limits__filterbar-search">
                  <label className="ai-brief-limits__label" htmlFor="brief-limit-search">Search</label>
                  <input id="brief-limit-search" type="search" className="ai-brief-limits__input" placeholder="Therapist name or email…" value={draftSearch} onChange={(event) => setDraftSearch(event.target.value)} onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); setSearch(draftSearch.trim()); setStatus(draftStatus); setPage(1); } }} />
                </div>
                <div className="ai-brief-limits__filterbar-filter">
                  <label className="ai-brief-limits__label" htmlFor="brief-limit-status">Status</label>
                  <select id="brief-limit-status" className="ai-brief-limits__select" value={draftStatus} onChange={(event) => setDraftStatus(event.target.value)}>
                    <option value="all">All statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                  </select>
                </div>
              </div>
              <div className="ai-brief-limits__filterbar-actions">
                <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={() => { setSearch(draftSearch.trim()); setStatus(draftStatus); setPage(1); }}><span className="pcd-btn__label">Apply</span></button>
                {(search !== '' || status !== 'all') && (
                  <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => { setDraftSearch(''); setDraftStatus('all'); setSearch(''); setStatus('all'); setPage(1); }}><span className="pcd-btn__label">Clear</span></button>
                )}
              </div>
            </div>
          </div>

          <p className="ai-brief-limits__summary" aria-live="polite">
            {total.toLocaleString('en-US')} {total === 1 ? 'therapist' : 'therapists'}{filtered ? ' with active filters' : ''}
          </p>

          {query.isSuccess && rows.length === 0 ? (
            <EmptyState
              title={filtered ? 'No therapists match your filters' : 'No case brief access yet'}
              description={filtered ? 'Try a different name or clear the status filter.' : 'Add a therapist to give them the sidebar meter and case brief button.'}
              icon={SparklesIcon}
              actions={filtered ? undefined : (
                <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={openCreate}>
                  <PlusIcon className="pcd-icon pcd-icon--sm size-4" aria-hidden="true" />
                  <span className="pcd-btn__label">Add access</span>
                </button>
              )}
            />
          ) : (
            <div className="ai-brief-limits__table-wrap">
              <TableOverlay show={query.isFetching} />
              <table className="ai-brief-limits__table">
                <thead>
                  <tr>
                    <th>Therapist</th>
                    <th>Usage</th>
                    <th>Status</th>
                    <th className="ai-brief-limits__actions-col"><span className="sr-only">Actions</span></th>
                  </tr>
                </thead>
                <tbody>
                  {rows.map((row) => (
                    <tr key={row.id}>
                      <td>
                        <span className="ai-brief-limits__name">{row.therapist_name}</span>
                        <span className="ai-brief-limits__email">{row.therapist_email}</span>
                      </td>
                      <td><span className="ai-brief-limits__usage">{row.used} / {row.request_limit}</span></td>
                      <td><span className={`ai-brief-limits__badge ai-brief-limits__badge--${row.status}`}>{row.status_label}</span></td>
                      <td className="ai-brief-limits__actions-col">
                        <div className="ai-brief-limits__row-actions">
                          <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => { setEditing(row); setEditLimit(String(row.request_limit)); }}>
                            <span className="pcd-btn__label">Edit</span>
                          </button>
                          <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => setToggling(row)}>
                            <span className="pcd-btn__label">{row.status === 'active' ? 'Deactivate' : 'Activate'}</span>
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {meta && (
            <div className="ai-brief-limits__pagination">
              <PaginationFooter total={meta.total} perPage={meta.per_page} currentPage={meta.current_page} hasPrev={meta.current_page > 1} hasMore={meta.current_page < meta.last_page} onPrev={() => setPage((current) => Math.max(1, current - 1))} onNext={() => setPage((current) => current + 1)} label="therapists" busy={query.isFetching} />
            </div>
          )}
        </section>
      </div>

      <FormModal title="Add case brief access" subtitle="Choose a therapist and how many case brief requests they can use." dialogId="create-ai-brief-limit-modal" open={createOpen} locked={create.isPending} onClose={() => { if (!create.isPending) setCreateOpen(false); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) create.mutate(); }}>
          <fieldset className="tm-form-body" disabled={create.isPending}>
            <section className="tm-section">
              <h3 className="tm-section__title">Access</h3>
              <div className="tm-grid">
                <div className="tm-field tm-field--full">
                  <label htmlFor="cbl-therapist" className="tm-label">Therapist <span className="tm-required">*</span></label>
                  <select id="cbl-therapist" className={firstError(create.error, 'therapist_id') ? 'tm-input is-invalid' : 'tm-input'} required value={therapistId} onChange={(event) => setTherapistId(event.target.value)}>
                    <option value="">Select a therapist</option>
                    {(query.data?.data.eligible_therapists ?? []).map((option) => <option key={option.id} value={option.id}>{option.label}</option>)}
                  </select>
                  {firstError(create.error, 'therapist_id') && <span className="tm-error">{firstError(create.error, 'therapist_id')}</span>}
                </div>
                <div className="tm-field">
                  <label htmlFor="cbl-limit" className="tm-label">Request limit <span className="tm-required">*</span></label>
                  <input id="cbl-limit" type="number" inputMode="numeric" min={1} max={maxLimit} step={1} required className={firstError(create.error, 'request_limit') ? 'tm-input is-invalid' : 'tm-input'} value={requestLimit} onChange={(event) => setRequestLimit(event.target.value)} />
                  {firstError(create.error, 'request_limit') && <span className="tm-error">{firstError(create.error, 'request_limit')}</span>}
                </div>
              </div>
            </section>
          </fieldset>
          <div className="tm-footer">
            <button type="button" className="tm-btn tm-btn--cancel" disabled={create.isPending} onClick={() => setCreateOpen(false)}>Cancel</button>
            <button type="submit" className="tm-btn tm-btn--primary" disabled={create.isPending}>
              <BusyButton busy={create.isPending} idleLabel="Add access" busyLabel="Adding…" />
            </button>
          </div>
        </form>
      </FormModal>

      <FormModal title="Update request limit" subtitle="The new limit cannot be below requests already used." dialogId="edit-ai-brief-limit-modal" open={editing !== null} locked={update.isPending} onClose={() => { if (!update.isPending) setEditing(null); }}>
        <form onSubmit={(event) => { event.preventDefault(); if (event.currentTarget.reportValidity()) update.mutate(); }}>
          <fieldset className="tm-form-body" disabled={update.isPending}>
            <section className="tm-section">
              <h3 className="tm-section__title">Limit</h3>
              <p className="tm-hint">{editing?.therapist_name}</p>
              <div className="tm-grid">
                <div className="tm-field tm-field--full">
                  <label htmlFor="ebl-limit" className="tm-label">Request limit <span className="tm-required">*</span></label>
                  <input id="ebl-limit" type="number" inputMode="numeric" min={editing?.min_limit ?? 1} max={maxLimit} step={1} required className={firstError(update.error, 'request_limit') ? 'tm-input is-invalid' : 'tm-input'} value={editLimit} onChange={(event) => setEditLimit(event.target.value)} />
                  <p className="tm-hint">Cannot be below the {editing?.min_limit ?? 1} requests already used.</p>
                  {firstError(update.error, 'request_limit') && <span className="tm-error">{firstError(update.error, 'request_limit')}</span>}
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
        title="Change access"
        dialogId="toggle-ai-brief-limit-modal"
        open={toggling !== null}
        locked={toggle.isPending}
        onClose={() => { if (!toggle.isPending) setToggling(null); }}
        footer={(
          <>
            <button type="button" className="tm-btn tm-btn--cancel" disabled={toggle.isPending} onClick={() => setToggling(null)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--primary" disabled={toggle.isPending} onClick={() => toggling && toggle.mutate(toggling.id)}>
              <BusyButton busy={toggle.isPending} idleLabel="Confirm" busyLabel="Saving…" />
            </button>
          </>
        )}
      >
        <p className="tm-confirm-text">
          {toggling?.status === 'active'
            ? `Deactivate case brief access for ${toggling.therapist_name}? The sidebar meter and case brief button will hide.`
            : `Activate case brief access for ${toggling?.therapist_name}?`}
        </p>
      </ConfirmModal>
    </PageFrame>
  );
}
