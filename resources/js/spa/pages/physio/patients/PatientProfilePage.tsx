import { useEffect, useMemo, useState } from 'react';
import {
  BellIcon,
  BellSlashIcon,
  CalendarDaysIcon,
  CheckIcon,
  ChevronDownIcon,
  ClipboardDocumentIcon,
  EllipsisVerticalIcon,
  EyeIcon,
  FolderIcon,
  ArrowDownTrayIcon,
  LinkSlashIcon,
  MagnifyingGlassIcon,
  PaperAirplaneIcon,
  PencilIcon,
  PlusIcon,
} from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Breadcrumb } from '../../../components/ui/Breadcrumb';
import { BusyButton } from '../../../components/loading/BusyButton';
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { FormModal } from '../../../components/modal/FormModal';
import { EmptyState } from '../../../components/ui/EmptyState';
import { PaginationFooter } from '../../../components/ui/PaginationFooter';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { PanelLink } from '../../../lib/navigation/PanelLink';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { toast } from '../../../lib/toast/toast';

type CaseRow = {
  id: string;
  title: string;
  cause: string | null;
  body_area: string | null;
  severity: string | null;
  status: string;
  injury_date: string | null;
  end_date: string | null;
  diagnose: string | null;
  injury_type: string | null;
  notes: string | null;
  discharge_summary: string | null;
  assessment: string;
  closed: boolean;
  href: string;
};

type Profile = {
  patient_id: string;
  name: string;
  initials: string;
  file_no: string | null;
  reminders_enabled: boolean;
  reminders_locked_by: string | null;
  can_remove: boolean;
  activation: { can_send: boolean; can_resend: boolean; phone: string };
  age: string | null;
  gender: string | null;
  phone: string | null;
  email: string | null;
  active_cases: number;
  total_cases: number;
  next_appointment: { date: string; time: string | null } | null;
  folders: { key: string; href: string; title: string; count: string; filled: boolean; desc: string }[];
  links: { appointments: string; patients: string };
  cases: CaseRow[];
  body_areas: string[];
};

type DocFile = { id: string; kind: string; name: string; category: string | null; size: string; date: string; can_delete: boolean };
type DocGroup = { key: string; title: string; open: boolean; files: DocFile[] };

type BookingOptions = {
  name: string;
  initials: string;
  file_no: string | null;
  reminders_enabled: boolean;
  locations: { id: string; name: string }[];
  default_location_id: string;
  durations: Record<string, string>;
  types: Record<string, string>;
};

const SEVERITY: Record<string, string> = { mild: 'Mild', moderate: 'Moderate', severe: 'Severe' };

function CaseStatus({ status, className = '' }: { status: string; className?: string }) {
  const extra = className === '' ? '' : ` ${className}`;
  if (status === 'active') {
    return <span className={`pp-case-status pp-case-status--active inline-flex items-center gap-1.5 text-xs font-medium${extra}`}><span className="pp-case-status__dot size-1.5 rounded-full inline-block" />Active</span>;
  }
  if (status === 'on_hold') {
    return <span className={`inline-flex items-center gap-1.5 text-xs font-medium text-amber-700${extra}`}><span className="size-1.5 rounded-full bg-amber-500 inline-block" />On Hold</span>;
  }
  return <span className={`inline-flex items-center gap-1.5 text-xs font-medium text-gray-500${extra}`}><span className="size-1.5 rounded-full bg-gray-400 inline-block" />Closed</span>;
}

function blankCase(today: string): Record<string, string> {
  return { title: '', body_area: '', severity: '', injury_type: '', cause: '', injury_date: today, diagnose: '', notes: '', discharge_summary: '', status: 'active', end_date: '' };
}

export function PatientProfilePage() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const patientId = params.get('patient_id') ?? '';
  const queryClient = useQueryClient();
  const profile = useQuery({
    queryKey: queryKeys.physio.patientProfile(patientId),
    queryFn: async () => (await api.get<Profile>(`/physio/patients/${encodeURIComponent(patientId)}/profile`)).data,
    enabled: patientId !== '',
  });
  const data = profile.data;
  usePageMeta({
    title: data?.name || 'Patient',
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: 'Patients' },
      { url: null, label: data?.name || 'Patient' },
    ],
  });

  const [infoOpen, setInfoOpen] = useState(() => window.matchMedia('(min-width: 768px)').matches);
  const [casesOpen, setCasesOpen] = useState(true);
  const [menuOpen, setMenuOpen] = useState(false);
  const [copied, setCopied] = useState(false);
  const [caseSearch, setCaseSearch] = useState('');
  const [casePage, setCasePage] = useState(1);
  const [createOpen, setCreateOpen] = useState(false);
  const [editOpen, setEditOpen] = useState(false);
  const [editing, setEditing] = useState<CaseRow | null>(null);
  const [caseForm, setCaseForm] = useState(blankCase(new Date().toISOString().slice(0, 10)));
  const [caseErrors, setCaseErrors] = useState<Record<string, string>>({});
  const [remindersOpen, setRemindersOpen] = useState(false);
  const [remindersNext, setRemindersNext] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [deleteText, setDeleteText] = useState('');
  const [blocked, setBlocked] = useState<string[]>([]);
  const [activationOpen, setActivationOpen] = useState(false);
  const [docsOpen, setDocsOpen] = useState(false);
  const [exportOpen, setExportOpen] = useState(false);
  const [exportScope, setExportScope] = useState<'full' | 'cases'>('full');
  const [bookingOpen, setBookingOpen] = useState(false);

  useEffect(() => {
    if (window.location.hash === '#section-cases') {
      document.getElementById('section-cases')?.scrollIntoView({ behavior: 'smooth' });
    }
  }, [data?.patient_id]);

  const refresh = () => queryClient.invalidateQueries({ queryKey: queryKeys.physio.patientProfile(patientId) });

  const saveCase = useMutation({
    mutationFn: async (mode: 'create' | 'edit') => {
      const body = { caseForm };
      if (mode === 'create') {
        return (await api.post(`/physio/patients/${encodeURIComponent(patientId)}/cases`, body)).data;
      }
      return (await api.put(`/physio/patients/${encodeURIComponent(patientId)}/cases/${encodeURIComponent(editing?.id ?? '')}`, body)).data;
    },
    onSuccess: (_data, mode) => {
      toast({ title: mode === 'create' ? 'Case created' : 'Case updated', status: 'success' });
      setCreateOpen(false);
      setEditOpen(false);
      setCaseErrors({});
      refresh();
    },
    onError: (error) => {
      setCaseErrors(axiosFieldErrors(error));
      const message = axiosMessage(error);
      if (message) toast({ title: message, status: 'danger' });
    },
  });

  const reminders = useMutation({
    mutationFn: async (enabled: boolean) => (await api.put(`/physio/patients/${encodeURIComponent(patientId)}/reminders`, { enabled })).data,
    onSuccess: (body) => {
      toast({ title: body.data.message, status: 'success' });
      setRemindersOpen(false);
      refresh();
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not update reminders.', status: 'danger' }),
  });

  const unlink = useMutation({
    mutationFn: async () => api.post(`/physio/patients/${encodeURIComponent(patientId)}/unlink`, { confirm: 'DELETE' }),
    onSuccess: () => {
      toast({ title: 'Patient removed from your list.', status: 'success' });
      window.location.assign('/physio-dashboard/patients');
    },
    onError: (error) => {
      const reasons = (error as { response?: { data?: { reasons?: string[] } } }).response?.data?.reasons;
      if (reasons && reasons.length > 0) {
        setDeleteOpen(false);
        setBlocked(reasons);
        return;
      }
      toast({ title: axiosMessage(error) || 'Could not remove this patient.', status: 'danger' });
    },
  });

  const activation = useMutation({
    mutationFn: async () => (await api.post(`/physio/patients/${encodeURIComponent(patientId)}/activation`)).data,
    onSuccess: (body) => {
      toast({ title: body.data.message, body: body.data.detail, status: 'success' });
      setActivationOpen(false);
      refresh();
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not send the activation link.', status: 'danger' }),
  });

  const filtered = useMemo(() => {
    const term = caseSearch.trim().toLowerCase();
    const cases = data?.cases ?? [];
    if (term === '') return cases;
    return cases.filter((row) => row.title.toLowerCase().includes(term));
  }, [data?.cases, caseSearch]);
  const pageSize = 10;
  const pageCount = Math.max(1, Math.ceil(filtered.length / pageSize));
  const pageRows = filtered.slice((casePage - 1) * pageSize, casePage * pageSize);

  const beginEdit = (row: CaseRow): void => {
    setEditing(row);
    setCaseForm({ title: row.title, body_area: row.body_area ?? '', severity: row.severity ?? '', injury_type: row.injury_type ?? '', cause: row.cause ?? '', injury_date: row.injury_date ?? '', diagnose: row.diagnose ?? '', notes: row.notes ?? '', discharge_summary: row.discharge_summary ?? '', status: row.status, end_date: row.end_date ?? '' });
    setCaseErrors({});
    setEditOpen(true);
  };

  const openCase = (event: { target: EventTarget | null }, href: string): void => {
    if (event.target instanceof Element && event.target.closest('a, button')) {
      return;
    }
    navigate(href);
  };

  if (patientId === '') {
    return <p className="pp-header-name">Choose a patient.</p>;
  }
  if (!data) {
    return profile.isError ? <p className="pp-header-name">{axiosMessage(profile.error) || 'This patient could not be opened.'}</p> : null;
  }

  const active = data.active_cases > 0;

  return (
    <div className="patients-page page-container pp-page pp-profile">
      <Breadcrumb truncate items={[{ label: 'Patients', url: '/physio-dashboard/patients' }, { label: data.name, url: null }]} />
      <div className="patient-mobile-context">
        <nav className="patient-mobile-record-nav" aria-label="Patient record sections">
          <a href={`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`} aria-current="page">Overview</a>
          <PanelLink to={`/physio-dashboard/patients/medical-history?patient_id=${encodeURIComponent(patientId)}`}>History</PanelLink>
          <PanelLink to={data.folders[0]?.href ?? '#'}>Intake</PanelLink>
          <PanelLink to={data.links.appointments}>Visits</PanelLink>
        </nav>
      </div>

      <div className="pp-header">
        <div className="pp-header-identity">
          <div className="pp-avatar" aria-hidden="true">{data.initials}</div>
          <div className="pp-header-titles">
            <h1 className="pp-header-name">{data.name}</h1>
            {!data.reminders_enabled ? <span className="pp-reminders-badge">Reminders off</span> : null}
            {data.file_no ? (
              <p className="pp-file-no">
                <span className="pp-file-no__label">File</span>
                <span className="pp-file-no__value" dir="ltr">{data.file_no}</span>
                <button
                  type="button"
                  className="pp-file-no__copy"
                  aria-label="Copy file number"
                  onClick={() => {
                    void navigator.clipboard?.writeText(data.file_no ?? '').then(() => {
                      setCopied(true);
                      window.setTimeout(() => setCopied(false), 1500);
                    });
                  }}
                >
                  {copied ? <CheckIcon className="pp-file-no__icon" aria-hidden="true" /> : <ClipboardDocumentIcon className="pp-file-no__icon" aria-hidden="true" />}
                  <span>{copied ? 'Copied' : 'Copy'}</span>
                </button>
              </p>
            ) : null}
          </div>
        </div>
        <div className="pp-header-actions">
          <a href="#section-cases" className="patient-mobile-action pp-btn-secondary" onClick={(event) => { event.preventDefault(); document.getElementById('section-cases')?.scrollIntoView({ behavior: 'smooth' }); }}>Cases</a>
          <button type="button" className="pp-btn-secondary" onClick={() => setBookingOpen(true)}>
            <CalendarDaysIcon className="pp-icon pp-icon--sm" aria-hidden="true" /> Schedule
          </button>
          <div className="pp-overflow-menu">
            <button type="button" className="pp-overflow-btn" aria-label="More actions" aria-expanded={menuOpen} onClick={() => setMenuOpen((open) => !open)}>
              <EllipsisVerticalIcon className="pp-icon pp-icon--md" aria-hidden="true" />
            </button>
            {menuOpen ? (
              <div className="pp-dropdown">
                <PanelLink to={data.links.appointments} className="pp-dropdown-item" onClick={() => setMenuOpen(false)}>
                  <CalendarDaysIcon className="pp-icon pp-icon--sm" aria-hidden="true" /> Appointment chain
                </PanelLink>
                <button type="button" className="pp-dropdown-item pp-global-docs-only" onClick={() => { setMenuOpen(false); setDocsOpen(true); }}>
                  <FolderIcon className="pp-icon pp-icon--sm" aria-hidden="true" /> Global documents
                </button>
                <button type="button" className="pp-dropdown-item" onClick={() => { setMenuOpen(false); setExportOpen(true); }}>
                  <ArrowDownTrayIcon className="pp-icon pp-icon--sm" aria-hidden="true" /> Export record
                </button>
                {data.reminders_enabled ? (
                  <button type="button" className="pp-dropdown-item" onClick={() => { setMenuOpen(false); setRemindersNext(false); setRemindersOpen(true); }}>
                    <BellSlashIcon className="pp-icon pp-icon--sm" aria-hidden="true" /> Turn off appointment reminders
                  </button>
                ) : data.reminders_locked_by ? (
                  <div className="pp-dropdown-item pp-dropdown-item--disabled" aria-disabled="true">
                    <BellSlashIcon className="pp-icon pp-icon--sm" aria-hidden="true" /> Turned off by {data.reminders_locked_by}
                  </div>
                ) : (
                  <button type="button" className="pp-dropdown-item" onClick={() => { setMenuOpen(false); setRemindersNext(true); setRemindersOpen(true); }}>
                    <BellIcon className="pp-icon pp-icon--sm" aria-hidden="true" /> Turn on appointment reminders
                  </button>
                )}
                {data.activation.can_send || data.activation.can_resend ? (
                  <button type="button" className="pp-dropdown-item" onClick={() => { setMenuOpen(false); setActivationOpen(true); }}>
                    <PaperAirplaneIcon className="pp-icon pp-icon--sm" aria-hidden="true" /> {data.activation.can_resend ? 'Resend activation link' : 'Send activation link'}
                  </button>
                ) : null}
                {data.can_remove ? (
                  <>
                    <hr className="pp-dropdown-sep" />
                    <button type="button" className="pp-dropdown-item pp-dropdown-item--danger" onClick={() => { setMenuOpen(false); setDeleteText(''); setDeleteOpen(true); }}>
                      <LinkSlashIcon className="pp-icon pp-icon--sm" aria-hidden="true" /> Remove from list
                    </button>
                  </>
                ) : null}
              </div>
            ) : null}
          </div>
        </div>
      </div>

      <section className="pp-card pp-patient-info-card" aria-labelledby="pp-patient-info-heading">
        <div className="pp-info-header">
          <button type="button" className="pp-info-toggle" aria-expanded={infoOpen} aria-controls="pp-patient-info-body" aria-label={`Patient information, ${active ? 'Active patient' : 'Inactive patient'}`} onClick={() => setInfoOpen((open) => !open)}>
            <div className="pp-info-toggle__titles">
              <h2 id="pp-patient-info-heading" className="pp-section-label">Patient information</h2>
              <p className="pp-section-sub">{infoOpen ? 'Demographics and contact' : 'Show details'}</p>
            </div>
            <div className="pp-info-toggle__meta">
              {active ? <span className="pp-badge-active"><span className="pp-badge-active__dot" aria-hidden="true" />Active</span> : <span className="pp-badge-inactive"><span className="pp-badge-inactive__dot" aria-hidden="true" />Inactive</span>}
              <span className={`pp-info-chevron${infoOpen ? ' pp-info-chevron--open' : ''}`} aria-hidden="true"><ChevronDownIcon className="pp-icon pp-icon--sm" /></span>
            </div>
          </button>
        </div>
        <div id="pp-patient-info-body" className={`pp-info-collapse${infoOpen ? ' pp-info-collapse--open' : ''}`}>
          <div className="pp-info-collapse__inner">
            <p>{data.gender ?? '—'}{data.age ? ` · ${data.age}` : ''}</p>
            <p>{data.phone ?? '—'}</p>
            <p>{data.email ?? '—'}</p>
            <p>{data.active_cases} active of {data.total_cases} cases</p>
            {data.next_appointment ? <p>Next visit {data.next_appointment.date}{data.next_appointment.time ? ` ${data.next_appointment.time}` : ''}</p> : <p>No upcoming visit</p>}
            <div className="pp-record-folders">
              {data.folders.map((folder) => (
                <PanelLink key={folder.key} to={folder.href} className={`pp-folder pp-folder--${folder.key}`}>
                  <span>{folder.title}</span>
                  <span>{folder.count}</span>
                  <span>{folder.desc}</span>
                </PanelLink>
              ))}
            </div>
          </div>
        </div>
      </section>

      <section id="section-cases" className="pp-card pp-card--cases mb-4">
        <div className="cl-card border-0 shadow-none p-0">
        <div className="cl-toolbar">
          <div className="cl-search">
            <MagnifyingGlassIcon className="cl-search__icon" aria-hidden="true" />
            <input type="search" placeholder="Search by case title…" autoComplete="off" aria-label="Search cases by title" value={caseSearch} onChange={(event) => { setCaseSearch(event.target.value); setCasePage(1); }} />
          </div>
          <div className="cl-toolbar__actions">
            <button type="button" className="pp-btn-primary" onClick={() => { setCaseForm(blankCase(new Date().toISOString().slice(0, 10))); setCaseErrors({}); setCreateOpen(true); }}>
              <PlusIcon className="pp-icon pp-icon--sm" aria-hidden="true" /> New case
            </button>
            <button type="button" className={`pp-info-chevron cl-toolbar__collapse${casesOpen ? ' pp-info-chevron--open' : ''}`} aria-expanded={casesOpen} aria-controls="pp-cases-body" aria-label="Toggle cases list" onClick={() => setCasesOpen((open) => !open)}>
              <ChevronDownIcon className="pp-icon pp-icon--sm" />
            </button>
          </div>
        </div>
        <div id="pp-cases-body" className={`pp-info-collapse${casesOpen ? ' pp-info-collapse--open' : ''}`} role="region" aria-label="Cases list">
          <div className="pp-info-collapse__inner">
          {(data.cases.length === 0) ? (
            <EmptyState title="No cases yet" description="Open a new case to start tracking this patient's injury or rehabilitation episode." icon={FolderIcon} size="compact" />
          ) : filtered.length === 0 ? (
            <EmptyState title="No cases match your search" description="Try a different title or clear the search field." icon={MagnifyingGlassIcon} size="compact" />
          ) : (
            <>
            <table className="cl-table hidden md:table w-full border-collapse">
              <thead>
                <tr>
                  <th className="pl-6 w-10">#</th>
                  <th>Case title</th>
                  <th>Body area</th>
                  <th>Severity</th>
                  <th>Assessment</th>
                  <th>Status</th>
                  <th>Start date</th>
                  <th className="w-[88px]" />
                </tr>
              </thead>
              <tbody>
                {pageRows.map((row, index) => (
                  <tr
                    key={row.id}
                    className={`cl-table__row cl-table__row--clickable${row.status !== 'active' ? ' cl-table__row--inactive' : ''}`}
                    role="link"
                    tabIndex={0}
                    aria-label={`View case ${row.title || row.id}`}
                    onClick={(event) => openCase(event, row.href)}
                    onKeyDown={(event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); openCase(event, row.href); } }}
                  >
                    <td className="py-3.5 px-6 text-xs text-gray-500">{(casePage - 1) * pageSize + index + 1}</td>
                    <td className="py-3.5 px-3">
                      <p className="text-[13px] font-medium text-gray-900 dark:text-white">{row.title || '—'}</p>
                      {row.cause ? <p className="text-xs text-gray-500 mt-0.5">{row.cause}</p> : null}
                    </td>
                    <td className="py-3.5 px-3 text-[13px]">{row.body_area || '—'}</td>
                    <td className="py-3.5 px-3 text-[13px]">{row.severity ? (SEVERITY[row.severity] ?? '—') : '—'}</td>
                    <td className="py-3.5 px-3 text-[13px]">{row.assessment}</td>
                    <td className="py-3.5 px-3"><CaseStatus status={row.status} /></td>
                    <td className="py-3.5 px-3 text-[13px]">{row.injury_date ?? '—'}</td>
                    <td className="py-3.5 pr-6 pl-3">
                      <div className="cl-row-actions">
                        {!row.closed ? <button type="button" className="cl-icon-btn" aria-label="Edit case" title="Edit case" onClick={() => beginEdit(row)}><PencilIcon className="pp-icon" aria-hidden="true" /></button> : null}
                        <PanelLink to={row.href} className="cl-icon-btn cl-icon-btn--view" aria-label="View case details" title="View case details"><EyeIcon className="pp-icon" aria-hidden="true" /></PanelLink>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
            <div className="block md:hidden divide-y divide-gray-100">
              {pageRows.map((row) => (
                <div
                  key={row.id}
                  className={`cl-case-card cl-case-card--clickable p-4 flex flex-col gap-2${row.status !== 'active' ? ' cl-case-card--inactive' : ''}`}
                  role="link"
                  tabIndex={0}
                  aria-label={`View case ${row.title || row.id}`}
                  onClick={(event) => openCase(event, row.href)}
                  onKeyDown={(event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); openCase(event, row.href); } }}
                >
                  <div className="flex items-start justify-between gap-3">
                    <div className="flex-1 min-w-0">
                      <p className="text-sm font-medium text-gray-900 truncate">{row.title || '—'}</p>
                      {row.cause ? <p className="text-xs text-gray-400 mt-0.5 truncate">{row.cause}</p> : null}
                    </div>
                    <CaseStatus status={row.status} className="flex-shrink-0" />
                  </div>
                  <div className="flex flex-wrap gap-x-3 gap-y-1 items-center text-xs text-gray-600">
                    {row.body_area ? <span>{row.body_area}</span> : null}
                    {row.severity && SEVERITY[row.severity] ? <span>{SEVERITY[row.severity]}</span> : null}
                    <span className="text-gray-500 ml-auto">{row.injury_date ?? '—'}</span>
                  </div>
                  <div className="cl-row-actions justify-end">
                    {!row.closed ? <button type="button" className="cl-icon-btn min-h-[44px] min-w-[44px]" aria-label="Edit case" title="Edit case" onClick={() => beginEdit(row)}><PencilIcon className="pp-icon" aria-hidden="true" /></button> : null}
                    <PanelLink to={row.href} className="cl-icon-btn cl-icon-btn--view min-h-[44px] min-w-[44px]" aria-label="View case details" title="View case details"><EyeIcon className="pp-icon" aria-hidden="true" /></PanelLink>
                  </div>
                </div>
              ))}
            </div>
            </>
          )}
          <PaginationFooter total={filtered.length} perPage={pageSize} currentPage={Math.min(casePage, pageCount)} hasMore={casePage < pageCount} hasPrev={casePage > 1} label="cases" onNext={() => setCasePage((current) => current + 1)} onPrev={() => setCasePage((current) => Math.max(1, current - 1))} />
          </div>
        </div>
        </div>
      </section>

      <CaseFormModal title="New case" open={createOpen} busy={saveCase.isPending} form={caseForm} errors={caseErrors} areas={data.body_areas} editing={false} onChange={setCaseForm} onClose={() => setCreateOpen(false)} onSubmit={() => saveCase.mutate('create')} />
      <CaseFormModal title="Edit case" open={editOpen} busy={saveCase.isPending} form={caseForm} errors={caseErrors} areas={data.body_areas} editing onChange={setCaseForm} onClose={() => setEditOpen(false)} onSubmit={() => saveCase.mutate('edit')} />

      <ConfirmModal title={remindersNext ? 'Turn reminders on?' : 'Turn reminders off?'} dialogId="reminders" open={remindersOpen} locked={reminders.isPending} onClose={() => setRemindersOpen(false)} footer={(
        <>
          <button type="button" className="tm-btn tm-btn--cancel" disabled={reminders.isPending} onClick={() => setRemindersOpen(false)}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--primary" disabled={reminders.isPending} onClick={() => reminders.mutate(remindersNext)}>
            <BusyButton busy={reminders.isPending} idleLabel="Confirm" busyLabel="Saving…" />
          </button>
        </>
      )}>
        <p className="tm-confirm-text">{remindersNext ? 'Upcoming appointments can send reminders again.' : 'Scheduled reminders for upcoming appointments will be cancelled.'}</p>
      </ConfirmModal>

      <ConfirmModal title="Remove from your list?" dialogId="delete-patient" variant="alert" open={deleteOpen} locked={unlink.isPending} onClose={() => setDeleteOpen(false)} footer={(
        <>
          <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setDeleteOpen(false)}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--danger" disabled={deleteText.trim().toUpperCase() !== 'DELETE' || unlink.isPending} onClick={() => unlink.mutate()}>
            <BusyButton busy={unlink.isPending} idleLabel="Remove" busyLabel="Removing…" />
          </button>
        </>
      )}>
        <p className="tm-confirm-text">Type DELETE to remove {data.name} from your list.</p>
        <input className="tm-input" aria-label="Type DELETE" value={deleteText} onChange={(event) => setDeleteText(event.target.value)} />
      </ConfirmModal>

      <ConfirmModal title="Cannot remove this patient" dialogId="unlink-blocked" variant="alert" open={blocked.length > 0} onClose={() => setBlocked([])}>
        <ul>{blocked.map((reason) => <li key={reason} className="tm-confirm-text">{reason}</li>)}</ul>
      </ConfirmModal>

      <ConfirmModal title={data.activation.can_resend ? 'Resend activation link?' : 'Send activation link?'} dialogId="activation" open={activationOpen} locked={activation.isPending} onClose={() => setActivationOpen(false)} footer={(
        <>
          <button type="button" className="tm-btn tm-btn--cancel" onClick={() => setActivationOpen(false)}>Cancel</button>
          <button type="button" className="tm-btn tm-btn--primary" disabled={activation.isPending} onClick={() => activation.mutate()}>
            <BusyButton busy={activation.isPending} idleLabel="Send" busyLabel="Sending…" />
          </button>
        </>
      )}>
        <p className="tm-confirm-text">A WhatsApp message goes to {data.activation.phone || 'the phone on file'}.</p>
      </ConfirmModal>

      <DocumentsModal patientId={patientId} open={docsOpen} onClose={() => setDocsOpen(false)} />
      <ExportModal patientId={patientId} name={data.name} fileNo={data.file_no} open={exportOpen} scope={exportScope} onScope={setExportScope} onClose={() => setExportOpen(false)} />
      <BookingModal patientId={patientId} open={bookingOpen} onClose={() => setBookingOpen(false)} onBooked={refresh} />
    </div>
  );
}

function CaseFormModal({ title, open, busy, form, errors, areas, editing, onChange, onClose, onSubmit }: {
  title: string;
  open: boolean;
  busy: boolean;
  form: Record<string, string>;
  errors: Record<string, string>;
  areas: string[];
  editing: boolean;
  onChange: (form: Record<string, string>) => void;
  onClose: () => void;
  onSubmit: () => void;
}) {
  const field = (key: string) => errors[`caseForm.${key}`];
  return (
    <FormModal title={title} dialogId={editing ? 'edit-case' : 'create-case'} open={open} locked={busy} onClose={onClose}>
      <form onSubmit={(event) => { event.preventDefault(); onSubmit(); }}>
        <fieldset className="tm-form-body" disabled={busy}>
          <label className="tm-label" htmlFor="case-title">Title</label>
          <input id="case-title" className="tm-input" value={form.title} onChange={(event) => onChange({ ...form, title: event.target.value })} />
          {field('title') ? <span className="tm-error">{field('title')}</span> : null}
          <label className="tm-label" htmlFor="case-area">Body area</label>
          <select id="case-area" className="tm-input" value={form.body_area} onChange={(event) => onChange({ ...form, body_area: event.target.value })}>
            <option value="">Select</option>
            {areas.map((area) => <option key={area} value={area}>{area}</option>)}
          </select>
          {field('body_area') ? <span className="tm-error">{field('body_area')}</span> : null}
          <label className="tm-label" htmlFor="case-severity">Severity</label>
          <select id="case-severity" className="tm-input" value={form.severity} onChange={(event) => onChange({ ...form, severity: event.target.value })}>
            <option value="">Select</option>
            <option value="mild">Mild</option>
            <option value="moderate">Moderate</option>
            <option value="severe">Severe</option>
          </select>
          <label className="tm-label" htmlFor="case-date">Start date</label>
          <input id="case-date" type="date" className="tm-input" value={form.injury_date} onChange={(event) => onChange({ ...form, injury_date: event.target.value })} />
          {field('injury_date') ? <span className="tm-error">{field('injury_date')}</span> : null}
          <label className="tm-label" htmlFor="case-type">Injury type</label>
          <input id="case-type" className="tm-input" value={form.injury_type} onChange={(event) => onChange({ ...form, injury_type: event.target.value })} />
          <label className="tm-label" htmlFor="case-cause">Cause</label>
          <input id="case-cause" className="tm-input" value={form.cause} onChange={(event) => onChange({ ...form, cause: event.target.value })} />
          <label className="tm-label" htmlFor="case-diagnose">Diagnosis</label>
          <textarea id="case-diagnose" className="tm-input" value={form.diagnose} onChange={(event) => onChange({ ...form, diagnose: event.target.value })} />
          <label className="tm-label" htmlFor="case-notes">Notes</label>
          <textarea id="case-notes" className="tm-input" value={form.notes} onChange={(event) => onChange({ ...form, notes: event.target.value })} />
          {editing ? (
            <>
              <label className="tm-label" htmlFor="case-status">Status</label>
              <select id="case-status" className="tm-input" value={form.status} onChange={(event) => onChange({ ...form, status: event.target.value })}>
                <option value="active">Active</option>
                <option value="on_hold">On hold</option>
                <option value="closed">Closed</option>
              </select>
              {form.status === 'closed' ? (
                <>
                  <label className="tm-label" htmlFor="case-end">End date</label>
                  <input id="case-end" type="date" className="tm-input" value={form.end_date} onChange={(event) => onChange({ ...form, end_date: event.target.value })} />
                </>
              ) : null}
            </>
          ) : null}
          <button type="submit" className="tm-btn tm-btn--primary" disabled={busy}>
            <BusyButton busy={busy} idleLabel="Save changes" busyLabel="Saving…" />
          </button>
        </fieldset>
      </form>
    </FormModal>
  );
}

function DocumentsModal({ patientId, open, onClose }: { patientId: string; open: boolean; onClose: () => void }) {
  const queryClient = useQueryClient();
  const docs = useQuery({
    queryKey: queryKeys.physio.patientDocuments(patientId),
    queryFn: async () => (await api.get<{ data: DocGroup[] }>(`/physio/patients/${encodeURIComponent(patientId)}/documents`)).data.data,
    enabled: open && patientId !== '',
  });
  const [group, setGroup] = useState('general');
  const upload = useMutation({
    mutationFn: async (file: File) => {
      const body = new FormData();
      body.append('group', group);
      body.append('files[]', file);
      await api.post(`/physio/patients/${encodeURIComponent(patientId)}/documents`, body);
    },
    onSuccess: () => {
      toast({ title: 'File added', status: 'success' });
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.patientDocuments(patientId) });
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not upload the file.', status: 'danger' }),
  });
  const remove = useMutation({
    mutationFn: async (file: DocFile) => api.delete(`/physio/patients/${encodeURIComponent(patientId)}/documents/${file.kind}/${encodeURIComponent(file.id)}`),
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: queryKeys.physio.patientDocuments(patientId) }),
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not delete the file.', status: 'danger' }),
  });

  return (
    <FormModal title="Global documents" dialogId="global-documents" open={open} locked={upload.isPending} onClose={onClose}>
      <div className="tm-form-body">
        <label className="tm-label" htmlFor="doc-group">Group</label>
        <select id="doc-group" className="tm-input" value={group} onChange={(event) => setGroup(event.target.value)}>
          {(docs.data ?? [{ key: 'general', title: 'General', open: true, files: [] }]).map((item) => (
            <option key={item.key} value={item.key} disabled={!item.open && item.key !== 'general'}>{item.title}</option>
          ))}
        </select>
        <input type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" aria-label="Upload a document" onChange={(event) => { const file = event.target.files?.[0]; if (file) upload.mutate(file); }} />
        {(docs.data ?? []).map((item) => (
          <div key={item.key}>
            <p className="tm-section__title">{item.title}</p>
            {item.files.length === 0 ? <p className="tm-hint">No files</p> : item.files.map((file) => (
              <p key={file.id}>
                <button type="button" className="tm-btn tm-btn--secondary" onClick={async () => {
                  const response = await api.get<{ data: { url: string } }>(`/physio/patients/${encodeURIComponent(patientId)}/documents/${file.kind}/${encodeURIComponent(file.id)}/url`);
                  window.open(response.data.data.url, '_blank', 'noopener');
                }}>{file.name}</button>
                <span> {file.size}</span>
                {file.can_delete ? <button type="button" onClick={() => remove.mutate(file)}>Delete</button> : null}
              </p>
            ))}
          </div>
        ))}
      </div>
    </FormModal>
  );
}

function ExportModal({ patientId, name, fileNo, open, scope, onScope, onClose }: {
  patientId: string;
  name: string;
  fileNo: string | null;
  open: boolean;
  scope: 'full' | 'cases';
  onScope: (scope: 'full' | 'cases') => void;
  onClose: () => void;
}) {
  const [busy, setBusy] = useState(false);
  const sections = scope === 'full'
    ? ['personal_info', 'referral', 'medications', 'medical_history', 'surgical_history', 'rehabilitation', 'cases', 'notes']
    : ['cases', 'notes'];

  return (
    <FormModal title="Export patient record" subtitle={`${name}${fileNo ? ` · File No ${fileNo}` : ''}`} dialogId="export-record-modal" open={open} locked={busy} onClose={onClose}>
      <form className="tm-form-body" onSubmit={async (event) => {
        event.preventDefault();
        setBusy(true);
        try {
          await axios.post('/physio-dashboard/exports/patient-record', { patient_id: patientId, sections }, { withCredentials: true, withXSRFToken: true, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
          toast({ title: 'Export PDF queued', body: "We'll add a Download notification to your bell menu when it's ready.", status: 'success' });
          onClose();
        } catch (error) {
          toast({ title: axiosMessage(error) || 'Could not queue the export.', status: 'danger' });
        } finally {
          setBusy(false);
        }
      }}>
        <div className="tm-type-grid" role="group" aria-label="Export scope">
          <button type="button" className={scope === 'full' ? 'tm-choice-btn is-selected' : 'tm-choice-btn'} onClick={() => onScope('full')}>Full record</button>
          <button type="button" className={scope === 'cases' ? 'tm-choice-btn is-selected' : 'tm-choice-btn'} onClick={() => onScope('cases')}>Cases only</button>
        </div>
        <button type="submit" className="tm-btn tm-btn--primary" disabled={busy}>
          <BusyButton busy={busy} idleLabel="Generate PDF" busyLabel="Generating…" />
        </button>
      </form>
    </FormModal>
  );
}

function BookingModal({ patientId, open, onClose, onBooked }: { patientId: string; open: boolean; onClose: () => void; onBooked: () => void }) {
  const options = useQuery({
    queryKey: queryKeys.physio.appointments(patientId),
    queryFn: async () => (await api.get<BookingOptions>(`/physio/patients/${encodeURIComponent(patientId)}/appointments`)).data,
    enabled: open && patientId !== '',
  });
  const today = new Date().toISOString().slice(0, 10);
  const [form, setForm] = useState({ bookingDate: today, bookingTimeHour: '9', bookingTimeMinute: '00', bookingTimePeriod: 'AM', bookingDuration: '45', bookingType: 'followup', bookingLocationType: 'clinic', bookingTherapistLocationId: '', bookingNotes: '' });
  const save = useMutation({
    mutationFn: async () => api.post(`/physio/patients/${encodeURIComponent(patientId)}/appointments`, { ...form, bookingTherapistLocationId: form.bookingTherapistLocationId || options.data?.default_location_id || '' }),
    onSuccess: () => {
      toast({ title: 'Appointment booked successfully.', status: 'success' });
      onBooked();
      onClose();
    },
    onError: (error) => toast({ title: axiosMessage(error) || 'Could not book appointment.', status: 'danger' }),
  });
  const data = options.data;

  return (
    <FormModal title="Schedule" dialogId="booking" open={open} locked={save.isPending} onClose={onClose}>
      <form onSubmit={(event) => { event.preventDefault(); save.mutate(); }}>
        <fieldset className="tm-form-body" disabled={save.isPending}>
          <div className="tm-grid">
            <div className="tm-field">
              <label className="tm-label" htmlFor="pp-booking-date">Date</label>
              <input id="pp-booking-date" type="date" required className="tm-input" value={form.bookingDate} onChange={(event) => setForm({ ...form, bookingDate: event.target.value })} />
            </div>
            <div className="tm-field">
              <label className="tm-label" htmlFor="pp-booking-hour">Hour</label>
              <input id="pp-booking-hour" className="tm-input" value={form.bookingTimeHour} onChange={(event) => setForm({ ...form, bookingTimeHour: event.target.value })} />
            </div>
            <div className="tm-field">
              <label className="tm-label" htmlFor="pp-booking-minute">Minute</label>
              <input id="pp-booking-minute" className="tm-input" value={form.bookingTimeMinute} onChange={(event) => setForm({ ...form, bookingTimeMinute: event.target.value })} />
            </div>
            <div className="tm-field">
              <label className="tm-label" htmlFor="pp-booking-period">AM or PM</label>
              <select id="pp-booking-period" className="tm-input" value={form.bookingTimePeriod} onChange={(event) => setForm({ ...form, bookingTimePeriod: event.target.value })}>
                <option value="AM">AM</option>
                <option value="PM">PM</option>
              </select>
            </div>
            <div className="tm-field">
              <label className="tm-label" htmlFor="pp-booking-duration">Duration</label>
              <select id="pp-booking-duration" className="tm-input" value={form.bookingDuration} onChange={(event) => setForm({ ...form, bookingDuration: event.target.value })}>
                {Object.entries(data?.durations ?? { '45': '45 min' }).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
              </select>
            </div>
            <div className="tm-field">
              <label className="tm-label" htmlFor="pp-booking-type">Type</label>
              <select id="pp-booking-type" className="tm-input" value={form.bookingType} onChange={(event) => setForm({ ...form, bookingType: event.target.value })}>
                {Object.entries(data?.types ?? { followup: 'Follow-up' }).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
              </select>
            </div>
            <div className="tm-field">
              <label className="tm-label" htmlFor="pp-booking-location">Location</label>
              <select id="pp-booking-location" className="tm-input" value={form.bookingLocationType} onChange={(event) => setForm({ ...form, bookingLocationType: event.target.value })}>
                <option value="clinic">Clinic</option>
                <option value="private">Private</option>
              </select>
            </div>
            {form.bookingLocationType === 'clinic' ? (
              <div className="tm-field">
                <label className="tm-label" htmlFor="pp-booking-clinic">Clinic location</label>
                <select id="pp-booking-clinic" className="tm-input" value={form.bookingTherapistLocationId || data?.default_location_id || ''} onChange={(event) => setForm({ ...form, bookingTherapistLocationId: event.target.value })}>
                  {(data?.locations ?? []).map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}
                </select>
              </div>
            ) : null}
            <div className="tm-field tm-field--full">
              <label className="tm-label" htmlFor="pp-booking-notes">Notes</label>
              <textarea id="pp-booking-notes" className="tm-input" value={form.bookingNotes} onChange={(event) => setForm({ ...form, bookingNotes: event.target.value })} />
            </div>
          </div>
          {!data?.reminders_enabled && data ? <p className="tm-hint">Reminders are off for this patient.</p> : null}
          <button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}>
            <BusyButton busy={save.isPending} idleLabel="Book appointment" busyLabel="Booking…" />
          </button>
        </fieldset>
      </form>
    </FormModal>
  );
}
