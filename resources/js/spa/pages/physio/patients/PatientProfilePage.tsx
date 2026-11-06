import { ErrorState } from '@/components/common/ErrorState';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { SearchInput } from '@/components/common/SearchInput';
import { Field } from '@/components/common/Field';
import { Button, ButtonLink, TextButton } from '@/components/common/Button';
import { BulletList } from '@/components/common/BulletList';
import { LinkCard } from '@/components/common/LinkCard';
import { List, ListRow } from '@/components/common/List';
import { Fieldset } from '@/components/common/Fieldset';
import { Alert } from '@/components/common/Alert';
import { useEffect, useMemo, useState } from 'react';
import { BellIcon, BellOffIcon, CalendarDaysIcon, CheckIcon, ClipboardCopyIcon, DownloadIcon, EllipsisVerticalIcon, EyeIcon, FolderIcon, Icon, PencilIcon, PlusIcon, SearchIcon, SendIcon, UnlinkIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DescriptionList } from '@/components/common/DescriptionList';
import { DetailHeader } from '@/components/common/layout/DetailHeader';
import { DropdownMenu, DropdownMenuItem, DropdownMenuLinkItem } from '@/components/common/DropdownMenu';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { EmptyState } from '@/components/common/EmptyState';
import { Cluster, Grid, Stack } from '@/components/common/layout/layout';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../../lib/api/errors';
import { queuePanelExport } from '../../../lib/api/queuePanelExport';
import { queryKeys } from '../../../lib/api/queryKeys';
import { usePageMeta } from '../../../lib/shell/pageMeta';
import { toast } from '../../../lib/toast/toast';
import { Page } from '@/components/common/layout/Page';
import { BookingStrikesCard } from './BookingStrikesCard';
import { useCaseSuggestions } from './caseSuggestions';
import { PatientRecordNav } from './PatientRecordNav';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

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
  if (status === 'active') return <Badge tone="success">{t('physio.patients_patient_profile_page.active')}</Badge>;
  if (status === 'on_hold') return <Badge tone="warning">{t('physio.patients_patient_profile_page.on_hold')}</Badge>;
  return <Badge>{t('physio.patients_patient_profile_page.closed')}</Badge>;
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
    title: data?.name || t('physio.patients_patient_profile_page.patient'),
    breadcrumbs: [
      { url: '/physio-dashboard/patients', label: t('physio.patients_patient_profile_page.patients') },
      { url: null, label: data?.name || t('physio.patients_patient_profile_page.patient') },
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
      toast({ title: mode === 'create' ? t('physio.patients_patient_profile_page.case_created') : t('physio.patients_patient_profile_page.case_updated'), status: 'success' });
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
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.patients_patient_profile_page.could_not_update_reminders'), status: 'danger' }),
  });

  const unlink = useMutation({
    mutationFn: async () => api.post(`/physio/patients/${encodeURIComponent(patientId)}/unlink`, { confirm: 'DELETE' }),
    onSuccess: () => {
      toast({ title: t('physio.patients_patient_profile_page.patient_removed_from_your_list'), status: 'success' });
      window.location.assign('/physio-dashboard/patients');
    },
    onError: (error) => {
      const reasons = (error as { response?: { data?: { reasons?: string[] } } }).response?.data?.reasons;
      if (reasons && reasons.length > 0) {
        setDeleteOpen(false);
        setBlocked(reasons);
        return;
      }
      toast({ title: axiosMessage(error) || t('physio.patients_patient_profile_page.could_not_remove_this_patient'), status: 'danger' });
    },
  });

  const activation = useMutation({
    mutationFn: async () => (await api.post(`/physio/patients/${encodeURIComponent(patientId)}/activation`)).data,
    onSuccess: (body) => {
      toast({ title: body.data.message, body: body.data.detail, status: 'success' });
      setActivationOpen(false);
      refresh();
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.patients_patient_profile_page.could_not_send_the_activation_link'), status: 'danger' }),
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
    return <p>{t('physio.patients_patient_profile_page.choose_a_patient')}</p>;
  }
  if (!data) {
    return profile.isError ? <Page><ErrorState onRetry={() => void profile.refetch()} retrying={profile.isFetching} /></Page> : null;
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
      header: t('physio.patients_patient_profile_page.case_title'),
      render: (row) => (
        <div className="min-w-0">
          <Text weight="medium">{row.title || '—'}</Text>
          {row.cause ? <Text tone="muted" size="label">{row.cause}</Text> : null}
        </div>
      ),
    },
    { key: 'body_area', header: t('physio.patients_patient_profile_page.body_area'), hideBelow: 'lg', render: (row) => row.body_area || '—' },
    {
      key: 'severity',
      header: t('physio.patients_patient_profile_page.severity'),
      hideBelow: 'lg',
      render: (row) => (row.severity ? (SEVERITY[row.severity] ?? '—') : '—'),
    },
    { key: 'assessment', header: t('physio.patients_patient_profile_page.assessment'), hideBelow: 'xl', render: (row) => row.assessment },
    { key: 'status', header: t('physio.patients_patient_profile_page.status'), render: (row) => <CaseStatus status={row.status} /> },
    { key: 'injury_date', header: t('physio.patients_patient_profile_page.start_date'), hideBelow: 'lg', render: (row) => row.injury_date ?? '—' },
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
              aria-label={t('physio.patients_patient_profile_page.edit_case')}
              title={t('physio.patients_patient_profile_page.edit_case')}
              onClick={() => beginEdit(row)}
              icon={<Icon icon={PencilIcon} />}
            >{t('physio.patients_patient_profile_page.edit_case')}</Button>
          ) : null}
          <ButtonLink
            to={row.href}
            variant="secondary"
            size="sm"
            iconOnly
            aria-label={t('physio.patients_patient_profile_page.view_case_details')}
            title={t('physio.patients_patient_profile_page.view_case_details')}
            icon={<Icon icon={EyeIcon} />}
          >{t('physio.patients_patient_profile_page.view_case_details')}</ButtonLink>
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
                <span>{t('physio.patients_patient_profile_page.file')}</span>
                <span dir="ltr">{data.file_no}</span>
                <Button
                  variant="secondary"
                  size="sm"
                  type="button"
                  aria-label={t('physio.patients_patient_profile_page.copy_file_number')}
                  onClick={() => {
                    void navigator.clipboard?.writeText(data.file_no ?? '').then(() => {
                      setCopied(true);
                      window.setTimeout(() => setCopied(false), 1500);
                    });
                  }}
                  icon={copied ? <Icon icon={CheckIcon} /> : <Icon icon={ClipboardCopyIcon} />}
                >
                  {copied ? t('physio.patients_patient_profile_page.copied') : t('physio.patients_patient_profile_page.copy')}
                </Button>
              </Cluster>
            ) : undefined
          }
          badges={(
            <Cluster>
              <Badge tone={active ? 'success' : 'neutral'}>{active ? t('physio.patients_patient_profile_page.active') : t('physio.patients_patient_profile_page.inactive')}</Badge>
              {!data.reminders_enabled ? <Badge tone="warning">{t('physio.patients_patient_profile_page.reminders_off')}</Badge> : null}
            </Cluster>
          )}
          actions={(
            <Cluster>
              <Button variant="secondary" type="button" onClick={() => setBookingOpen(true)} icon={<Icon icon={CalendarDaysIcon} />}>{t('physio.patients_patient_profile_page.schedule')}</Button>
              <DropdownMenu
                align="end"
                trigger={(
                  <Button variant="secondary" size="sm" iconOnly type="button" aria-label={t('physio.patients_patient_profile_page.more_actions')} icon={<Icon icon={EllipsisVerticalIcon} />}>{t('physio.patients_patient_profile_page.more_actions')}</Button>
                )}
              >
                <DropdownMenuLinkItem>
                  <PanelLink to={data.links.appointments}>
                    <Icon icon={CalendarDaysIcon} />{t('physio.patients_patient_profile_page.appointment_chain')}</PanelLink>
                </DropdownMenuLinkItem>
                <DropdownMenuItem onSelect={() => setDocsOpen(true)} icon={<Icon icon={FolderIcon} />}>{t('physio.patients_patient_profile_page.global_documents')}</DropdownMenuItem>
                <DropdownMenuItem onSelect={() => setExportOpen(true)} icon={<Icon icon={DownloadIcon} />}>{t('physio.patients_patient_profile_page.export_record')}</DropdownMenuItem>
                {data.reminders_enabled ? (
                  <DropdownMenuItem onSelect={() => { setRemindersNext(false); setRemindersOpen(true); }} icon={<Icon icon={BellOffIcon} />}>{t('physio.patients_patient_profile_page.turn_off_appointment_reminders')}</DropdownMenuItem>
                ) : data.reminders_locked_by ? (
                  <DropdownMenuItem disabled icon={<Icon icon={BellOffIcon} />}>{t('physio.patients_patient_profile_page.turned_off_by')}{data.reminders_locked_by}
                  </DropdownMenuItem>
                ) : (
                  <DropdownMenuItem onSelect={() => { setRemindersNext(true); setRemindersOpen(true); }} icon={<Icon icon={BellIcon} />}>{t('physio.patients_patient_profile_page.turn_on_appointment_reminders')}</DropdownMenuItem>
                )}
                {data.activation.can_send || data.activation.can_resend ? (
                  <DropdownMenuItem onSelect={() => setActivationOpen(true)} icon={<Icon icon={SendIcon} />}>
                    {data.activation.can_resend ? t('physio.patients_patient_profile_page.resend_activation_link') : t('physio.patients_patient_profile_page.send_activation_link')}
                  </DropdownMenuItem>
                ) : null}
                {data.can_remove ? (
                  <DropdownMenuItem tone="danger" onSelect={() => { setDeleteText(''); setDeleteOpen(true); }} icon={<Icon icon={UnlinkIcon} />}>{t('physio.patients_patient_profile_page.remove_from_list')}</DropdownMenuItem>
                ) : null}
              </DropdownMenu>
            </Cluster>
          )}
        />

        <Card title={t('physio.patients_patient_profile_page.patient_information')} subtitle={t('physio.patients_patient_profile_page.demographics_and_contact')}>
          <Stack gap="4">
            <DescriptionList
              columns={2}
              items={[
                { label: t('physio.patients_patient_profile_page.gender_age'), value: `${data.gender ?? '—'}${data.age ? ` · ${data.age}` : ''}` },
                { label: t('physio.patients_patient_profile_page.phone'), value: data.phone ?? '—' },
                { label: t('physio.patients_patient_profile_page.email'), value: data.email ?? '—' },
                { label: t('physio.patients_patient_profile_page.cases'), value: `${data.active_cases} active of ${data.total_cases}` },
                {
                  label: t('physio.patients_patient_profile_page.next_visit'),
                  value: data.next_appointment
                    ? `${data.next_appointment.date}${data.next_appointment.time ? ` ${data.next_appointment.time}` : ''}`
                    : 'No upcoming visit',
                },
              ]}
            />
            {data.folders.length > 0 ? (
              <div className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                {data.folders.map((folder) => (
                  <LinkCard key={folder.key} to={folder.href} title={folder.title} badge={<Badge>{folder.count}</Badge>} description={folder.desc} />
                ))}
              </div>
            ) : null}
          </Stack>
        </Card>

        <BookingStrikesCard patientId={patientId} />

        <div id="section-cases">
          <Card title={t('physio.patients_patient_profile_page.cases')}>
            <Stack gap="4">
              <Toolbar
                search={(
                  <SearchInput
                    value={caseSearch}
                    placeholder={t('physio.patients_patient_profile_page.search_by_case_title')}
                    onChange={(value) => { setCaseSearch(value); setCasePage(1); }}
                  />
                )}
                actions={(
                  <Button
                    variant="primary"
                    type="button"
                    onClick={() => { setCaseForm(blankCase(new Date().toISOString().slice(0, 10))); setCaseErrors({}); setCreateOpen(true); }}
                    icon={<Icon icon={PlusIcon} />}
                  >{t('physio.patients_patient_profile_page.new_case')}</Button>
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
                      title={t('physio.patients_patient_profile_page.no_cases_yet')}
                      description={t('physio.patients_patient_profile_page.open_a_new_case_to_start_tracking_this')}
                      icon={FolderIcon}
                      size="compact"
                    />
                  ) : (
                    <EmptyState
                      title={t('physio.patients_patient_profile_page.no_cases_match_your_search')}
                      description={t('physio.patients_patient_profile_page.try_a_different_title_or_clear_the_search')}
                      icon={SearchIcon}
                      size="compact"
                    />
                  )
                }
                pagination={pageCount > 1 ? { page: Math.min(casePage, pageCount), lastPage: pageCount, onPage: setCasePage } : undefined}
                rowProps={(row) => ({ 'aria-label': t('physio.patients_patient_profile_page.view_case_value', { value: row.title || row.id }) })}
              />
            </Stack>
          </Card>
        </div>
      </Stack>

      <CaseFormModal title={t('physio.patients_patient_profile_page.new_case')} open={createOpen} busy={saveCase.isPending} form={caseForm} errors={caseErrors} areas={data.body_areas} editing={false} onChange={setCaseForm} onClose={() => setCreateOpen(false)} onSubmit={() => saveCase.mutate('create')} />
      <CaseFormModal title={t('physio.patients_patient_profile_page.edit_case')} open={editOpen} busy={saveCase.isPending} form={caseForm} errors={caseErrors} areas={data.body_areas} editing onChange={setCaseForm} onClose={() => setEditOpen(false)} onSubmit={() => saveCase.mutate('edit')} />

      <ConfirmModal title={remindersNext ? t('physio.patients_patient_profile_page.turn_reminders_on') : t('physio.patients_patient_profile_page.turn_reminders_off')} dialogId="reminders" open={remindersOpen} locked={reminders.isPending} onClose={() => setRemindersOpen(false)} onConfirm={() => reminders.mutate(remindersNext)} confirmLabel={t('physio.patients_patient_profile_page.confirm')} busy={reminders.isPending} busyLabel={t('physio.patients_patient_profile_page.saving')} confirmDisabled={reminders.isPending}>
        <p>{remindersNext ? t('physio.patients_patient_profile_page.upcoming_appointments_can_send_reminders_again') : t('physio.patients_patient_profile_page.scheduled_reminders_for_upcoming_appointments_will_be_cancelled')}</p>
      </ConfirmModal>

      <ConfirmModal title={t('physio.patients_patient_profile_page.remove_from_your_list')} dialogId="delete-patient" variant="alert" open={deleteOpen} locked={unlink.isPending} onClose={() => setDeleteOpen(false)} onConfirm={() => unlink.mutate()} confirmLabel={t('physio.patients_patient_profile_page.remove')} busy={unlink.isPending} busyLabel={t('physio.patients_patient_profile_page.removing')} confirmDisabled={deleteText.trim().toUpperCase() !== 'DELETE' || unlink.isPending}>
        <p>{t('physio.patients_patient_profile_page.type_delete_to_remove')}{data.name}{t('physio.patients_patient_profile_page.from_your_list')}</p>
        <Input aria-label={t('physio.patients_patient_profile_page.type_delete')} value={deleteText} onChange={(event) => setDeleteText(event.target.value)} />
      </ConfirmModal>

      <ConfirmModal title={t('physio.patients_patient_profile_page.cannot_remove_this_patient')} dialogId="unlink-blocked" variant="alert" open={blocked.length > 0} onClose={() => setBlocked([])}>
        <BulletList items={blocked} />
      </ConfirmModal>

      <ConfirmModal title={data.activation.can_resend ? t('physio.patients_patient_profile_page.resend_activation_link_2') : t('physio.patients_patient_profile_page.send_activation_link_2')} dialogId="activation" open={activationOpen} locked={activation.isPending} onClose={() => setActivationOpen(false)} onConfirm={() => activation.mutate()} confirmLabel={t('physio.patients_patient_profile_page.send')} busy={activation.isPending} busyLabel={t('physio.patients_patient_profile_page.sending')} confirmDisabled={activation.isPending}>
        <p>{t('physio.patients_patient_profile_page.a_whatsapp_message_goes_to')}{data.activation.phone || t('physio.patients_patient_profile_page.the_phone_on_file')}.</p>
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
  const suggestions = useCaseSuggestions(open);
  return (
    <FormModal title={title} dialogId={editing ? 'edit-case' : 'create-case'} open={open} locked={busy} onClose={onClose}>
      <form onSubmit={(event) => { event.preventDefault(); onSubmit(); }}>
        <Fieldset disabled={busy}>
          <Stack gap="4">
            <Grid>
              <Field id="case-title" label={t('physio.patients_patient_profile_page.title')} error={field('title')} full>
                <Input id="case-title" value={form.title} suggestions={suggestions?.titles} onChange={(event) => onChange({ ...form, title: event.target.value })} />
              </Field>
              <Field id="case-area" label={t('physio.patients_patient_profile_page.body_area')} error={field('body_area')}>
                <Select id="case-area" value={form.body_area} onChange={(event) => onChange({ ...form, body_area: event.target.value })}>
                  <option value="">{t('physio.patients_patient_profile_page.select')}</option>
                  {areas.map((area) => <option key={area} value={area}>{area}</option>)}
                </Select>
              </Field>
              <Field id="case-severity" label={t('physio.patients_patient_profile_page.severity')}>
                <Select id="case-severity" value={form.severity} onChange={(event) => onChange({ ...form, severity: event.target.value })}>
                  <option value="">{t('physio.patients_patient_profile_page.select')}</option>
                  <option value="mild">{t('physio.patients_patient_profile_page.mild')}</option>
                  <option value="moderate">{t('physio.patients_patient_profile_page.moderate')}</option>
                  <option value="severe">{t('physio.patients_patient_profile_page.severe')}</option>
                </Select>
              </Field>
              <Field id="case-date" label={t('physio.patients_patient_profile_page.start_date')} error={field('injury_date')}>
                <DatePicker id="case-date" value={form.injury_date} onChange={(value) => onChange({ ...form, injury_date: value })} />
              </Field>
              <Field id="case-type" label={t('physio.patients_patient_profile_page.injury_type')}>
                <Input id="case-type" value={form.injury_type} suggestions={suggestions?.injury_types} onChange={(event) => onChange({ ...form, injury_type: event.target.value })} />
              </Field>
              <Field id="case-cause" label={t('physio.patients_patient_profile_page.cause')}>
                <Input id="case-cause" value={form.cause} suggestions={suggestions?.causes} onChange={(event) => onChange({ ...form, cause: event.target.value })} />
              </Field>
              <Field id="case-diagnose" label={t('physio.patients_patient_profile_page.diagnosis')} full>
                <Textarea id="case-diagnose" value={form.diagnose} onChange={(event) => onChange({ ...form, diagnose: event.target.value })} />
              </Field>
              <Field id="case-notes" label={t('physio.patients_patient_profile_page.notes')} full>
                <Textarea id="case-notes" value={form.notes} onChange={(event) => onChange({ ...form, notes: event.target.value })} />
              </Field>
              {editing ? (
                <>
                  <Field id="case-status" label={t('physio.patients_patient_profile_page.status')}>
                    <Select id="case-status" value={form.status} onChange={(event) => onChange({ ...form, status: event.target.value })}>
                      <option value="active">{t('physio.patients_patient_profile_page.active')}</option>
                      <option value="on_hold">{t('physio.patients_patient_profile_page.on_hold_2')}</option>
                      <option value="closed">{t('physio.patients_patient_profile_page.closed')}</option>
                    </Select>
                  </Field>
                  {form.status === 'closed' ? (
                    <Field id="case-end" label={t('physio.patients_patient_profile_page.end_date')}>
                      <DatePicker id="case-end" value={form.end_date} onChange={(value) => onChange({ ...form, end_date: value })} />
                    </Field>
                  ) : null}
                </>
              ) : null}
            </Grid>
            <Cluster>
              <Button variant="primary" type="submit" disabled={busy} busy={busy} busyLabel={t('physio.patients_patient_profile_page.saving')}>{t('physio.patients_patient_profile_page.save_changes')}</Button>
            </Cluster>
          </Stack>
        </Fieldset>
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
  const [deleting, setDeleting] = useState<DocFile | null>(null);
  const upload = useMutation({
    mutationFn: async (file: File) => {
      const body = new FormData();
      body.append('group', group);
      body.append('files[]', file);
      await api.post(`/physio/patients/${encodeURIComponent(patientId)}/documents`, body);
    },
    onSuccess: () => {
      toast({ title: t('physio.patients_patient_profile_page.file_added'), status: 'success' });
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.patientDocuments(patientId) });
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.patients_patient_profile_page.could_not_upload_the_file'), status: 'danger' }),
  });
  const remove = useMutation({
    mutationFn: async (file: DocFile) => api.delete(`/physio/patients/${encodeURIComponent(patientId)}/documents/${file.kind}/${encodeURIComponent(file.id)}`),
    onSuccess: () => {
      setDeleting(null);
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.patientDocuments(patientId) });
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.patients_patient_profile_page.could_not_delete_the_file'), status: 'danger' }),
  });

  return (
    <>
    <FormModal title={t('physio.patients_patient_profile_page.global_documents')} dialogId="global-documents" open={open} locked={upload.isPending} onClose={onClose} size="wide">
      <Stack gap="4">
        <Grid>
          <Field id="doc-group" label={t('physio.patients_patient_profile_page.upload_group')}>
            <Select id="doc-group" value={group} onChange={(event) => setGroup(event.target.value)}>
              {(docs.data ?? [{ key: 'general', title: t('physio.patients_patient_profile_page.general'), open: true, files: [] }]).map((item) => (
                <option key={item.key} value={item.key} disabled={!item.open && item.key !== 'general'}>{item.title}</option>
              ))}
            </Select>
          </Field>
          <Field id="doc-upload" label={t('physio.patients_patient_profile_page.add_file')} hint={t('physio.patients_patient_profile_page.pdf_or_image_up_to_20_mb')}>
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

        {docs.isPending ? <Text tone="muted">{t('physio.patients_patient_profile_page.loading_documents')}</Text> : null}
        {docs.isError ? <Alert tone="danger">{t('physio.patients_patient_profile_page.could_not_load_documents')}</Alert> : null}

        <Stack gap="4">
          {(docs.data ?? []).map((item) => (
            <Stack key={item.key} gap="2">
              <Cluster>
                <Text as="h3" size="base" weight="semibold">{item.title}</Text>
                <Text as="span" tone="muted">{item.files.length} {item.files.length === 1 ? 'file' : 'files'}</Text>
              </Cluster>
              {item.files.length === 0 ? (
                <Text tone="muted">{t('physio.patients_patient_profile_page.no_files_in_this_group')}</Text>
              ) : (
                <List>
                  {item.files.map((file) => (
                    <ListRow
                      key={file.id}
                      title={(
                        <TextButton
                          onClick={async () => {
                            const response = await api.get<{ data: { url: string } }>(`/physio/patients/${encodeURIComponent(patientId)}/documents/${file.kind}/${encodeURIComponent(file.id)}/url`);
                            window.open(response.data.data.url, '_blank', 'noopener');
                          }}
                        >
                          {file.name}
                        </TextButton>
                      )}
                      meta={file.size}
                      trailing={file.can_delete ? (
                        <Button variant="secondary" type="button" disabled={remove.isPending} onClick={() => setDeleting(file)}>{t('physio.patients_patient_profile_page.delete')}</Button>
                      ) : undefined}
                    />
                  ))}
                </List>
              )}
            </Stack>
          ))}
        </Stack>
      </Stack>
    </FormModal>
    <ConfirmModal
      title={t('physio.patients_patient_profile_page.delete_file')}
      dialogId="global-documents-delete"
      open={deleting !== null}
      locked={remove.isPending}
      onClose={() => setDeleting(null)}
      onConfirm={() => { if (deleting) remove.mutate(deleting); }}
      confirmLabel={t('physio.patients_patient_profile_page.delete')}
      busy={remove.isPending}
      busyLabel={t('physio.patients_patient_profile_page.deleting')}
      variant="danger"
    >
      <p>{t('physio.patients_patient_profile_page.delete_file_body', { name: deleting?.name ?? '' })}</p>
    </ConfirmModal>
    </>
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
    <FormModal title={t('physio.patients_patient_profile_page.export_patient_record')} subtitle={`${name}${fileNo ? ` · File No ${fileNo}` : ''}`} dialogId="export-record-modal" open={open} locked={busy} onClose={onClose}>
      <form onSubmit={async (event) => {
        event.preventDefault();
        setBusy(true);
        const queued = await queuePanelExport('/physio-dashboard/exports/patient-record', { patient_id: patientId, sections });
        setBusy(false);
        if (queued) onClose();
      }}>
        <Stack gap="4">
          <Field id="export-scope" label={t('physio.patients_patient_profile_page.scope')} hint={scope === 'full' ? t('physio.patients_patient_profile_page.includes_personal_info_history_cases_and_notes') : t('physio.patients_patient_profile_page.includes_cases_and_notes_only')}>
            <div id="export-scope" role="group" aria-label={t('physio.patients_patient_profile_page.export_scope')} className="flex flex-wrap gap-2">
              <Button variant={scope === 'full' ? 'primary' : 'secondary'} type="button" onClick={() => onScope('full')}>{t('physio.patients_patient_profile_page.full_record')}</Button>
              <Button variant={scope === 'cases' ? 'primary' : 'secondary'} type="button" onClick={() => onScope('cases')}>{t('physio.patients_patient_profile_page.cases_only')}</Button>
            </div>
          </Field>
          <Cluster>
            <Button variant="primary" type="submit" disabled={busy} busy={busy} busyLabel={t('physio.patients_patient_profile_page.generating')}>{t('physio.patients_patient_profile_page.generate_pdf')}</Button>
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
      toast({ title: t('physio.patients_patient_profile_page.appointment_booked_successfully'), status: 'success' });
      onBooked();
      onClose();
    },
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.patients_patient_profile_page.could_not_book_appointment'), status: 'danger' }),
  });
  const data = options.data;

  return (
    <FormModal title={t('physio.patients_patient_profile_page.schedule')} dialogId="booking" open={open} locked={save.isPending} onClose={onClose} size="wide">
      <form onSubmit={(event) => { event.preventDefault(); save.mutate(); }}>
        <Fieldset disabled={save.isPending}>
          <Stack gap="4">
            <Grid>
              <Field id="booking-date" label={t('physio.patients_patient_profile_page.date')} required>
                <DatePicker id="booking-date" required value={form.bookingDate} onChange={(value) => setForm({ ...form, bookingDate: value })} />
              </Field>
              <Field id="booking-hour" label={t('physio.patients_patient_profile_page.hour')}>
                <Input id="booking-hour" value={form.bookingTimeHour} onChange={(event) => setForm({ ...form, bookingTimeHour: event.target.value })} />
              </Field>
              <Field id="booking-minute" label={t('physio.patients_patient_profile_page.minute')}>
                <Input id="booking-minute" value={form.bookingTimeMinute} onChange={(event) => setForm({ ...form, bookingTimeMinute: event.target.value })} />
              </Field>
              <Field id="booking-period" label={t('physio.patients_patient_profile_page.am_or_pm')}>
                <Select id="booking-period" value={form.bookingTimePeriod} onChange={(event) => setForm({ ...form, bookingTimePeriod: event.target.value })}>
                  <option value="AM">{t('physio.patients_patient_profile_page.am')}</option>
                  <option value="PM">{t('physio.patients_patient_profile_page.pm')}</option>
                </Select>
              </Field>
              <Field id="booking-duration" label={t('physio.patients_patient_profile_page.duration')}>
                <Select id="booking-duration" value={form.bookingDuration} onChange={(event) => setForm({ ...form, bookingDuration: event.target.value })}>
                  {Object.entries(data?.durations ?? { '45': '45 min' }).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </Select>
              </Field>
              <Field id="booking-type" label={t('physio.patients_patient_profile_page.type')}>
                <Select id="booking-type" value={form.bookingType} onChange={(event) => setForm({ ...form, bookingType: event.target.value })}>
                  {Object.entries(data?.types ?? { followup: 'Follow-up' }).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </Select>
              </Field>
              <Field id="booking-location" label={t('physio.patients_patient_profile_page.location')}>
                <Select id="booking-location" value={form.bookingLocationType} onChange={(event) => setForm({ ...form, bookingLocationType: event.target.value })}>
                  <option value="clinic">{t('physio.patients_patient_profile_page.clinic')}</option>
                  <option value="private">{t('physio.patients_patient_profile_page.private')}</option>
                </Select>
              </Field>
              {form.bookingLocationType === 'clinic' ? (
                <Field id="booking-clinic" label={t('physio.patients_patient_profile_page.clinic_location')}>
                  <Select id="booking-clinic" value={form.bookingTherapistLocationId || data?.default_location_id || ''} onChange={(event) => setForm({ ...form, bookingTherapistLocationId: event.target.value })}>
                    {(data?.locations ?? []).map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}
                  </Select>
                </Field>
              ) : null}
              <Field id="booking-notes" label={t('physio.patients_patient_profile_page.notes')} full>
                <Textarea id="booking-notes" value={form.bookingNotes} onChange={(event) => setForm({ ...form, bookingNotes: event.target.value })} />
              </Field>
            </Grid>
            {!data?.reminders_enabled && data ? <Alert tone="warning">{t('physio.patients_patient_profile_page.reminders_are_off_for_this_patient')}</Alert> : null}
            <Cluster>
              <Button variant="primary" type="submit" disabled={save.isPending} busy={save.isPending} busyLabel={t('physio.patients_patient_profile_page.booking')}>{t('physio.patients_patient_profile_page.book_appointment')}</Button>
            </Cluster>
          </Stack>
        </Fieldset>
      </form>
    </FormModal>
  );
}
