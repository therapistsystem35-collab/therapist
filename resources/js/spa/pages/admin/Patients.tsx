import { useState, type ReactNode } from 'react';
import { UsersIcon, XCircleIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { ConfirmModal } from '../../components/modal/ConfirmModal';
import { FormModal } from '../../components/modal/FormModal';
import { BusyButton } from '../../components/loading/BusyButton';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { Icon } from '../../components/ui/Icon';
import { PageFrame } from '../../components/ui/PageFrame';
import { PaginationFooter } from '../../components/ui/PaginationFooter';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';

type Row = {
  id: string | null;
  name: string;
  initials: string;
  file_no: string;
  email: string;
  phone_display: string;
  phone_kind: string | null;
  case_status: string;
  case_variant: 'warning' | 'neutral';
  is_active: boolean;
  relationship_count: number;
  therapist: { id: string | null; name: string; type: string | null } | null;
};

type List = {
  data: Row[];
  meta: { total: number; per_page: number; current_page: number; last_page: number };
  stats: { total: number; active: number; open: number; closed: number };
};

type Filters = { search: string; therapist: string; caseStatus: string; accountStatus: string; page: number };
const EMPTY: Filters = { search: '', therapist: '', caseStatus: 'all', accountStatus: 'all', page: 1 };

export function PatientsPage() {
  usePageMeta({ title: 'Patients', breadcrumbs: [{ url: null, label: 'Patients' }] });
  usePageStyles({ page: ['css/filament/Admin/Pages/patients.css'], bundles: adminBundleStyles('Patients') });

  const queryClient = useQueryClient();
  const [draft, setDraft] = useState(EMPTY);
  const [applied, setApplied] = useState(EMPTY);
  const [addOpen, setAddOpen] = useState(false);
  const [unlink, setUnlink] = useState<Row | null>(null);
  const [unlinkText, setUnlinkText] = useState('');
  const [hard, setHard] = useState<Row | null>(null);
  const [hardText, setHardText] = useState('');
  const [guardianAck, setGuardianAck] = useState(false);

  const list = useQuery({
    queryKey: queryKeys.admin.patients(applied),
    queryFn: async () =>
      (await api.get<List>('/admin/patients', {
        params: {
          page: applied.page,
          search: applied.search,
          therapist_search: applied.therapist,
          case_status: applied.caseStatus,
          account_status: applied.accountStatus,
        },
      })).data,
  });

  const deletion = useQuery({
    queryKey: ['admin', 'patient-deletion', hard?.id],
    enabled: hard?.id != null,
    queryFn: async () =>
      (await api.get<{ data: { lines: string[]; requires_guardian_ack: boolean } }>(`/admin/patients/${encodeURIComponent(hard!.id!)}/deletion`)).data.data,
  });

  const refresh = () => void queryClient.invalidateQueries({ queryKey: ['admin', 'patients'] });

  const unlinkMutation = useMutation({
    mutationFn: async (id: string) => api.post(`/admin/patients/${encodeURIComponent(id)}/unlink`, { confirm: 'DELETE' }),
    onSuccess: () => { toast({ title: 'Patient unlinked', body: 'The patient was removed from this therapist relationship.', status: 'success' }); setUnlink(null); setUnlinkText(''); refresh(); },
    onError: (error) => toast({ title: 'Cannot unlink patient', body: messageOf(error), status: 'danger' }),
  });

  const hardMutation = useMutation({
    mutationFn: async (id: string) => api.delete(`/admin/patients/${encodeURIComponent(id)}`, { data: { confirm: 'DELETE', guardian_ack: guardianAck } }),
    onSuccess: () => { toast({ title: 'Patient deleted', status: 'success' }); setHard(null); setHardText(''); setGuardianAck(false); refresh(); },
    onError: (error) => toast({ title: 'Cannot delete patient', body: messageOf(error), status: 'danger' }),
  });

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const stats = list.data?.stats;
  const filtered = applied.search !== '' || applied.therapist !== '' || applied.caseStatus !== 'all' || applied.accountStatus !== 'all';

  return (
    <PageFrame>
      <div className="patients-page">
        <AdminPageHeader
          title="Patients - react"
          subtitle="Manage patient accounts across the platform."
          actions={
            <div className="patients-page__header-actions admin-page-actions">
              <form className="patients-page__export-wrap" method="post" action="/admin-dashboard/exports/patients">
                <input type="hidden" name="_token" value={csrf()} />
                {applied.search !== '' && <input type="hidden" name="search" value={applied.search} />}
                {applied.therapist !== '' && <input type="hidden" name="therapist_search" value={applied.therapist} />}
                {applied.caseStatus !== 'all' && <input type="hidden" name="case_status" value={applied.caseStatus} />}
                {applied.accountStatus !== 'all' && <input type="hidden" name="account_status" value={applied.accountStatus} />}
                <button type="submit" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit"><span className="pcd-btn__label">Export Excel</span></button>
                {filtered && <span className="patients-page__export-note">Exporting filtered results</span>}
              </form>
              <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={() => setAddOpen(true)}>
                <Icon name="plus" className="pcd-icon pcd-icon--sm" />
                <span className="pcd-btn__label">Add patient</span>
              </button>
            </div>
          }
        />

        <section className="patients-page__stats admin-stat-cards" aria-label="Patient statistics">
          <Stat label="Total patients" value={stats?.total ?? 0} meta="All patients on the platform" />
          <Stat label="Active accounts" value={stats?.active ?? 0} meta="Can log in to the portal" tone="success" />
          <Stat label="Open cases" value={stats?.open ?? 0} meta="At least one active injury" tone="info" />
          <Stat label="Closed cases" value={stats?.closed ?? 0} meta="No active injuries" tone="muted" />
        </section>

        <section className="patients-page__toolbar admin-patients-toolbar" aria-label="Patient filters and search">
          <div className="patients-page__filterbar">
            <div className="patients-page__filterbar-left" role="group" aria-label="Filter controls">
              <Filter label="Search patients" htmlFor="patient-search" wide>
                <input id="patient-search" type="search" className="patients-page__input" placeholder="Name, email, or phone..." value={draft.search} onChange={(event) => setDraft({ ...draft, search: event.target.value })} onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); setApplied({ ...draft, page: 1 }); } }} />
              </Filter>
              <Filter label="Therapist" htmlFor="therapist-search" wide>
                <input id="therapist-search" type="search" className="patients-page__input" placeholder="Name, phone, or email..." value={draft.therapist} onChange={(event) => setDraft({ ...draft, therapist: event.target.value })} />
              </Filter>
              <Filter label="Case status" htmlFor="patient-case-status-filter">
                <select id="patient-case-status-filter" className="patients-page__select" value={draft.caseStatus} onChange={(event) => setDraft({ ...draft, caseStatus: event.target.value })}>
                  <option value="all">All cases</option><option value="open">Open</option><option value="closed">Closed</option>
                </select>
              </Filter>
              <Filter label="Account status" htmlFor="patient-account-status-filter">
                <select id="patient-account-status-filter" className="patients-page__select" value={draft.accountStatus} onChange={(event) => setDraft({ ...draft, accountStatus: event.target.value })}>
                  <option value="all">All accounts</option><option value="active">Active</option><option value="disabled">Disabled</option>
                </select>
              </Filter>
              <div className="patients-page__filter patients-page__filterbar-actions">
                <span className="patients-page__label patients-page__label--spacer" aria-hidden="true">&nbsp;</span>
                <div className="patients-page__filter-actions">
                  <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit" onClick={() => setApplied({ ...draft, page: 1 })}><span className="pcd-btn__label">Apply</span></button>
                  <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => { setDraft(EMPTY); setApplied(EMPTY); }}><span className="pcd-btn__label">Clear</span></button>
                </div>
              </div>
            </div>
          </div>
        </section>

        <section className="patients-page__table-section tl-loading-table-anchor" aria-label="Patients table">
          <TableOverlay show={list.isFetching} />
          {rows.length === 0 && !list.isLoading ? (
            <EmptyState size="compact" icon={UsersIcon} title="No patients found" description={filtered ? 'Try adjusting your filters.' : 'Add a patient to get started.'} />
          ) : (
            <div className="patients-table-wrap admin-patients-table">
              <table className="patients-page__table">
                <thead>
                  <tr>
                    <th className="patients-page__col-patient">Patient</th>
                    <th className="patients-page__col-therapist">Assigned therapist</th>
                    <th className="patients-page__col-contact col-contact">Contact</th>
                    <th className="patients-page__col-status">Status</th>
                    <th className="patients-page__col-actions" aria-label="Actions" />
                  </tr>
                </thead>
                <tbody>
                  {rows.map((row) => {
                    const href = row.id ? `/admin-dashboard/patient-detail?patient=${encodeURIComponent(row.id)}` : null;
                    return (
                      <tr key={row.id ?? row.email} className="patients-page__row">
                        <td className="patients-page__col-patient">
                          <div className="patients-page__name">
                            <span className="patients-page__avatar" aria-hidden="true">{row.initials}</span>
                            <div className="patients-page__name-meta">
                              <p className="patients-page__name-title">{href ? <PanelLink to={href} className="patients-page__name-link">{row.name}</PanelLink> : row.name}</p>
                              <p className="patients-page__name-sub">{row.file_no}</p>
                            </div>
                          </div>
                        </td>
                        <td className="patients-page__col-therapist">
                          {row.therapist?.id ? (
                            <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.therapist.id)}`} className="patients-page__link">{row.therapist.name}</PanelLink>
                          ) : <span className="patients-page__muted">{row.therapist?.name || '—'}</span>}
                          {row.therapist?.type && <p className="patients-page__sub">{row.therapist.type}</p>}
                          {row.relationship_count > 1 && href && <PanelLink to={`${href}#assigned-therapists`} className="patients-page__more-therapists">+{row.relationship_count - 1} more</PanelLink>}
                        </td>
                        <td className="patients-page__col-contact col-contact">
                          <p className="patients-page__contact-email">{row.email}</p>
                          <p className="patients-page__contact-phone">{row.phone_display}{row.phone_kind && <span className="patients-page__contact-kind">{row.phone_kind}</span>}</p>
                        </td>
                        <td className="patients-page__col-status">
                          <div className="patients-page__status-badges">
                            <span className={`admin-dashboard__badge admin-dashboard__badge--${row.case_variant}`}>{row.case_status}</span>
                            <span className={`admin-dashboard__badge admin-dashboard__badge--${row.is_active ? 'success' : 'neutral'}`}>{row.is_active ? 'Active' : 'Disabled'}</span>
                          </div>
                        </td>
                        <td className="patients-page__col-actions">
                          {href && (
                            <div className="patients-page__row-actions" role="group">
                              <PanelLink to={href} className="pcd-icon-btn pcd-icon-btn--edit" aria-label="View details"><Icon name="eye" className="pcd-icon" /></PanelLink>
                              <PanelLink to={`${href}&edit=identity`} className="pcd-icon-btn pcd-icon-btn--edit" aria-label="Edit"><Icon name="pencil" className="pcd-icon" /></PanelLink>
                              <button type="button" className="pcd-icon-btn pcd-icon-btn--danger" aria-label="Unlink from therapist" onClick={() => { setUnlink(row); setUnlinkText(''); }}><Icon name="trash" className="pcd-icon" /></button>
                              <button type="button" className="pcd-icon-btn pcd-icon-btn--danger" aria-label="Permanently delete patient account" title="Permanently delete patient account" onClick={() => { setHard(row); setHardText(''); setGuardianAck(false); }}><XCircleIcon className="pcd-icon" /></button>
                            </div>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>
          )}
        </section>

        {meta && (
          <PaginationFooter total={meta.total} perPage={meta.per_page} currentPage={meta.current_page} hasMore={meta.current_page < meta.last_page} hasPrev={meta.current_page > 1} label="patients" onNext={() => setApplied({ ...applied, page: applied.page + 1 })} onPrev={() => setApplied({ ...applied, page: Math.max(1, applied.page - 1) })} />
        )}

        <AddPatientModal open={addOpen} onClose={() => setAddOpen(false)} onCreated={refresh} />

        <ConfirmModal title="Unlink patient?" subtitle="Type DELETE to confirm." dialogId="unlink-patient" open={unlink !== null} locked={unlinkMutation.isPending} onClose={() => setUnlink(null)} footer={
          <>
            <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setUnlink(null)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--danger" disabled={unlinkText !== 'DELETE' || unlinkMutation.isPending} onClick={() => unlink?.id && unlinkMutation.mutate(unlink.id)}>
              <BusyButton busy={unlinkMutation.isPending} idleLabel="Unlink" busyLabel="Unlinking…" />
            </button>
          </>
        }>
          <p className="tm-confirm-text">Remove <strong className="tm-confirm-name">{unlink?.name}</strong> from {unlink?.therapist?.name || 'this therapist'}?</p>
          <input className="tm-input" value={unlinkText} onChange={(event) => setUnlinkText(event.target.value)} placeholder="DELETE" aria-label="Type DELETE to confirm" />
        </ConfirmModal>

        <ConfirmModal title="Permanently delete patient?" subtitle="Type DELETE to confirm." dialogId="hard-delete-patient" open={hard !== null} locked={hardMutation.isPending} onClose={() => setHard(null)} footer={
          <>
            <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setHard(null)}>Cancel</button>
            <button type="button" className="tm-btn tm-btn--danger" disabled={hardText !== 'DELETE' || (deletion.data?.requires_guardian_ack && !guardianAck) || hardMutation.isPending} onClick={() => hard?.id && hardMutation.mutate(hard.id)}>
              <BusyButton busy={hardMutation.isPending} idleLabel="Delete account" busyLabel="Deleting…" />
            </button>
          </>
        }>
          <p className="tm-confirm-text">Delete <strong className="tm-confirm-name">{hard?.name}</strong> and the records listed below.</p>
          <ul>{(deletion.data?.lines ?? []).map((line) => <li key={line}>{line}</li>)}</ul>
          {deletion.data?.requires_guardian_ack && (
            <label className="tm-checkbox-label"><input type="checkbox" checked={guardianAck} onChange={(event) => setGuardianAck(event.target.checked)} /> This person is a guardian of other patients.</label>
          )}
          <input className="tm-input" value={hardText} onChange={(event) => setHardText(event.target.value)} placeholder="DELETE" aria-label="Type DELETE to confirm" />
        </ConfirmModal>
      </div>
    </PageFrame>
  );
}

function AddPatientModal({ open, onClose, onCreated }: { open: boolean; onClose: () => void; onCreated: () => void }) {
  const [phone, setPhone] = useState('');
  const [first, setFirst] = useState('');
  const [last, setLast] = useState('');
  const [dob, setDob] = useState('');
  const [email, setEmail] = useState('');
  const [gender, setGender] = useState('male');
  const [therapistQuery, setTherapistQuery] = useState('');
  const [therapistId, setTherapistId] = useState('');
  const [existingId, setExistingId] = useState('');
  const [results, setResults] = useState<Array<{ id: string; name: string; phone: string | null; email: string | null }>>([]);
  const [state, setState] = useState<'idle' | 'results' | 'notfound'>('idle');

  const suggestions = useQuery({
    queryKey: ['admin', 'patient-therapists', therapistQuery],
    enabled: open && therapistQuery.trim().length > 1,
    queryFn: async () => (await api.get<{ data: Array<{ id: string; name: string; type: string | null }> }>('/admin/patients/therapists', { params: { q: therapistQuery } })).data.data,
  });

  const search = useMutation({
    mutationFn: async () => (await api.post<{ data: { state: 'results' | 'notfound'; results: Array<{ id: string; name: string; phone: string | null; email: string | null }> } }>('/admin/patients/search', { phone, first_name: first, last_name: last, date_of_birth: dob, email })).data.data,
    onSuccess: (data) => { setState(data.state); setResults(data.results); setExistingId(''); },
    onError: (error) => toast({ title: 'Search failed', body: messageOf(error), status: 'danger' }),
  });

  const create = useMutation({
    mutationFn: async () => api.post('/admin/patients', {
      first_name: first, last_name: last, date_of_birth: dob, gender, email, phone, therapist_id: therapistId, existing_user_id: existingId || null, is_clinic_patient: true, is_private_patient: false,
    }),
    onSuccess: () => { toast({ title: 'Patient created', status: 'success' }); onClose(); onCreated(); },
    onError: (error) => toast({ title: 'Could not create patient', body: messageOf(error), status: 'danger' }),
  });

  return (
    <FormModal title="Add patient" subtitle="Search first, then link an existing person or create a new account." dialogId="add-patient" open={open} locked={create.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (state === 'idle') search.mutate(); else create.mutate(); }}>
        <label className="tm-label" htmlFor="add-phone">Phone</label>
        <input id="add-phone" className="tm-input" value={phone} onChange={(event) => setPhone(event.target.value)} />
        <label className="tm-label" htmlFor="add-first">First name</label>
        <input id="add-first" className="tm-input" value={first} onChange={(event) => setFirst(event.target.value)} />
        <label className="tm-label" htmlFor="add-last">Last name</label>
        <input id="add-last" className="tm-input" value={last} onChange={(event) => setLast(event.target.value)} />
        <label className="tm-label" htmlFor="add-dob">Date of birth</label>
        <input id="add-dob" type="date" className="tm-input" value={dob} onChange={(event) => setDob(event.target.value)} />
        <label className="tm-label" htmlFor="add-email">Email</label>
        <input id="add-email" type="email" className="tm-input" value={email} onChange={(event) => setEmail(event.target.value)} />
        <label className="tm-label" htmlFor="add-gender">Gender</label>
        <select id="add-gender" className="tm-input" value={gender} onChange={(event) => setGender(event.target.value)}><option value="male">Male</option><option value="female">Female</option></select>
        <label className="tm-label" htmlFor="add-therapist">Therapist</label>
        <input id="add-therapist" className="tm-input" value={therapistQuery} onChange={(event) => { setTherapistQuery(event.target.value); setTherapistId(''); }} placeholder="Search by name" />
        {(suggestions.data ?? []).length > 0 && therapistId === '' && (
          <ul className="notif-broadcast-suggestions">
            {(suggestions.data ?? []).map((item) => (
              <li key={item.id}><button type="button" className="notif-broadcast-suggestions__item" onClick={() => { setTherapistId(item.id); setTherapistQuery(item.name); }}>{item.name}{item.type ? ` · ${item.type}` : ''}</button></li>
            ))}
          </ul>
        )}
        {state === 'results' && (
          <ul>
            {results.map((item) => (
              <li key={item.id}><label className="tm-checkbox-label"><input type="radio" name="existing" checked={existingId === item.id} onChange={() => setExistingId(item.id)} /> {item.name} {item.phone ?? item.email ?? ''}</label></li>
            ))}
            <li><label className="tm-checkbox-label"><input type="radio" name="existing" checked={existingId === ''} onChange={() => setExistingId('')} /> Create a new patient</label></li>
          </ul>
        )}
        {state === 'notfound' && <p className="tm-hint">No matching person. Creating a new patient.</p>}
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" onClick={onClose}>Cancel</button>
          {state === 'idle' ? <button type="submit" className="tm-btn tm-btn--primary" disabled={search.isPending}>{search.isPending ? 'Searching…' : 'Search'}</button> : <button type="submit" className="tm-btn tm-btn--primary" disabled={create.isPending || therapistId === ''}>{create.isPending ? 'Saving…' : existingId ? 'Link patient' : 'Create patient'}</button>}
        </div>
      </form>
    </FormModal>
  );
}

function Stat({ label, value, meta, tone }: { label: string; value: number; meta: string; tone?: 'success' | 'info' | 'muted' }) {
  return (
    <article className="patients-page__stat">
      <div className="patients-page__stat-head">
        <p className="patients-page__stat-label">{label}</p>
        <span className={`patients-page__stat-icon${tone ? ` patients-page__stat-icon--${tone}` : ''}`} aria-hidden="true"><UsersIcon className="size-5" /></span>
      </div>
      <p className="patients-page__stat-value">{value.toLocaleString()}</p>
      <p className="patients-page__stat-meta">{meta}</p>
    </article>
  );
}

function Filter({ label, htmlFor, wide, children }: { label: string; htmlFor: string; wide?: boolean; children: ReactNode }) {
  return <div className={`patients-page__filter ${wide ? 'patients-page__filterbar-search' : 'patients-page__filterbar-select'}`}><label className="patients-page__label" htmlFor={htmlFor}>{label}</label>{children}</div>;
}

function csrf(): string {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

function messageOf(error: unknown): string {
  if (!isAxiosError(error)) return '';
  const bag = error.response?.data?.errors;
  if (bag && typeof bag === 'object') {
    const first = Object.values(bag as Record<string, string[]>)[0]?.[0];
    if (typeof first === 'string') return first;
  }
  return String(error.response?.data?.message ?? '');
}
