import { ErrorState } from '@/components/common/ErrorState';
import { Text } from '@/components/common/Text';
import { Textarea } from '@/components/common/Textarea';
import { Select } from '@/components/common/Select';
import { Input } from '@/components/common/Input';
import { SearchInput } from '@/components/common/SearchInput';
import { Field } from '@/components/common/Field';
import { Button } from '@/components/common/Button';
import { BulletList } from '@/components/common/BulletList';
import { Fieldset } from '@/components/common/Fieldset';
import { Alert } from '@/components/common/Alert';
import { useEffect, useMemo, useState } from 'react';
import { BellIcon, BellOffIcon, CalendarDaysIcon, DownloadIcon, EllipsisVerticalIcon, EyeIcon, FileTextIcon, FolderIcon, HeartIcon, Icon, PencilIcon, PlusIcon, SearchIcon, SendIcon, UnlinkIcon } from '@/components/common/icons';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Breadcrumb } from '@/components/common/Breadcrumb';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { FolderTile } from '@/components/common/FolderTile';
import { InfoChip } from '@/components/common/InfoChip';
import { InfoActions, InfoGroup, InfoGroups } from '@/components/common/InfoGroup';
import { InlineLink } from '@/components/common/InlineLink';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { RecordCard } from '@/components/common/RecordCard';
import { RowActions } from '@/components/common/RowActions';
import { SectionCard } from '@/components/common/SectionCard';
import { StatusDot, type StatusDotTone } from '@/components/common/StatusDot';
import { useCollapsiblePersist } from '@/components/common/useCollapsiblePersist';
import { AppointmentBookingFields, fromBookingPatch, toBookingErrors, toBookingFields } from '../../shared/appointments/AppointmentBookingFields';
import { DropdownMenu, DropdownMenuItem, DropdownMenuLinkItem } from '@/components/common/DropdownMenu';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { EmptyState } from '@/components/common/EmptyState';
import { Grid, Stack } from '@/components/common/layout/layout';
import { PageIdentityHeader } from '@/components/common/layout/PageIdentityHeader';
import {
  unlinkBlockedReasons,
  useCreateCase,
  usePatientProfile,
  useSendPatientActivation,
  useSetPatientReminders,
  useUnlinkPatient,
  useUpdateCase,
  type CaseFields,
  type PatientProfile,
  type ProfileCase,
} from '@/lib/api/physio/patientProfile';
import { DocumentsModal } from './DocumentsModal';
import { ExportRecordModal } from './ExportRecordModal';
import { useBookPatientAppointment, usePatientAppointments, type PatientBookingFields } from '@/lib/api/physio/appointments';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import { useIsMobile } from '@/lib/hooks/use-mobile';
import { formatDay, formatMonthDay } from '@/lib/dates/format';
import { useLocale } from '@/lib/i18n/I18nProvider';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { Page } from '@/components/common/layout/Page';
import { BookingStrikesCard } from './BookingStrikesCard';
import { useCaseSuggestions } from '@/lib/api/physio/cases';
import { PatientRecordNav } from './PatientRecordNav';
import { DatePicker } from '@/components/common/DatePicker';
import { t, tChoice } from '@/lib/i18n/t';

const SEVERITY = new Set(['mild', 'moderate', 'severe']);
const PATIENTS_URL = '/physio-dashboard/patients';
/** The Filament page's theralinkPhysioUiPrefs keys for the two folding cards (values 'true' / 'false'). */
const INFO_OPEN_KEY = 'theralink.physio.patientProfile.infoOpen';
const CASES_OPEN_KEY = 'theralink.physio.patientProfile.casesOpen';
const PAGE_SIZE = 10;

const STATUS_TONE: Record<string, StatusDotTone> = { active: 'success', on_hold: 'warning' };

/** "● Active" / "● On Hold" / "● Closed": a dot and text, no pill (as on the production profile). */
function CaseStatus({ status, size }: { status: string; size?: 'sm' | 'md' }) {
  const label = status === 'active'
    ? t('physio.patients_patient_profile_page.active')
    : status === 'on_hold' ? t('physio.patients_patient_profile_page.on_hold') : t('physio.patients_patient_profile_page.closed');

  return <StatusDot tone={STATUS_TONE[status] ?? 'neutral'} size={size}>{label}</StatusDot>;
}

const severityLabel = (row: ProfileCase): string | null =>
  row.severity && SEVERITY.has(row.severity) ? t(`physio.patients_patient_profile_page.${row.severity}`) : null;

const today = (): string => new Date().toISOString().slice(0, 10);

function blankCase(): CaseFields {
  return { title: '', body_area: '', severity: '', injury_type: '', cause: '', injury_date: today(), diagnose: '', notes: '', discharge_summary: '', status: 'active', end_date: '' };
}

function caseFields(row: ProfileCase): CaseFields {
  return { title: row.title, body_area: row.body_area ?? '', severity: row.severity ?? '', injury_type: row.injury_type ?? '', cause: row.cause ?? '', injury_date: row.injury_date ?? '', diagnose: row.diagnose ?? '', notes: row.notes ?? '', discharge_summary: row.discharge_summary ?? '', status: row.status, end_date: row.end_date ?? '' };
}

function blankBooking(): PatientBookingFields {
  return { bookingDate: today(), bookingTimeHour: '9', bookingTimeMinute: '00', bookingTimePeriod: 'AM', bookingDuration: '45', bookingType: 'followup', bookingLocationType: 'clinic', bookingTherapistLocationId: '', bookingNotes: '' };
}

export function PatientProfilePage() {
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const { locale } = useLocale();
  const patientId = params.get('patient_id') ?? '';
  const profileUrl = `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`;
  const profile = usePatientProfile(patientId);
  const data = profile.data;
  const name = data?.name || t('physio.patients_patient_profile_page.patient');
  // The trail is drawn in the page body, so the top bar keeps the panel label ("Physio"), as on the Filament page.
  usePageMeta({ title: name, header: 'panel' });

  const [caseSearch, setCaseSearch] = useState('');
  const [casePage, setCasePage] = useState(1);
  const [casesOpen, setCasesOpen] = useCollapsiblePersist({ defaultOpen: true, persistKey: CASES_OPEN_KEY });
  const [scrollRequest, setScrollRequest] = useState(0);
  const [remindersOpen, setRemindersOpen] = useState(false);
  const [remindersNext, setRemindersNext] = useState(false);
  const [deleteOpen, setDeleteOpen] = useState(false);
  const [deleteText, setDeleteText] = useState('');
  const [blocked, setBlocked] = useState<string[]>([]);
  const [activationOpen, setActivationOpen] = useState(false);
  const [docsOpen, setDocsOpen] = useState(false);
  const [exportOpen, setExportOpen] = useState(false);

  /** Opens the cases card, then scrolls to it once it is drawn open (the Filament page's scrollToCases). */
  const scrollToCases = () => {
    setCasesOpen(true);
    setScrollRequest((count) => count + 1);
  };

  useEffect(() => {
    if (scrollRequest > 0) {
      document.getElementById('section-cases')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }, [scrollRequest]);

  useEffect(() => {
    if (data?.patient_id !== undefined && window.location.hash === '#section-cases') {
      scrollToCases();
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [data?.patient_id]);

  const createCase = useFormModal(useCreateCase(patientId), { empty: blankCase, variables: (fields) => fields });
  const editCase = useFormModal(useUpdateCase(patientId), {
    empty: blankCase,
    variables: (fields, row: ProfileCase | null) => ({ ...fields, id: row?.id ?? '' }),
  });
  const booking = useFormModal(useBookPatientAppointment(patientId), {
    empty: blankBooking,
    variables: (fields) => fields,
  });
  const reminders = useSetPatientReminders(patientId);
  const unlink = useUnlinkPatient(patientId);
  const activation = useSendPatientActivation(patientId);

  const removePatient = () => unlink.mutate(undefined, {
    onSuccess: () => window.location.assign(PATIENTS_URL),
    onError: (error) => {
      const reasons = unlinkBlockedReasons(error);
      if (reasons.length > 0) {
        setDeleteOpen(false);
        setBlocked(reasons);
      }
    },
  });

  const filtered = useMemo(() => {
    const term = caseSearch.trim().toLowerCase();
    const cases = data?.cases ?? [];
    if (term === '') return cases;
    return cases.filter((row) => row.title.toLowerCase().includes(term));
  }, [data?.cases, caseSearch]);
  const pageCount = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
  const currentPage = Math.min(casePage, pageCount);
  const pageRows = filtered.slice((currentPage - 1) * PAGE_SIZE, currentPage * PAGE_SIZE);

  const trail = (
    <Breadcrumb
      appearance="page"
      truncate
      items={[
        { url: PATIENTS_URL, label: t('physio.patients_patient_profile_page.patients') },
        { url: null, label: name },
      ]}
    />
  );

  if (patientId === '') {
    return <Page><EmptyState title={t('physio.patients_patient_profile_page.choose_a_patient')} icon={SearchIcon} /></Page>;
  }
  if (!data) {
    return (
      <Page>
        <Stack gap="3">
          {trail}
          <PatientRecordNav patientId={patientId} current="overview" profileUrl={profileUrl} compactOnly />
          {profile.isError ? <ErrorState onRetry={() => void profile.refetch()} retrying={profile.isFetching} /> : <PageSkeleton variant="detail" />}
        </Stack>
      </Page>
    );
  }

  const active = data.active_cases > 0;
  const editAction = (row: ProfileCase) => (row.closed ? undefined : {
    label: t('physio.patients_patient_profile_page.edit_case'),
    icon: <Icon icon={PencilIcon} />,
    onSelect: () => editCase.openWith(caseFields(row), row),
  });
  const caseActions = (row: ProfileCase) => (
    <RowActions
      variant="outlined"
      label={row.title || row.id}
      primary={editAction(row)}
      secondary={{ label: t('physio.patients_patient_profile_page.view_case_details'), icon: <Icon icon={EyeIcon} />, to: row.href, tone: 'view' }}
    />
  );
  const columns: DataTableColumn<ProfileCase>[] = [
    {
      key: 'index',
      header: '#',
      tone: 'muted',
      render: (row) => String((currentPage - 1) * PAGE_SIZE + pageRows.indexOf(row) + 1),
    },
    {
      key: 'title',
      header: t('physio.patients_patient_profile_page.case_title'),
      render: (row) => <CaseTitle row={row} />,
    },
    { key: 'body_area', header: t('physio.patients_patient_profile_page.body_area'), render: (row) => row.body_area || '—' },
    { key: 'severity', header: t('physio.patients_patient_profile_page.severity'), render: (row) => severityLabel(row) ?? '—' },
    {
      key: 'assessment',
      header: t('physio.patients_patient_profile_page.assessment'),
      render: (row) => (row.assessment === 'done' ? t('physio.patients_patient_profile_page.done') : t('physio.patients_patient_profile_page.pending')),
    },
    { key: 'status', header: t('physio.patients_patient_profile_page.status'), render: (row) => <CaseStatus status={row.status} /> },
    { key: 'injury_date', header: t('physio.patients_patient_profile_page.start_date'), render: (row) => formatDay(row.injury_date, locale) ?? '—' },
    { key: 'actions', header: '', align: 'end', render: caseActions },
  ];

  const moreActions = (
    <DropdownMenu
      align="end"
      trigger={(
        <Button variant="outlined" size="record" iconOnly type="button" aria-label={t('physio.patients_patient_profile_page.more_actions')} icon={<Icon icon={EllipsisVerticalIcon} />}>{t('physio.patients_patient_profile_page.more_actions')}</Button>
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
  );

  return (
    <Page>
      <Stack gap="3">
        {trail}
        <PatientRecordNav patientId={patientId} current="overview" profileUrl={profileUrl} appointmentsUrl={data.links.appointments} compactOnly />

        <PageIdentityHeader
          initials={data.initials}
          name={data.name}
          badges={!data.reminders_enabled ? <Badge tone="warning">{t('physio.patients_patient_profile_page.reminders_off')}</Badge> : undefined}
          actions={(
            <>
              <Button variant="tinted" size="record" type="button" onClick={() => booking.openWith()} icon={<Icon icon={CalendarDaysIcon} />}>{t('physio.patients_patient_profile_page.schedule')}</Button>
              {moreActions}
            </>
          )}
        />

        <PatientInfoCard data={data} patientId={patientId} active={active} onCases={scrollToCases} onBook={() => booking.openWith()} />

        <BookingStrikesCard patientId={patientId} />

        <SectionCard
          anchorId="section-cases"
          collapsible
          open={casesOpen}
          onOpenChange={setCasesOpen}
          toggleLabel={t('physio.patients_patient_profile_page.toggle_cases_list')}
          bodyLabel={t('physio.patients_patient_profile_page.cases_list')}
          toolbarStart={(
            <SearchInput
              variant="record"
              value={caseSearch}
              placeholder={t('physio.patients_patient_profile_page.search_by_case_title')}
              onChange={(value) => { setCaseSearch(value); setCasePage(1); }}
            />
          )}
          toolbarEnd={(
            <Button variant="primary" size="record" type="button" onClick={() => createCase.openWith()} icon={<Icon icon={PlusIcon} />}>{t('physio.patients_patient_profile_page.new_case')}</Button>
          )}
        >
          <DataTable
            columns={columns}
            rows={pageRows}
            rowKey={(row) => row.id}
            onRowClick={(row) => navigate(row.href)}
            headerTone="caps"
            density="relaxed"
            frame="flush"
            mobile={(row) => (
              <RecordCard
                title={row.title || '—'}
                subtitle={row.cause}
                status={<CaseStatus status={row.status} size="md" />}
                details={[row.body_area, severityLabel(row)]}
                aside={formatDay(row.injury_date, locale) ?? '—'}
                actions={caseActions(row)}
                to={row.href}
                label={t('physio.patients_patient_profile_page.view_case_value', { value: row.title || row.id })}
                inactive={row.status !== 'active'}
              />
            )}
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
            pagination={{
              page: currentPage,
              lastPage: pageCount,
              total: filtered.length,
              perPage: PAGE_SIZE,
              onPage: setCasePage,
              summary: true,
              label: t('physio.patients_patient_profile_page.cases_label'),
            }}
            rowProps={(row) => ({ 'aria-label': t('physio.patients_patient_profile_page.view_case_value', { value: row.title || row.id }) })}
          />
        </SectionCard>
      </Stack>

      <CaseFormModal title={t('physio.patients_patient_profile_page.new_case')} form={createCase} areas={data.body_areas} editing={false} />
      <CaseFormModal title={t('physio.patients_patient_profile_page.edit_case')} form={editCase} areas={data.body_areas} editing />

      <ConfirmModal title={remindersNext ? t('physio.patients_patient_profile_page.turn_reminders_on') : t('physio.patients_patient_profile_page.turn_reminders_off')} dialogId="reminders" open={remindersOpen} locked={reminders.isPending} onClose={() => setRemindersOpen(false)} onConfirm={() => reminders.mutate(remindersNext, { onSuccess: () => setRemindersOpen(false) })} confirmLabel={t('physio.patients_patient_profile_page.confirm')} busy={reminders.isPending} busyLabel={t('physio.patients_patient_profile_page.saving')} confirmDisabled={reminders.isPending}>
        <p>{remindersNext ? t('physio.patients_patient_profile_page.upcoming_appointments_can_send_reminders_again') : t('physio.patients_patient_profile_page.scheduled_reminders_for_upcoming_appointments_will_be_cancelled')}</p>
      </ConfirmModal>

      <ConfirmModal title={t('physio.patients_patient_profile_page.remove_from_your_list')} dialogId="delete-patient" variant="alert" open={deleteOpen} locked={unlink.isPending} onClose={() => setDeleteOpen(false)} onConfirm={removePatient} confirmLabel={t('physio.patients_patient_profile_page.remove')} busy={unlink.isPending} busyLabel={t('physio.patients_patient_profile_page.removing')} confirmDisabled={deleteText.trim().toUpperCase() !== 'DELETE' || unlink.isPending}>
        <p>{t('physio.patients_patient_profile_page.type_delete_to_remove')}{data.name}{t('physio.patients_patient_profile_page.from_your_list')}</p>
        <Input aria-label={t('physio.patients_patient_profile_page.type_delete')} placeholder={t('physio.patients_patient_profile_page.delete_word')} value={deleteText} onChange={(event) => setDeleteText(event.target.value)} />
      </ConfirmModal>

      <ConfirmModal title={t('physio.patients_patient_profile_page.cannot_remove_this_patient')} dialogId="unlink-blocked" variant="alert" open={blocked.length > 0} onClose={() => setBlocked([])}>
        <BulletList items={blocked} />
      </ConfirmModal>

      <ConfirmModal title={data.activation.can_resend ? t('physio.patients_patient_profile_page.resend_activation_link_2') : t('physio.patients_patient_profile_page.send_activation_link_2')} dialogId="activation" open={activationOpen} locked={activation.isPending} onClose={() => setActivationOpen(false)} onConfirm={() => activation.mutate(undefined, { onSuccess: () => setActivationOpen(false) })} confirmLabel={t('physio.patients_patient_profile_page.send')} busy={activation.isPending} busyLabel={t('physio.patients_patient_profile_page.sending')} confirmDisabled={activation.isPending}>
        <p>{t('physio.patients_patient_profile_page.a_whatsapp_message_goes_to')}{data.activation.phone || t('physio.patients_patient_profile_page.the_phone_on_file')}.</p>
      </ConfirmModal>

      <DocumentsModal patientId={patientId} patientName={data.name} open={docsOpen} onClose={() => setDocsOpen(false)} />
      <ExportRecordModal patientId={patientId} name={data.name} fileNo={data.file_no} open={exportOpen} onClose={() => setExportOpen(false)} />
      <FormModal
        title={t('physio.patients_patient_profile_page.new_appointment')}
        subtitle={t('physio.patients_patient_profile_page.schedule_a_session')}
        dialogId="booking"
        size="md"
        submitLabel={t('physio.patients_patient_profile_page.save_appointment')}
        cancelLabel={t('physio.patients_patient_profile_page.cancel')}
        busyLabel={t('physio.patients_patient_profile_page.saving')}
        {...booking.modal}
      >
        <BookingFields patientId={patientId} form={booking} />
      </FormModal>
    </Page>
  );
}

/** The case title with its cause underneath (the production table title cell). */
function CaseTitle({ row }: { row: ProfileCase }) {
  return (
    <div className="min-w-0">
      <Text weight="medium">{row.title || '—'}</Text>
      {row.cause ? <Text tone="muted" size="label">{row.cause}</Text> : null}
    </div>
  );
}

/**
 * "Patient information": Identity and Contact boxes, then the shortcut tiles (Cases, Next visit, Subjective Info,
 * Health Profile). Folds like the Filament card; closed by default on a phone, remembered per browser.
 */
function PatientInfoCard({ data, patientId, active, onCases, onBook }: {
  data: PatientProfile;
  patientId: string;
  active: boolean;
  onCases: () => void;
  onBook: () => void;
}) {
  const { locale } = useLocale();
  const isMobile = useIsMobile();
  const id = encodeURIComponent(patientId);
  const tel = data.phone ? data.phone.trim().replace(/\s+/g, '') : '';
  const records = data.health_profile_count;
  const next = data.next_appointment;
  const nextLabel = next ? `${formatMonthDay(next.date, locale) ?? next.date}${next.time ? ` · ${next.time}` : ''}` : null;

  return (
    <SectionCard
      eyebrow={t('physio.patients_patient_profile_page.patient_information')}
      subtitle={t('physio.patients_patient_profile_page.demographics_and_contact')}
      collapsedSubtitle={t('physio.patients_patient_profile_page.show_details')}
      badge={<Badge tone={active ? 'success' : 'neutral'} appearance="record">{active ? t('physio.patients_patient_profile_page.active') : t('physio.patients_patient_profile_page.inactive')}</Badge>}
      toggleLabel={active ? t('physio.patients_patient_profile_page.patient_information_active') : t('physio.patients_patient_profile_page.patient_information_inactive')}
      collapsible
      defaultOpen={!isMobile}
      persistKey={INFO_OPEN_KEY}
    >
      <InfoGroups>
        <InfoGroup
          title={t('physio.patients_patient_profile_page.identity')}
          rows={[
            { label: t('physio.patients_patient_profile_page.file_number'), value: data.file_no },
            { label: t('physio.patients_patient_profile_page.age'), value: data.age_years === null ? null : tChoice('physio.patients_patient_profile_page.age_years', data.age_years, { count: data.age_years }) },
            { label: t('physio.patients_patient_profile_page.gender'), value: data.gender_key === null ? null : t(`physio.patients_patient_profile_page.${data.gender_key}`) },
            { label: t('physio.patients_patient_profile_page.date_of_birth'), value: formatDay(data.date_of_birth, locale) },
          ]}
        />
        <InfoGroup
          title={t('physio.patients_patient_profile_page.contact')}
          rows={[
            {
              label: t('physio.patients_patient_profile_page.phone'),
              value: tel !== '' ? <InlineLink variant="info" dir="ltr" href={`tel:${tel}`}>{data.phone_display ?? data.phone}</InlineLink> : null,
            },
            {
              label: t('physio.patients_patient_profile_page.email'),
              value: data.email ? <InlineLink variant="info" truncate href={`mailto:${data.email}`}>{data.email}</InlineLink> : null,
            },
          ]}
        />
        <InfoActions label={t('physio.patients_patient_profile_page.patient_shortcuts')}>
          <InfoChip
            label={t('physio.patients_patient_profile_page.cases')}
            value={data.total_cases > 0 ? t('physio.patients_patient_profile_page.cases_active', { count: data.active_cases }) : t('physio.patients_patient_profile_page.none_yet')}
            suffix={data.total_cases > 0 && data.total_cases !== data.active_cases ? t('physio.patients_patient_profile_page.cases_of_total', { total: data.total_cases }) : undefined}
            onClick={onCases}
          />
          {nextLabel !== null ? (
            <InfoChip label={t('physio.patients_patient_profile_page.next_visit')} value={nextLabel} to={data.links.appointments} />
          ) : (
            <InfoChip label={t('physio.patients_patient_profile_page.next_visit')} value={t('physio.patients_patient_profile_page.book_now')} onClick={onBook} />
          )}
          <FolderTile
            to={`/physio-dashboard/patients/subjective-info?patient_id=${id}`}
            icon={FileTextIcon}
            title={t('physio.patients_patient_profile_page.subjective_info')}
            count={t('physio.patients_patient_profile_page.intake_forms')}
            filled
            tooltip={t('physio.patients_patient_profile_page.subjective_info_tooltip')}
          />
          <FolderTile
            to={`/physio-dashboard/patients/medical-history?patient_id=${id}`}
            icon={HeartIcon}
            variant="medical"
            title={t('physio.patients_patient_profile_page.health_profile')}
            count={records > 0 ? tChoice('physio.patients_patient_profile_page.health_profile_records', records, { count: records }) : t('physio.patients_patient_profile_page.not_filled')}
            filled={records > 0}
            tooltip={t('physio.patients_patient_profile_page.health_profile_tooltip')}
          />
        </InfoActions>
      </InfoGroups>
    </SectionCard>
  );
}

type FormParts<TFields> = Pick<FormModalState<TFields, unknown>, 'open' | 'fields' | 'set' | 'errors' | 'modal'>;

function CaseFormModal({ title, form, areas, editing }: {
  title: string;
  form: FormParts<CaseFields>;
  areas: string[];
  editing: boolean;
}) {
  const { fields, set } = form;
  const field = (key: keyof CaseFields) => form.errors[`caseForm.${key}`];
  const suggestions = useCaseSuggestions(form.open);
  return (
    <FormModal title={title} dialogId={editing ? 'edit-case' : 'create-case'} submitLabel={t('physio.patients_patient_profile_page.save_changes')} busyLabel={t('physio.patients_patient_profile_page.saving')} {...form.modal}>
      <Fieldset disabled={form.modal.busy}>
        <Grid>
          <Field id="case-title" label={t('physio.patients_patient_profile_page.title')} error={field('title')} full>
            <Input id="case-title" placeholder={t('physio.patients_patient_profile_page.case_title_placeholder')} value={fields.title} suggestions={suggestions?.titles} onChange={(event) => set({ title: event.target.value })} />
          </Field>
          <Field id="case-area" label={t('physio.patients_patient_profile_page.body_area')} error={field('body_area')}>
            <Select id="case-area" value={fields.body_area} onChange={(event) => set({ body_area: event.target.value })}>
              <option value="">{t('physio.patients_patient_profile_page.select')}</option>
              {areas.map((area) => <option key={area} value={area}>{area}</option>)}
            </Select>
          </Field>
          <Field id="case-severity" label={t('physio.patients_patient_profile_page.severity')}>
            <Select id="case-severity" value={fields.severity} onChange={(event) => set({ severity: event.target.value })}>
              <option value="">{t('physio.patients_patient_profile_page.select')}</option>
              <option value="mild">{t('physio.patients_patient_profile_page.mild')}</option>
              <option value="moderate">{t('physio.patients_patient_profile_page.moderate')}</option>
              <option value="severe">{t('physio.patients_patient_profile_page.severe')}</option>
            </Select>
          </Field>
          <Field id="case-date" label={t('physio.patients_patient_profile_page.start_date')} error={field('injury_date')}>
            <DatePicker id="case-date" value={fields.injury_date} onChange={(value) => set({ injury_date: value })} />
          </Field>
          <Field id="case-type" label={t('physio.patients_patient_profile_page.injury_type')}>
            <Input id="case-type" placeholder={t('physio.patients_patient_profile_page.injury_type_placeholder')} value={fields.injury_type} suggestions={suggestions?.injury_types} onChange={(event) => set({ injury_type: event.target.value })} />
          </Field>
          <Field id="case-cause" label={t('physio.patients_patient_profile_page.cause')}>
            <Input id="case-cause" placeholder={t('physio.patients_patient_profile_page.cause_placeholder')} value={fields.cause} suggestions={suggestions?.causes} onChange={(event) => set({ cause: event.target.value })} />
          </Field>
          <Field id="case-status" label={t('physio.patients_patient_profile_page.status')}>
            <Select id="case-status" value={fields.status} onChange={(event) => set({ status: event.target.value })}>
              <option value="active">{t('physio.patients_patient_profile_page.active')}</option>
              <option value="on_hold">{t('physio.patients_patient_profile_page.on_hold_2')}</option>
              {editing ? <option value="closed">{t('physio.patients_patient_profile_page.closed')}</option> : null}
            </Select>
          </Field>
          {editing && fields.status === 'closed' ? (
            <Field id="case-end" label={t('physio.patients_patient_profile_page.end_date')}>
              <DatePicker id="case-end" value={fields.end_date} onChange={(value) => set({ end_date: value })} />
            </Field>
          ) : null}
          <Field id="case-diagnose" label={t('physio.patients_patient_profile_page.diagnosis')} full>
            <Textarea id="case-diagnose" placeholder={t('physio.patients_patient_profile_page.diagnosis_placeholder')} value={fields.diagnose} onChange={(event) => set({ diagnose: event.target.value })} />
          </Field>
          <Field id="case-notes" label={t('physio.patients_patient_profile_page.notes')} full>
            <Textarea id="case-notes" placeholder={t('physio.patients_patient_profile_page.case_notes_placeholder')} value={fields.notes} onChange={(event) => set({ notes: event.target.value })} />
          </Field>
        </Grid>
      </Fieldset>
    </FormModal>
  );
}

/** Mounts only while the booking modal is open, so the pickers load on demand. */
function BookingFields({ patientId, form }: { patientId: string; form: FormParts<PatientBookingFields> }) {
  const options = usePatientAppointments(patientId);
  const data = options.data;
  const { fields, set } = form;
  const defaultLocation = data?.default_location_id ?? '';

  useEffect(() => {
    if (fields.bookingLocationType === 'clinic' && fields.bookingTherapistLocationId === '' && defaultLocation !== '') set({ bookingTherapistLocationId: defaultLocation });
  }, [defaultLocation, fields.bookingLocationType, fields.bookingTherapistLocationId, set]);

  return (
    <Fieldset disabled={form.modal.busy}>
      <AppointmentBookingFields
        idPrefix="booking"
        fields={toBookingFields('booking', fields)}
        onChange={(patch) => set(fromBookingPatch('booking', patch) as Partial<PatientBookingFields>)}
        errors={toBookingErrors('booking', form.errors)}
        options={{
          durations: data?.durations ?? { '45': '45 min' },
          types: data?.types ?? { followup: 'Follow-up' },
          locations: data?.locations ?? [],
          requiresClinicLocation: data?.requires_clinic_location ?? false,
        }}
        notesPlaceholder={t('physio.patients_patient_profile_page.notes_placeholder')}
      />
      {!data?.reminders_enabled && data ? <Alert tone="warning">{t('physio.patients_patient_profile_page.reminders_are_off_for_this_patient')}</Alert> : null}
    </Fieldset>
  );
}
