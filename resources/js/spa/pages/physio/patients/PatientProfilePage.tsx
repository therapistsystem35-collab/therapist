import { Textarea } from '../../../components/form/Textarea';
import { Select } from '../../../components/form/Select';
import { Input } from '../../../components/form/Input';
import { SearchInput } from '../../../components/form/SearchInput';
import { Field } from '../../../components/form/Field';
import { Button } from '../../../components/ui/Button';
import { Alert } from '../../../components/ui/Alert';
import { useEffect, useMemo, useState } from 'react';
import {
  BellIcon,
  BellSlashIcon,
  CalendarDaysIcon,
  CheckIcon,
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
import { ConfirmModal } from '../../../components/modal/ConfirmModal';
import { FormModal } from '../../../components/modal/FormModal';
import { Avatar } from '../../../components/ui/Avatar';
import { Badge } from '../../../components/ui/Badge';
import { Card } from '../../../components/ui/Card';
import { DataTable, type DataTableColumn } from '../../../components/ui/DataTable';
import { DescriptionList } from '../../../components/ui/DescriptionList';
import { DetailHeader } from '../../../components/ui/DetailHeader';
import { DropdownMenu } from '../../../components/ui/DropdownMenu';
import { EmptyState } from '../../../components/ui/EmptyState';
import { Cluster, Grid, Stack } from '../../../components/ui/layout';
import { Toolbar } from '../../../components/ui/Toolbar';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queryKeys } from '../../../lib/api/queryKeys';
import { PanelLink } from '../../../lib/navigation/PanelLink';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { toast } from '../../../lib/toast/toast';
import { Page } from '../../../components/ui/Page';
import { PatientRecordNav } from './PatientRecordNav';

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

function CaseStatus({ status }: { status: string }) {
  if (status === 'active') return <Badge tone="success">Active</Badge>;
  if (status === 'on_hold') return <Badge tone="warning">On Hold</Badge>;
  return <Badge>Closed</Badge>;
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


  if (patientId === '') {
    return <p>Choose a patient.</p>;
  }
  if (!data) {
    return profile.isError ? <p>{axiosMessage(profile.error) || 'This patient could not be opened.'}</p> : null;
  }

  const active = data.active_cases > 0;
  const columns: DataTableColumn<CaseRow>[] = [
    {
      key: 'index',
      header: '#',
      render: (row) => String((casePage - 1) * pageSize + pageRows.indexOf(row) + 1),
    },
    {
      key: 'title',
      header: 'Case title',
      render: (row) => (
        <div className="min-w-0">
          <p className="font-medium text-foreground">{row.title || '—'}</p>
          {row.cause ? <p className="text-label text-muted">{row.cause}</p> : null}
        </div>
      ),
    },
    { key: 'body_area', header: 'Body area', hideBelow: 'lg', render: (row) => row.body_area || '—' },
    {
      key: 'severity',
      header: 'Severity',
      hideBelow: 'lg',
      render: (row) => (row.severity ? (SEVERITY[row.severity] ?? '—') : '—'),
    },
    { key: 'assessment', header: 'Assessment', hideBelow: 'xl', render: (row) => row.assessment },
    { key: 'status', header: 'Status', render: (row) => <CaseStatus status={row.status} /> },
    { key: 'injury_date', header: 'Start date', hideBelow: 'lg', render: (row) => row.injury_date ?? '—' },
    {
      key: 'actions',
      header: '',
      align: 'end',
      render: (row) => (
        <Cluster>
          {!row.closed ? (
            <Button
              variant="secondary"
              size="sm"
              iconOnly
              type="button"
              aria-label="Edit case"
              title="Edit case"
              onClick={() => beginEdit(row)}
              icon={<PencilIcon className="size-4" aria-hidden="true" />}
            >
              Edit case
            </Button>
          ) : null}
          <PanelLink
            to={row.href}
            aria-label="View case details"
            title="View case details"
            className="inline-flex size-8 items-center justify-center rounded-control border border-border text-foreground hover:bg-[color-mix(in_srgb,var(--color-muted)_12%,transparent)]"
          >
            <EyeIcon className="size-4" aria-hidden="true" />
          </PanelLink>
        </Cluster>
      ),
    },
  ];

  return (
    <Page>
      <Stack gap="6">

        <PatientRecordNav patientId={patientId} current="overview" profileUrl={`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`} appointmentsUrl={data.links.appointments} />

        <DetailHeader
          avatar={<Avatar alt={data.name} fallback={data.initials} />}
          title={data.name}
          meta={
            data.file_no ? (
              <Cluster>
                <span>File</span>
                <span dir="ltr">{data.file_no}</span>
                <Button
                  variant="secondary"
                  size="sm"
                  type="button"
                  aria-label="Copy file number"
                  onClick={() => {
                    void navigator.clipboard?.writeText(data.file_no ?? '').then(() => {
                      setCopied(true);
                      window.setTimeout(() => setCopied(false), 1500);
                    });
                  }}
                  icon={copied ? <CheckIcon className="size-4" aria-hidden="true" /> : <ClipboardDocumentIcon className="size-4" aria-hidden="true" />}
                >
                  {copied ? 'Copied' : 'Copy'}
                </Button>
              </Cluster>
            ) : undefined
          }
          badges={(
            <Cluster>
              <Badge tone={active ? 'success' : 'neutral'}>{active ? 'Active' : 'Inactive'}</Badge>
              {!data.reminders_enabled ? <Badge tone="warning">Reminders off</Badge> : null}
            </Cluster>
          )}
          actions={(
            <Cluster>
              <Button variant="secondary" type="button" onClick={() => setBookingOpen(true)} icon={<CalendarDaysIcon className="size-4" aria-hidden="true" />}>
                Schedule
              </Button>
              <DropdownMenu
                align="end"
                trigger={(
                  <Button variant="secondary" size="sm" iconOnly type="button" aria-label="More actions" icon={<EllipsisVerticalIcon className="size-4" aria-hidden="true" />}>
                    More actions
                  </Button>
                )}
              >
                {(close) => (
                  <Stack gap="2">
                    <PanelLink
                      to={data.links.appointments}
                      className="flex items-center gap-2 rounded-control px-2 py-2 text-control text-foreground hover:bg-[color-mix(in_srgb,var(--color-muted)_12%,transparent)]"
                      onClick={close}
                    >
                      <CalendarDaysIcon className="size-4 shrink-0" aria-hidden="true" /> Appointment chain
                    </PanelLink>
                    <Button variant="ghost" type="button" role="menuitem" onClick={() => { close(); setDocsOpen(true); }} icon={<FolderIcon className="size-4" aria-hidden="true" />}>
                      Global documents
                    </Button>
                    <Button variant="ghost" type="button" role="menuitem" onClick={() => { close(); setExportOpen(true); }} icon={<ArrowDownTrayIcon className="size-4" aria-hidden="true" />}>
                      Export record
                    </Button>
                    {data.reminders_enabled ? (
                      <Button variant="ghost" type="button" role="menuitem" onClick={() => { close(); setRemindersNext(false); setRemindersOpen(true); }} icon={<BellSlashIcon className="size-4" aria-hidden="true" />}>
                        Turn off appointment reminders
                      </Button>
                    ) : data.reminders_locked_by ? (
                      <p className="px-2 py-2 text-label text-muted">
                        <BellSlashIcon className="mr-1 inline size-4" aria-hidden="true" /> Turned off by {data.reminders_locked_by}
                      </p>
                    ) : (
                      <Button variant="ghost" type="button" role="menuitem" onClick={() => { close(); setRemindersNext(true); setRemindersOpen(true); }} icon={<BellIcon className="size-4" aria-hidden="true" />}>
                        Turn on appointment reminders
                      </Button>
                    )}
                    {data.activation.can_send || data.activation.can_resend ? (
                      <Button variant="ghost" type="button" role="menuitem" onClick={() => { close(); setActivationOpen(true); }} icon={<PaperAirplaneIcon className="size-4" aria-hidden="true" />}>
                        {data.activation.can_resend ? 'Resend activation link' : 'Send activation link'}
                      </Button>
                    ) : null}
                    {data.can_remove ? (
                      <Button variant="danger" type="button" role="menuitem" onClick={() => { close(); setDeleteText(''); setDeleteOpen(true); }} icon={<LinkSlashIcon className="size-4" aria-hidden="true" />}>
                        Remove from list
                      </Button>
                    ) : null}
                  </Stack>
                )}
              </DropdownMenu>
            </Cluster>
          )}
        />

        <Card title="Patient information" subtitle="Demographics and contact">
          <Stack gap="4">
            <DescriptionList
              columns={2}
              items={[
                { label: 'Gender / age', value: `${data.gender ?? '—'}${data.age ? ` · ${data.age}` : ''}` },
                { label: 'Phone', value: data.phone ?? '—' },
                { label: 'Email', value: data.email ?? '—' },
                { label: 'Cases', value: `${data.active_cases} active of ${data.total_cases}` },
                {
                  label: 'Next visit',
                  value: data.next_appointment
                    ? `${data.next_appointment.date}${data.next_appointment.time ? ` ${data.next_appointment.time}` : ''}`
                    : 'No upcoming visit',
                },
              ]}
            />
            {data.folders.length > 0 ? (
              <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {data.folders.map((folder) => (
                  <PanelLink
                    key={folder.key}
                    to={folder.href}
                    className="flex flex-col gap-1 rounded-card border border-border bg-surface p-3 hover:border-primary"
                  >
                    <span className="flex items-center justify-between gap-2">
                      <span className="font-medium text-foreground">{folder.title}</span>
                      <Badge>{folder.count}</Badge>
                    </span>
                    <span className="text-label text-muted">{folder.desc}</span>
                  </PanelLink>
                ))}
              </div>
            ) : null}
          </Stack>
        </Card>

        <div id="section-cases">
          <Card title="Cases">
            <Stack gap="4">
              <Toolbar
                search={(
                  <SearchInput
                    value={caseSearch}
                    placeholder="Search by case title…"
                    onChange={(value) => { setCaseSearch(value); setCasePage(1); }}
                  />
                )}
                actions={(
                  <Button
                    variant="primary"
                    type="button"
                    onClick={() => { setCaseForm(blankCase(new Date().toISOString().slice(0, 10))); setCaseErrors({}); setCreateOpen(true); }}
                    icon={<PlusIcon className="size-4" aria-hidden="true" />}
                  >
                    New case
                  </Button>
                )}
              />
              <DataTable
                columns={columns}
                rows={pageRows}
                rowKey={(row) => row.id}
                onRowClick={(row) => navigate(row.href)}
                empty={
                  data.cases.length === 0 ? (
                    <EmptyState
                      title="No cases yet"
                      description="Open a new case to start tracking this patient's injury or rehabilitation episode."
                      icon={FolderIcon}
                      size="compact"
                    />
                  ) : (
                    <EmptyState
                      title="No cases match your search"
                      description="Try a different title or clear the search field."
                      icon={MagnifyingGlassIcon}
                      size="compact"
                    />
                  )
                }
                pagination={pageCount > 1 ? { page: Math.min(casePage, pageCount), lastPage: pageCount, onPage: setCasePage } : undefined}
                rowProps={(row) => ({ 'aria-label': `View case ${row.title || row.id}` })}
              />
            </Stack>
          </Card>
        </div>
      </Stack>

      <CaseFormModal title="New case" open={createOpen} busy={saveCase.isPending} form={caseForm} errors={caseErrors} areas={data.body_areas} editing={false} onChange={setCaseForm} onClose={() => setCreateOpen(false)} onSubmit={() => saveCase.mutate('create')} />
      <CaseFormModal title="Edit case" open={editOpen} busy={saveCase.isPending} form={caseForm} errors={caseErrors} areas={data.body_areas} editing onChange={setCaseForm} onClose={() => setEditOpen(false)} onSubmit={() => saveCase.mutate('edit')} />

      <ConfirmModal title={remindersNext ? 'Turn reminders on?' : 'Turn reminders off?'} dialogId="reminders" open={remindersOpen} locked={reminders.isPending} onClose={() => setRemindersOpen(false)} onConfirm={() => reminders.mutate(remindersNext)} confirmLabel="Confirm" busy={reminders.isPending} busyLabel="Saving…" confirmDisabled={reminders.isPending}>
        <p>{remindersNext ? 'Upcoming appointments can send reminders again.' : 'Scheduled reminders for upcoming appointments will be cancelled.'}</p>
      </ConfirmModal>

      <ConfirmModal title="Remove from your list?" dialogId="delete-patient" variant="alert" open={deleteOpen} locked={unlink.isPending} onClose={() => setDeleteOpen(false)} onConfirm={() => unlink.mutate()} confirmLabel="Remove" busy={unlink.isPending} busyLabel="Removing…" confirmDisabled={deleteText.trim().toUpperCase() !== 'DELETE' || unlink.isPending}>
        <p>Type DELETE to remove {data.name} from your list.</p>
        <Input aria-label="Type DELETE" value={deleteText} onChange={(event) => setDeleteText(event.target.value)} />
      </ConfirmModal>

      <ConfirmModal title="Cannot remove this patient" dialogId="unlink-blocked" variant="alert" open={blocked.length > 0} onClose={() => setBlocked([])}>
        <ul className="list-disc ps-5">{blocked.map((reason) => <li key={reason}>{reason}</li>)}</ul>
      </ConfirmModal>

      <ConfirmModal title={data.activation.can_resend ? 'Resend activation link?' : 'Send activation link?'} dialogId="activation" open={activationOpen} locked={activation.isPending} onClose={() => setActivationOpen(false)} onConfirm={() => activation.mutate()} confirmLabel="Send" busy={activation.isPending} busyLabel="Sending…" confirmDisabled={activation.isPending}>
        <p>A WhatsApp message goes to {data.activation.phone || 'the phone on file'}.</p>
      </ConfirmModal>

      <DocumentsModal patientId={patientId} open={docsOpen} onClose={() => setDocsOpen(false)} />
      <ExportModal patientId={patientId} name={data.name} fileNo={data.file_no} open={exportOpen} scope={exportScope} onScope={setExportScope} onClose={() => setExportOpen(false)} />
      <BookingModal patientId={patientId} open={bookingOpen} onClose={() => setBookingOpen(false)} onBooked={refresh} />
    </Page>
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
        <fieldset disabled={busy} className="contents">
          <Stack gap="4">
            <Grid>
              <Field id="case-title" label="Title" error={field('title')} full>
                <Input id="case-title" value={form.title} onChange={(event) => onChange({ ...form, title: event.target.value })} />
              </Field>
              <Field id="case-area" label="Body area" error={field('body_area')}>
                <Select id="case-area" value={form.body_area} onChange={(event) => onChange({ ...form, body_area: event.target.value })}>
                  <option value="">Select</option>
                  {areas.map((area) => <option key={area} value={area}>{area}</option>)}
                </Select>
              </Field>
              <Field id="case-severity" label="Severity">
                <Select id="case-severity" value={form.severity} onChange={(event) => onChange({ ...form, severity: event.target.value })}>
                  <option value="">Select</option>
                  <option value="mild">Mild</option>
                  <option value="moderate">Moderate</option>
                  <option value="severe">Severe</option>
                </Select>
              </Field>
              <Field id="case-date" label="Start date" error={field('injury_date')}>
                <Input id="case-date" type="date" value={form.injury_date} onChange={(event) => onChange({ ...form, injury_date: event.target.value })} />
              </Field>
              <Field id="case-type" label="Injury type">
                <Input id="case-type" value={form.injury_type} onChange={(event) => onChange({ ...form, injury_type: event.target.value })} />
              </Field>
              <Field id="case-cause" label="Cause">
                <Input id="case-cause" value={form.cause} onChange={(event) => onChange({ ...form, cause: event.target.value })} />
              </Field>
              <Field id="case-diagnose" label="Diagnosis" full>
                <Textarea id="case-diagnose" value={form.diagnose} onChange={(event) => onChange({ ...form, diagnose: event.target.value })} />
              </Field>
              <Field id="case-notes" label="Notes" full>
                <Textarea id="case-notes" value={form.notes} onChange={(event) => onChange({ ...form, notes: event.target.value })} />
              </Field>
              {editing ? (
                <>
                  <Field id="case-status" label="Status">
                    <Select id="case-status" value={form.status} onChange={(event) => onChange({ ...form, status: event.target.value })}>
                      <option value="active">Active</option>
                      <option value="on_hold">On hold</option>
                      <option value="closed">Closed</option>
                    </Select>
                  </Field>
                  {form.status === 'closed' ? (
                    <Field id="case-end" label="End date">
                      <Input id="case-end" type="date" value={form.end_date} onChange={(event) => onChange({ ...form, end_date: event.target.value })} />
                    </Field>
                  ) : null}
                </>
              ) : null}
            </Grid>
            <Cluster>
              <Button variant="primary" type="submit" disabled={busy} busy={busy} busyLabel="Saving…">Save changes</Button>
            </Cluster>
          </Stack>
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
    <FormModal title="Global documents" dialogId="global-documents" open={open} locked={upload.isPending} onClose={onClose} size="wide">
      <Stack gap="4">
        <Grid>
          <Field id="doc-group" label="Upload group">
            <Select id="doc-group" value={group} onChange={(event) => setGroup(event.target.value)}>
              {(docs.data ?? [{ key: 'general', title: 'General', open: true, files: [] }]).map((item) => (
                <option key={item.key} value={item.key} disabled={!item.open && item.key !== 'general'}>{item.title}</option>
              ))}
            </Select>
          </Field>
          <Field id="doc-upload" label="Add file" hint="PDF or image, up to 20 MB">
            <Input
              id="doc-upload"
              type="file"
              accept=".pdf,.jpg,.jpeg,.png,.webp"
              disabled={upload.isPending}
              onChange={(event) => {
                const file = event.target.files?.[0];
                if (file) upload.mutate(file);
                event.target.value = '';
              }}
            />
          </Field>
        </Grid>

        {docs.isPending ? <p className="text-control text-muted">Loading documents…</p> : null}
        {docs.isError ? <Alert tone="danger">Could not load documents.</Alert> : null}

        <Stack gap="4">
          {(docs.data ?? []).map((item) => (
            <Stack key={item.key} gap="2">
              <Cluster>
                <h3 className="text-base font-semibold text-foreground">{item.title}</h3>
                <span className="text-control text-muted">{item.files.length} {item.files.length === 1 ? 'file' : 'files'}</span>
              </Cluster>
              {item.files.length === 0 ? (
                <p className="text-control text-muted">No files in this group.</p>
              ) : (
                <ul className="divide-y divide-border overflow-hidden rounded-card border border-border bg-surface">
                  {item.files.map((file) => (
                    <li key={file.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
                      <div className="grid min-w-0 flex-1 gap-0.5">
                        <button
                          type="button"
                          className="truncate text-start font-medium text-primary underline-offset-2 hover:underline"
                          onClick={async () => {
                            const response = await api.get<{ data: { url: string } }>(`/physio/patients/${encodeURIComponent(patientId)}/documents/${file.kind}/${encodeURIComponent(file.id)}/url`);
                            window.open(response.data.data.url, '_blank', 'noopener');
                          }}
                        >
                          {file.name}
                        </button>
                        <p className="text-sm text-muted">{file.size}</p>
                      </div>
                      {file.can_delete ? (
                        <Button variant="secondary" type="button" disabled={remove.isPending} onClick={() => remove.mutate(file)}>
                          Delete
                        </Button>
                      ) : null}
                    </li>
                  ))}
                </ul>
              )}
            </Stack>
          ))}
        </Stack>
      </Stack>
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
      <form onSubmit={async (event) => {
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
        <Stack gap="4">
          <Field id="export-scope" label="Scope" hint={scope === 'full' ? 'Includes personal info, history, cases, and notes.' : 'Includes cases and notes only.'}>
            <div id="export-scope" role="group" aria-label="Export scope" className="flex flex-wrap gap-2">
              <Button variant={scope === 'full' ? 'primary' : 'secondary'} type="button" onClick={() => onScope('full')}>Full record</Button>
              <Button variant={scope === 'cases' ? 'primary' : 'secondary'} type="button" onClick={() => onScope('cases')}>Cases only</Button>
            </div>
          </Field>
          <Cluster>
            <Button variant="primary" type="submit" disabled={busy} busy={busy} busyLabel="Generating…">Generate PDF</Button>
          </Cluster>
        </Stack>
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
    <FormModal title="Schedule" dialogId="booking" open={open} locked={save.isPending} onClose={onClose} size="wide">
      <form onSubmit={(event) => { event.preventDefault(); save.mutate(); }}>
        <fieldset disabled={save.isPending} className="contents">
          <Stack gap="4">
            <Grid>
              <Field id="booking-date" label="Date" required>
                <Input id="booking-date" type="date" required value={form.bookingDate} onChange={(event) => setForm({ ...form, bookingDate: event.target.value })} />
              </Field>
              <Field id="booking-hour" label="Hour">
                <Input id="booking-hour" value={form.bookingTimeHour} onChange={(event) => setForm({ ...form, bookingTimeHour: event.target.value })} />
              </Field>
              <Field id="booking-minute" label="Minute">
                <Input id="booking-minute" value={form.bookingTimeMinute} onChange={(event) => setForm({ ...form, bookingTimeMinute: event.target.value })} />
              </Field>
              <Field id="booking-period" label="AM or PM">
                <Select id="booking-period" value={form.bookingTimePeriod} onChange={(event) => setForm({ ...form, bookingTimePeriod: event.target.value })}>
                  <option value="AM">AM</option>
                  <option value="PM">PM</option>
                </Select>
              </Field>
              <Field id="booking-duration" label="Duration">
                <Select id="booking-duration" value={form.bookingDuration} onChange={(event) => setForm({ ...form, bookingDuration: event.target.value })}>
                  {Object.entries(data?.durations ?? { '45': '45 min' }).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </Select>
              </Field>
              <Field id="booking-type" label="Type">
                <Select id="booking-type" value={form.bookingType} onChange={(event) => setForm({ ...form, bookingType: event.target.value })}>
                  {Object.entries(data?.types ?? { followup: 'Follow-up' }).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </Select>
              </Field>
              <Field id="booking-location" label="Location">
                <Select id="booking-location" value={form.bookingLocationType} onChange={(event) => setForm({ ...form, bookingLocationType: event.target.value })}>
                  <option value="clinic">Clinic</option>
                  <option value="private">Private</option>
                </Select>
              </Field>
              {form.bookingLocationType === 'clinic' ? (
                <Field id="booking-clinic" label="Clinic location">
                  <Select id="booking-clinic" value={form.bookingTherapistLocationId || data?.default_location_id || ''} onChange={(event) => setForm({ ...form, bookingTherapistLocationId: event.target.value })}>
                    {(data?.locations ?? []).map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}
                  </Select>
                </Field>
              ) : null}
              <Field id="booking-notes" label="Notes" full>
                <Textarea id="booking-notes" value={form.bookingNotes} onChange={(event) => setForm({ ...form, bookingNotes: event.target.value })} />
              </Field>
            </Grid>
            {!data?.reminders_enabled && data ? <Alert tone="warning">Reminders are off for this patient.</Alert> : null}
            <Cluster>
              <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel="Booking…">Book appointment</Button>
            </Cluster>
          </Stack>
        </fieldset>
      </form>
    </FormModal>
  );
}
