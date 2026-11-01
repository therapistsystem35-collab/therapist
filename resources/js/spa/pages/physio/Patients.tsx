import { useMemo, useState } from 'react';
import { AdjustmentsHorizontalIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { FormFieldError, fieldA11y } from '../../components/form/FormFieldError';
import { BusyButton } from '../../components/loading/BusyButton';
import { TableOverlay } from '../../components/loading/TableOverlay';
import { FormModal } from '../../components/modal/FormModal';
import { EmptyState } from '../../components/ui/EmptyState';
import { PaginationFooter } from '../../components/ui/PaginationFooter';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { formatNumber } from '../../lib/format';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { physioBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import { UsersIcon } from '@heroicons/react/24/outline';

type PatientRow = {
  id: string;
  name: string;
  initials: string;
  phone: string;
  email: string | null;
  portal_label: string;
  portal_variant: string;
  has_open_case: boolean;
  is_pinned: boolean;
};

type ListResponse = {
  data: PatientRow[];
  meta: { per_page: number; total: number; next_cursor: string | null; prev_cursor: string | null; has_more: boolean; has_prev: boolean };
  stats: { caseload: number; open_cases: number; closed_cases: number; pinned_count: number; pin_limit: number };
  pin_sort: boolean;
  phone_countries: PhoneCountryOption[];
};

type SearchHit = {
  encrypted_user_id: string;
  full_name: string;
  initials: string;
  phone: string | null;
  email: string | null;
  already_mine: boolean;
  profile_url: string | null;
};

type AddForm = {
  addForm_phone: string;
  addForm_email: string;
  addForm_firstName: string;
  addForm_middleName: string;
  addForm_lastName: string;
  addForm_dob: string;
  addForm_gender: string;
  addForm_isClinicPatient: boolean;
  addForm_isPrivatePatient: boolean;
  addForm_hasGuardian: boolean;
  addForm_guardianFirstName: string;
  addForm_guardianLastName: string;
  addForm_guardianPhone: string;
  addForm_guardianRelationship: string;
};

const blankForm = (): AddForm => ({
  addForm_phone: '',
  addForm_email: '',
  addForm_firstName: '',
  addForm_middleName: '',
  addForm_lastName: '',
  addForm_dob: '',
  addForm_gender: '',
  addForm_isClinicPatient: true,
  addForm_isPrivatePatient: false,
  addForm_hasGuardian: false,
  addForm_guardianFirstName: '',
  addForm_guardianLastName: '',
  addForm_guardianPhone: '',
  addForm_guardianRelationship: '',
});

function PushPin({ outline }: { outline?: boolean }) {
  return (
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" className={`physio-patients-pin-btn__icon${outline ? ' physio-patients-pin-btn__icon--outline' : ''}`}>
      <g transform="rotate(45 12 12)">
        <rect x="6.5" y="1.5" width="11" height="3.25" rx="0.6" />
        <rect x="9.25" y="4.75" width="5.5" height="2.75" />
        <rect x="5.25" y="7.5" width="13.5" height="4.5" rx="0.7" />
        <path d="M10.85 12h2.3L12.65 22.25a.7.7 0 0 1-1.4 0L10.85 12Z" />
      </g>
    </svg>
  );
}

export function PhysioPatientsPage() {
  usePageMeta({ title: 'Patients', breadcrumbs: [{ url: null, label: 'Patients' }] });
  usePageStyles({
    page: ['css/filament/Physio/Pages/patients.css'],
    bundles: physioBundleStyles('PatientsList'),
  });
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const [params, setParams] = useSearchParams();
  const applied = {
    q: params.get('q') ?? '',
    case: params.get('case') ?? 'all',
    account: params.get('account') ?? 'all',
    practice: params.get('practice') ?? 'all',
  };
  const [draft, setDraft] = useState(applied);
  const [cursor, setCursor] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [modalOpen, setModalOpen] = useState(false);
  const [form, setForm] = useState<AddForm>(blankForm());
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [searchState, setSearchState] = useState<'idle' | 'results' | 'toomany' | 'notfound'>('idle');
  const [hits, setHits] = useState<SearchHit[]>([]);

  const list = useQuery({
    queryKey: queryKeys.physio.patients({ ...applied, cursor: cursor ?? '' }),
    queryFn: async () => (await api.get<ListResponse>('/physio/patients', {
      params: {
        q: applied.q,
        case: applied.case,
        account: applied.account,
        practice: applied.practice,
        cursor: cursor ?? undefined,
      },
    })).data,
  });

  const rows = list.data?.data ?? [];
  const pinned = list.data?.pin_sort ? rows.filter((row) => row.is_pinned) : [];
  const rest = list.data?.pin_sort ? rows.filter((row) => !row.is_pinned) : rows;
  const filtersActive = applied.q.trim().length >= 2 || applied.case !== 'all' || applied.account !== 'all' || applied.practice !== 'all';
  const activeFilterCount = [applied.case, applied.account, applied.practice].filter((value) => value !== 'all' && value !== '').length;
  const pinLimit = list.data?.stats.pin_limit ?? 10;
  const pinnedCount = list.data?.stats.pinned_count ?? 0;

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['physio', 'patients'] });

  const pin = useMutation({
    mutationFn: async (id: string) => api.post(`/physio/patients/${encodeURIComponent(id)}/pin`),
    onSuccess: refresh,
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not update the pin.', status: 'danger' }),
  });

  const reorder = useMutation({
    mutationFn: async (ids: string[]) => api.post('/physio/patients/pins', { ids }),
    onSuccess: refresh,
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not save pinned order. Refreshing the list.', status: 'danger' }),
  });

  const search = useMutation({
    mutationFn: async () => (await api.post<{ state: 'results' | 'toomany' | 'notfound'; results: SearchHit[] }>('/physio/patients/search', form)).data,
    onSuccess: (data) => {
      setErrors({});
      setSearchState(data.state);
      setHits(data.results ?? []);
    },
    onError: (error) => setErrors(axiosFieldErrors(error)),
  });

  const create = useMutation({
    mutationFn: async (input: { path: '/physio/patients' | '/physio/patients/link'; userId?: string }) => (await api.post<{ data: { id: string; message: string } }>(input.path, input.userId ? { ...form, encrypted_user_id: input.userId } : form)).data,
    onSuccess: (data) => {
      toast({ title: data.data.message, status: 'success' });
      setModalOpen(false);
      refresh();
      navigate(`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(data.data.id)}`);
    },
    onError: (error) => {
      setErrors(axiosFieldErrors(error));
      const message = axiosMessage(error);
      if (message) toast({ title: message, status: 'danger' });
    },
  });

  const busy = search.isPending || create.isPending;

  function apply() {
    const next = new URLSearchParams();
    if (draft.q.trim() !== '') next.set('q', draft.q.trim() === '*' ? '' : draft.q.trim());
    if (draft.case !== 'all') next.set('case', draft.case);
    if (draft.account !== 'all') next.set('account', draft.account);
    if (draft.practice !== 'all') next.set('practice', draft.practice);
    setCursor(null);
    setPage(1);
    setParams(next);
  }

  function clear() {
    const empty = { q: '', case: 'all', account: 'all', practice: 'all' };
    setDraft(empty);
    setCursor(null);
    setPage(1);
    setParams(new URLSearchParams());
  }

  function openProfile(id: string) {
    navigate(`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(id)}`);
  }

  function onDrop(targetId: string, sourceId: string) {
    if (!list.data?.pin_sort || sourceId === targetId) return;
    const ids = pinned.map((row) => row.id);
    const from = ids.indexOf(sourceId);
    const to = ids.indexOf(targetId);
    if (from < 0 || to < 0) return;
    ids.splice(from, 1);
    ids.splice(to, 0, sourceId);
    reorder.mutate(ids);
  }

  const offset = (page - 1) * (list.data?.meta.per_page ?? 20);
  const ordered = useMemo(() => [...pinned, ...rest], [pinned, rest]);

  function rowCells(row: PatientRow, number: number, draggable: boolean) {
    const pinDisabled = !row.is_pinned && pinnedCount >= pinLimit;
    return (
      <tr
        key={row.id}
        className={`physio-patients-row patient-row ${row.is_pinned ? 'physio-patients-row--pinned' : ''}${draggable ? ' physio-patients-row--draggable' : ''}`}
        role="link"
        tabIndex={0}
        draggable={draggable}
        aria-label={`View details for ${row.name}`}
        onClick={() => openProfile(row.id)}
        onKeyDown={(event) => {
          if (event.key === 'Enter') openProfile(row.id);
        }}
        onDragStart={(event) => event.dataTransfer.setData('text/plain', row.id)}
        onDragOver={(event) => {
          if (draggable) event.preventDefault();
        }}
        onDrop={(event) => {
          event.preventDefault();
          onDrop(row.id, event.dataTransfer.getData('text/plain'));
        }}
      >
        <td className="physio-patients-col physio-patients-col--nb"><span className="physio-patients-nb">{number}</span></td>
        <td className="physio-patients-col physio-patients-col--name">
          <div className="physio-patients-name-cell">
            <span className="physio-patients-avatar" aria-hidden="true">{row.initials}</span>
            <span className="physio-patients-name-text">{row.name}</span>
          </div>
        </td>
        <td className="physio-patients-col physio-patients-col--phone"><span className="physio-patients-phone-cell">{row.phone}</span></td>
        <td className="physio-patients-col physio-patients-col--email hidden xl:table-cell">
          {row.email ? <span className="physio-patients-email-text">{row.email}</span> : <span className="physio-patients-email-empty">—</span>}
        </td>
        <td className="physio-patients-col physio-patients-col--portal">
          <span className={`physio-patients-status-badge physio-patients-status-badge--account-${row.portal_variant}`} title="Portal status">{row.portal_label}</span>
        </td>
        <td className="physio-patients-col physio-patients-col--case">
          <span className={`physio-patients-status-badge physio-patients-status-badge--case-${row.has_open_case ? 'open' : 'closed'}`} title="Case status">{row.has_open_case ? 'Open' : 'Closed'}</span>
        </td>
        <td className="physio-patients-col physio-patients-col--pin row-action">
          <button
            type="button"
            className={`physio-patients-pin-btn ${row.is_pinned ? 'physio-patients-pin-btn--active' : ''}`}
            disabled={pinDisabled || pin.isPending}
            title={pinDisabled ? 'Maximum 10 pinned patients' : row.is_pinned ? 'Unpin patient' : 'Pin patient'}
            aria-label={row.is_pinned ? 'Unpin patient' : 'Pin patient'}
            aria-pressed={row.is_pinned}
            onClick={(event) => {
              event.stopPropagation();
              pin.mutate(row.id);
            }}
          >
            <PushPin outline={!row.is_pinned} />
          </button>
        </td>
      </tr>
    );
  }

  return (
    <div className="physio-patients-layout patients-page fi-not-prose">
      <header className="patients-page__header physio-patients-header">
        <div className="physio-patients-header__row">
          <div className="patients-page__header-text">
            <h1 className="patients-page__heading">Patients</h1>
            <p className="patients-page__subheading">Search, filter, and access patient records quickly.</p>
          </div>
          <button type="button" className="physio-patients-btn physio-patients-btn--primary" onClick={() => { setForm(blankForm()); setErrors({}); setSearchState('idle'); setHits([]); setModalOpen(true); }}>
            <PlusMark />
            <span>Add patient</span>
          </button>
        </div>
      </header>

      <section className={`physio-patients-toolbar${filtersOpen ? ' patient-filters-open' : ''}`} aria-label="Patient search and filters">
        <div className="physio-patients-filterbar">
          <div className="physio-patients-filterbar__search">
            <svg className="physio-patients-filterbar__search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
              <path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <input
              type="search"
              id="patient-filter"
              placeholder="Name, phone, or email…"
              aria-label="Search patients"
              autoComplete="off"
              className="physio-patients-filterbar__input"
              value={draft.q}
              aria-describedby={draft.q.trim().length === 1 ? 'patient-filter-hint' : undefined}
              onChange={(event) => setDraft({ ...draft, q: event.target.value })}
              onKeyDown={(event) => {
                if (event.key === 'Enter') {
                  event.preventDefault();
                  apply();
                }
              }}
            />
            {draft.q.trim().length === 1 ? <p id="patient-filter-hint" className="physio-patients-filterbar__hint">Type at least 2 characters to filter</p> : null}
          </div>
          <button type="button" className="patient-mobile-filter-toggle" aria-expanded={filtersOpen} aria-controls="patient-case-filter-group patient-portal-filter-group patient-practice-filter-group" onClick={() => setFiltersOpen((open) => !open)}>
            <AdjustmentsHorizontalIcon className="size-4" aria-hidden="true" />
            Filters {activeFilterCount > 0 ? <span>({activeFilterCount})</span> : null}
          </button>
          <FilterSelect id="physio-patient-case-status-filter" groupId="patient-case-filter-group" label="Case status" value={draft.case} onChange={(caseStatus) => setDraft({ ...draft, case: caseStatus })} options={[['all', 'All cases'], ['open', 'Open'], ['closed', 'Closed']]} />
          <FilterSelect id="physio-patient-account-status-filter" groupId="patient-portal-filter-group" label="Portal status" value={draft.account} onChange={(account) => setDraft({ ...draft, account })} options={[['all', 'All portals'], ['active', 'Active'], ['not_activated', 'Not activated']]} />
          <FilterSelect id="physio-patient-practice-type-filter" groupId="patient-practice-filter-group" label="Practice type" value={draft.practice} onChange={(practice) => setDraft({ ...draft, practice })} options={[['all', 'All'], ['clinic', 'Clinic'], ['private', 'Private'], ['both', 'Both']]} />
          <div className="physio-patients-filterbar__actions">
            <span className="physio-patients-filterbar__label physio-patients-filterbar__label--spacer" aria-hidden="true">&nbsp;</span>
            <div className="physio-patients-filterbar__action-buttons">
              <button type="button" className="physio-patients-filterbar__btn physio-patients-filterbar__btn--white" disabled={list.isFetching} onClick={apply}>Apply</button>
              <button type="button" className="physio-patients-filterbar__btn physio-patients-filterbar__btn--white" disabled={list.isFetching} onClick={clear}>Clear</button>
            </div>
          </div>
        </div>
      </section>

      <div className="physio-patients-table-card tl-loading-table-anchor">
        <TableOverlay show={list.isFetching} />
        <div className="physio-patients-table-meta" aria-label="Caseload summary">
          <span className="physio-patients-table-meta__item"><span className="physio-patients-table-meta__label">Patients</span><span className="physio-patients-table-meta__value">{formatNumber(list.data?.stats.caseload ?? 0)}</span></span>
          <span className="physio-patients-table-meta__sep" aria-hidden="true">·</span>
          <span className="physio-patients-table-meta__item"><span className="physio-patients-table-meta__label">Open cases</span><span className="physio-patients-table-meta__value physio-patients-table-meta__value--open">{formatNumber(list.data?.stats.open_cases ?? 0)}</span></span>
          <span className="physio-patients-table-meta__sep" aria-hidden="true">·</span>
          <span className="physio-patients-table-meta__item"><span className="physio-patients-table-meta__label">Closed cases</span><span className="physio-patients-table-meta__value physio-patients-table-meta__value--closed">{formatNumber(list.data?.stats.closed_cases ?? 0)}</span></span>
          {filtersActive ? (
            <>
              <span className="physio-patients-table-meta__sep" aria-hidden="true">·</span>
              <span className="physio-patients-table-meta__item"><span className="physio-patients-table-meta__label">Showing</span><span className="physio-patients-table-meta__value">{formatNumber(list.data?.meta.total ?? 0)}</span></span>
            </>
          ) : null}
        </div>
        <div className="physio-patients-table-scroll">
          <table className="physio-patients-table hidden lg:table w-full">
            <thead>
              <tr>
                <th className="physio-patients-col physio-patients-col--nb" scope="col">NB</th>
                <th className="physio-patients-col physio-patients-col--name" scope="col">Name</th>
                <th className="physio-patients-col physio-patients-col--phone" scope="col">Phone</th>
                <th className="physio-patients-col physio-patients-col--email hidden xl:table-cell" scope="col">Email</th>
                <th className="physio-patients-col physio-patients-col--portal" scope="col">Portal</th>
                <th className="physio-patients-col physio-patients-col--case" scope="col">Case</th>
                <th className="physio-patients-col physio-patients-col--pin" scope="col"><span className="sr-only">Pin</span></th>
              </tr>
            </thead>
            {ordered.length === 0 && list.isSuccess ? (
              <tbody className="physio-patients-table__body">
                <tr className="physio-patients-empty-row">
                  <td className="physio-patients-empty-cell" colSpan={7}>
                    <EmptyState
                      size="compact"
                      icon={UsersIcon}
                      title={filtersActive ? 'No patients match the current filters.' : 'No patients yet.'}
                      description={filtersActive ? 'Try clearing the search or filters.' : 'Click + Add Patient to register your first patient.'}
                    />
                  </td>
                </tr>
              </tbody>
            ) : (
              <>
                {pinned.length > 0 ? <tbody className="physio-patients-table__body physio-patients-table__body--pinned">{pinned.map((row, index) => rowCells(row, offset + index + 1, true))}</tbody> : null}
                <tbody className="physio-patients-table__body">{rest.map((row, index) => rowCells(row, offset + pinned.length + index + 1, false))}</tbody>
              </>
            )}
          </table>
        </div>
        <div className="lg:hidden">
          {ordered.length === 0 && list.isSuccess ? (
            <EmptyState size="compact" icon={UsersIcon} title={filtersActive ? 'No patients match the current filters.' : 'No patients yet.'} description={filtersActive ? 'Try clearing the search or filters.' : 'Click + Add Patient to register your first patient.'} />
          ) : ordered.map((row) => (
            <div key={row.id} className={`patient-mobile-card flex flex-col ${row.is_pinned ? 'patient-mobile-card--pinned' : ''}`}>
              <div className="flex items-start gap-3">
                <span className="flex-shrink-0 w-10 h-10 rounded-full bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-400 flex items-center justify-center text-sm font-semibold" aria-hidden="true">{row.initials}</span>
                <div className="flex-1 min-w-0">
                  <button type="button" className="patient-mobile-card__name" onClick={() => openProfile(row.id)}>{row.name}</button>
                  <p className="patient-mobile-card__phone">{row.phone}</p>
                </div>
              </div>
            </div>
          ))}
        </div>
        <PaginationFooter
          total={list.data?.meta.total ?? 0}
          perPage={list.data?.meta.per_page ?? 20}
          currentPage={page}
          hasMore={list.data?.meta.has_more ?? false}
          hasPrev={list.data?.meta.has_prev ?? false}
          label="patients"
          busy={list.isFetching}
          onNext={() => {
            if (!list.data?.meta.next_cursor) return;
            setCursor(list.data.meta.next_cursor);
            setPage((current) => current + 1);
          }}
          onPrev={() => {
            if (!list.data?.meta.prev_cursor) return;
            setCursor(list.data.meta.prev_cursor);
            setPage((current) => Math.max(1, current - 1));
          }}
        />
      </div>

      <FormModal
        title="Add patient"
        titleHelp="Search needs a phone or any 2 fields. To create, enter first name, last name, and phone — or a complete guardian set when guardian is enabled."
        dialogId="ap"
        open={modalOpen}
        locked={busy}
        onClose={() => setModalOpen(false)}
      >
        {errors.addForm_phone ? <p className="tm-error tm-error--banner" role="alert">{errors.addForm_phone}</p> : null}
        <fieldset className="tm-form-body" disabled={busy}>
          <div className="tm-section">
            <p className="tm-section__title">Patient information</p>
            <div className="tm-grid">
              <div className="tm-field">
                <label className="tm-label" htmlFor="ap-phone">Phone</label>
                <PhoneCountryInput id="ap-phone" options={list.data?.phone_countries ?? []} value={form.addForm_phone} className={errors.addForm_phone ? 'tm-input is-invalid' : 'tm-input'} placeholder="81 234 567" errorKey="addForm_phone" error={errors.addForm_phone} onChange={(phone) => setForm({ ...form, addForm_phone: phone })} />
              </div>
              <div className="tm-field">
                <label className="tm-label" htmlFor="ap-email">Email</label>
                <input id="ap-email" className={errors.addForm_email ? 'tm-input is-invalid' : 'tm-input'} value={form.addForm_email} {...fieldA11y('addForm_email', errors.addForm_email)} onChange={(event) => setForm({ ...form, addForm_email: event.target.value })} />
                <FormFieldError field="addForm_email" error={errors.addForm_email} />
              </div>
              <div className="tm-field">
                <label className="tm-label" htmlFor="ap-first">First name</label>
                <input id="ap-first" className={errors.addForm_firstName ? 'tm-input is-invalid' : 'tm-input'} value={form.addForm_firstName} {...fieldA11y('addForm_firstName', errors.addForm_firstName)} onChange={(event) => setForm({ ...form, addForm_firstName: event.target.value })} />
                <FormFieldError field="addForm_firstName" error={errors.addForm_firstName} />
              </div>
              <div className="tm-field">
                <label className="tm-label" htmlFor="ap-middle">Middle name</label>
                <input id="ap-middle" className="tm-input" value={form.addForm_middleName} onChange={(event) => setForm({ ...form, addForm_middleName: event.target.value })} />
              </div>
              <div className="tm-field">
                <label className="tm-label" htmlFor="ap-last">Last name</label>
                <input id="ap-last" className={errors.addForm_lastName ? 'tm-input is-invalid' : 'tm-input'} value={form.addForm_lastName} {...fieldA11y('addForm_lastName', errors.addForm_lastName)} onChange={(event) => setForm({ ...form, addForm_lastName: event.target.value })} />
                <FormFieldError field="addForm_lastName" error={errors.addForm_lastName} />
              </div>
              <div className="tm-field">
                <label className="tm-label" htmlFor="ap-dob">Date of birth</label>
                <input id="ap-dob" type="date" className="tm-input" value={form.addForm_dob} onChange={(event) => setForm({ ...form, addForm_dob: event.target.value })} />
              </div>
              <div className="tm-field">
                <label className="tm-label" htmlFor="ap-gender">Gender</label>
                <select id="ap-gender" className="tm-input" value={form.addForm_gender} onChange={(event) => setForm({ ...form, addForm_gender: event.target.value })}>
                  <option value="">Select</option>
                  <option value="male">Male</option>
                  <option value="female">Female</option>
                </select>
              </div>
              <div className="tm-field tm-field--full">
                <span className="tm-label">Practice setting</span>
                <div className={`tm-practice-check-group${errors.addForm_isClinicPatient ? ' is-invalid' : ''}`}>
                  <label><input type="checkbox" checked={form.addForm_isClinicPatient} onChange={(event) => setForm({ ...form, addForm_isClinicPatient: event.target.checked })} /> Clinic</label>
                  <label><input type="checkbox" checked={form.addForm_isPrivatePatient} onChange={(event) => setForm({ ...form, addForm_isPrivatePatient: event.target.checked })} /> Private</label>
                </div>
                <FormFieldError field="addForm_isClinicPatient" error={errors.addForm_isClinicPatient} />
              </div>
              <div className="tm-field tm-field--full">
                <label><input type="checkbox" checked={form.addForm_hasGuardian} onChange={(event) => setForm({ ...form, addForm_hasGuardian: event.target.checked })} /> Guardian</label>
              </div>
              {form.addForm_hasGuardian ? (
                <>
                  <div className="tm-field">
                    <label className="tm-label" htmlFor="ap-g-first">Guardian first name</label>
                    <input id="ap-g-first" className="tm-input" value={form.addForm_guardianFirstName} onChange={(event) => setForm({ ...form, addForm_guardianFirstName: event.target.value })} />
                  </div>
                  <div className="tm-field">
                    <label className="tm-label" htmlFor="ap-g-last">Guardian last name</label>
                    <input id="ap-g-last" className="tm-input" value={form.addForm_guardianLastName} onChange={(event) => setForm({ ...form, addForm_guardianLastName: event.target.value })} />
                  </div>
                  <div className="tm-field">
                    <label className="tm-label" htmlFor="ap-g-phone">Guardian phone</label>
                    <PhoneCountryInput id="ap-g-phone" options={list.data?.phone_countries ?? []} value={form.addForm_guardianPhone} className="tm-input" blurSync errorKey="addForm_guardianPhone" error={errors.addForm_guardianPhone} onChange={(phone) => setForm({ ...form, addForm_guardianPhone: phone })} />
                  </div>
                  <div className="tm-field">
                    <label className="tm-label" htmlFor="ap-g-rel">Relationship</label>
                    <select id="ap-g-rel" className="tm-input" value={form.addForm_guardianRelationship} onChange={(event) => setForm({ ...form, addForm_guardianRelationship: event.target.value })}>
                      <option value="">Select</option>
                      {['mother', 'father', 'legal guardian', 'grandparent', 'sibling', 'other'].map((value) => <option key={value} value={value}>{value}</option>)}
                    </select>
                  </div>
                </>
              ) : null}
            </div>
          </div>
          {searchState === 'results' ? (
            <div className="tm-section">
              <p className="tm-section__title">Matching records</p>
              {hits.map((hit) => (
                <div key={hit.encrypted_user_id} className="tm-prefill-card">
                  <div className="tm-prefill-card__avatar" aria-hidden="true">{hit.initials}</div>
                  <div className="tm-prefill-card__body">
                    <div className="tm-prefill-card__name">{hit.full_name}</div>
                    <div className="tm-prefill-card__meta">{hit.phone} {hit.email}</div>
                  </div>
                  {hit.already_mine ? <span>Already on your list</span> : (
                    <button type="button" className="tm-btn tm-btn--primary" onClick={() => create.mutate({ path: '/physio/patients/link', userId: hit.encrypted_user_id })}>Add to my list</button>
                  )}
                </div>
              ))}
              <button type="button" className="tm-btn tm-btn--secondary" onClick={() => setSearchState('notfound')}>None of these — create new</button>
            </div>
          ) : null}
          {searchState === 'toomany' ? <p className="tm-hint">Too many matches. Add another detail and search again.</p> : null}
          {searchState === 'notfound' ? <p className="tm-hint">No matching record. You can create a new patient with these details.</p> : null}
          <div className="tm-footer">
            {searchState === 'idle' || searchState === 'toomany' ? (
              <button type="button" className="tm-btn tm-btn--primary" disabled={busy} onClick={() => search.mutate()}>
                <BusyButton busy={search.isPending} idleLabel="Search" busyLabel="Searching…" />
              </button>
            ) : (
              <button type="button" className="tm-btn tm-btn--cancel" disabled={busy} onClick={() => { setSearchState('idle'); setHits([]); }}>← Search again</button>
            )}
            {searchState === 'notfound' ? (
              <button type="button" className="tm-btn tm-btn--primary" disabled={busy} onClick={() => create.mutate({ path: '/physio/patients' })}>
                <BusyButton busy={create.isPending} idleLabel="Create new patient" busyLabel="Creating…" />
              </button>
            ) : null}
          </div>
        </fieldset>
      </FormModal>
    </div>
  );
}

function PlusMark() {
  return (
    <svg className="physio-patients-btn__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
      <path d="M12 4.5v15m7.5-7.5h-15" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

function FilterSelect({ id, groupId, label, value, onChange, options }: { id: string; groupId: string; label: string; value: string; onChange: (value: string) => void; options: Array<[string, string]> }) {
  return (
    <div id={groupId} className="physio-patients-filterbar__select-wrap">
      <label className="physio-patients-filterbar__label" htmlFor={id}>{label}</label>
      <select id={id} className="physio-patients-filterbar__select" value={value} onChange={(event) => onChange(event.target.value)}>
        {options.map(([optionValue, optionLabel]) => <option key={optionValue} value={optionValue}>{optionLabel}</option>)}
      </select>
    </div>
  );
}
