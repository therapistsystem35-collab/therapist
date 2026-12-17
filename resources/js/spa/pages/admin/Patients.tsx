import { useTableView } from './useTableView';
import { PatientPreview } from './PersonPreview';
import { useListState } from '@/lib/admin/listState';
import { GuardianConfirm } from '@/components/common/GuardianConfirm';
import { useState, type ReactNode } from 'react';
import { Text } from '@/components/common/Text';
import { useNavigate } from 'react-router-dom';
import { ArchiveIcon, CircleCheckIcon, CircleXIcon, ClipboardListIcon, EyeIcon, Icon, PlusIcon, SquarePenIcon, UnlinkIcon, UsersIcon } from '@/components/common/icons';
import { Checkbox } from '@/components/common/Checkbox';
import { Combobox, ComboboxOption } from '@/components/common/Combobox';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { PasswordInput } from '@/components/common/PasswordInput';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { RadioGroup } from '@/components/common/RadioGroup';
import { SearchInput } from '@/components/common/SearchInput';
import { Select } from '@/components/common/Select';
import { Switch } from '@/components/common/Switch';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { FilterBar } from '@/components/common/FilterBar';
import { FormSection } from '@/components/common/FormSection';
import { IdentityCell } from '@/components/common/IdentityCell';
import { ListRow } from '@/components/common/List';
import { RowActions } from '@/components/common/RowActions';
import { PeopleSummary, PeopleFact } from './PeopleSummary';
import {
  GUARDIAN_RELATIONSHIPS,
  useAdminPatientDeletion,
  useAdminPatients,
  useAdminPatientTherapists,
  useCreateAdminPatient,
  useDeleteAdminPatient,
  useExportAdminPatients,
  useSearchPatientsForCreate,
  useUnlinkAdminPatient,
  type AdminPatientFilters,
  type AdminPatientRow,
  type AdminPatientSearchResult,
  type AdminPatientTherapistOption,
  type CreateAdminPatientFields,
} from '../../lib/api/admin/patients';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import type { PhoneCountryOption } from '../../lib/phone';
import { DatePicker } from '@/components/common/DatePicker';
import { t, tChoice } from '@/lib/i18n/t';
import { formatCount } from '@/lib/admin/format';
import { Ltr } from '@/components/common/Ltr';

type Row = AdminPatientRow;

/** `lookup` and `matches` hold the answer of the search step, so each opening starts from the search again. */
type AddPatientFields = {
  phone: string;
  first_name: string;
  middle_name: string;
  last_name: string;
  date_of_birth: string;
  email: string;
  gender: string;
  is_clinic_patient: boolean;
  is_private_patient: boolean;
  therapist_id: string;
  password: string;
  password_confirmation: string;
  has_guardian: boolean;
  guardian_first_name: string;
  guardian_last_name: string;
  guardian_phone: string;
  guardian_relationship: string;
  guardian_confirmed: boolean;
  existing_user_id: string;
  lookup: 'idle' | AdminPatientSearchResult['state'];
  matches: AdminPatientSearchResult['results'];
};

const EMPTY: AdminPatientFilters = { search: '', therapist: '', caseStatus: 'all', accountStatus: 'all', page: 1 };

/** The radio value of "None of these — create new patient": no person is linked. */
const NEW_PATIENT = 'new';

const blankAddPatient = (): AddPatientFields => ({
  phone: '',
  first_name: '',
  middle_name: '',
  last_name: '',
  date_of_birth: '',
  email: '',
  gender: '',
  is_clinic_patient: false,
  is_private_patient: false,
  therapist_id: '',
  password: '',
  password_confirmation: '',
  has_guardian: false,
  guardian_first_name: '',
  guardian_last_name: '',
  guardian_phone: '',
  guardian_relationship: '',
  guardian_confirmed: false,
  existing_user_id: '',
  lookup: 'idle',
  matches: [],
});

/** Linking an existing person sends no guardian: it is theirs already. */
const toCreatePatient = (fields: AddPatientFields): CreateAdminPatientFields => {
  const guardian = fields.has_guardian && fields.existing_user_id === '';
  return {
    first_name: fields.first_name,
    middle_name: fields.middle_name,
    last_name: fields.last_name,
    date_of_birth: fields.date_of_birth,
    gender: fields.gender,
    email: fields.email,
    phone: fields.phone,
    therapist_id: fields.therapist_id,
    existing_user_id: fields.existing_user_id || null,
    is_clinic_patient: fields.is_clinic_patient,
    is_private_patient: fields.is_private_patient,
    password: fields.password,
    guardian_first_name: guardian ? fields.guardian_first_name : '',
    guardian_last_name: guardian ? fields.guardian_last_name : '',
    guardian_phone: guardian ? fields.guardian_phone : '',
    guardian_relationship: guardian ? fields.guardian_relationship : '',
    guardian_confirmed: guardian && fields.guardian_confirmed,
    direct_create: fields.lookup === 'idle',
  };
};

const relationshipLabel = (value: string): string => ({
  mother: t('admin.patients.relationship_mother'),
  father: t('admin.patients.relationship_father'),
  son: t('admin.patients.relationship_son'),
  daughter: t('admin.patients.relationship_daughter'),
  'legal guardian': t('admin.patients.relationship_legal_guardian'),
  grandparent: t('admin.patients.relationship_grandparent'),
  sibling: t('admin.patients.relationship_sibling'),
  other: t('admin.patients.relationship_other'),
})[value] ?? value;

/** Case status comes from the server as a label ("Open", "Closed"); the account is on or off. */
const accountStatus = (row: Row) => (row.is_active ? 'active' : 'disabled');

const detailUrl = (row: Row) => `/admin-dashboard/patient-detail?patient=${encodeURIComponent(row.id ?? '')}`;

/** A filter control under its visible label. */
function LabelledFilter({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="flex min-w-0 flex-col gap-1 md:flex-[1.5_1_14rem]">
      <Text as="span" size="label" weight="medium" tone="muted">{label}</Text>
      {children}
    </div>
  );
}

export function PatientsPage() {
  usePageMeta({ title: t('admin.patients.patients'), breadcrumbs: [{ url: null, label: t('admin.patients.patients') }] });
  const navigate = useNavigate();

  // Every filter applies at once, and a new filter starts again at page one. The two text boxes wait for a pause.
  const [applied, setApplied] = useListState('applied', EMPTY);
  const [searchText, setSearchText] = useListState('searchText', '');
  const [therapistText, setTherapistText] = useListState('therapistText', '');
  const [search, settleSearch] = useDebouncedValue(searchText.trim(), () => setApplied((current) => ({ ...current, page: 1 })));
  const [therapist, settleTherapist] = useDebouncedValue(therapistText.trim(), () => setApplied((current) => ({ ...current, page: 1 })));
  const change = (patch: Partial<AdminPatientFilters>) => setApplied((current) => ({ ...current, ...patch, page: 1 }));
  const filters: AdminPatientFilters = { ...applied, search, therapist };
  const add = useFormModal(useCreateAdminPatient(), { empty: blankAddPatient, variables: toCreatePatient });
  const [unlink, setUnlink] = useState<Row | null>(null);
  const [blockedReasons, setBlockedReasons] = useState<string[] | null>(null);
  const [hard, setHard] = useState<Row | null>(null);
  const [guardianAck, setGuardianAck] = useState(false);

  const list = useAdminPatients(filters);
  const exporter = useExportAdminPatients();
  const deletion = useAdminPatientDeletion(hard?.id ?? null);
  const unlinkMutation = useUnlinkAdminPatient();
  const hardMutation = useDeleteAdminPatient();

  const confirmUnlink = (id: string) => unlinkMutation.mutate(id, {
    onSuccess: (result) => {
      setUnlink(null);
      if (!result.unlinked) setBlockedReasons(result.reasons);
    },
  });
  const confirmHardDelete = (id: string) => hardMutation.mutate({ id, guardianAck }, {
    onSuccess: () => { setHard(null); setGuardianAck(false); },
  });

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const stats = list.data?.stats;
  const activeCount = [searchText.trim() !== '', therapistText.trim() !== '', applied.caseStatus !== 'all', applied.accountStatus !== 'all'].filter(Boolean).length;
  const filtered = activeCount > 0;
  const clearFilters = () => { setApplied(EMPTY); setSearchText(''); setTherapistText(''); settleSearch(''); settleTherapist(''); };

  const [preview, setPreview] = useState<Row | null>(null);
  const actionsFor = (row: Row) => {
    if (!row.id) return null;
    return (
      <RowActions
        appearance="admin"
        label={row.name}
        primary={{ label: t('admin.patients.view_details'), icon: <Icon icon={EyeIcon} />, to: detailUrl(row) }}
        items={[
          { label: t('admin.ui.quick_preview'), icon: <Icon icon={EyeIcon} />, onSelect: () => setPreview(row) },
          { label: t('admin.patients.edit'), icon: <Icon icon={SquarePenIcon} />, to: `${detailUrl(row)}&edit=identity` },
          { label: t('admin.patients.unlink_from_therapist'), icon: <Icon icon={UnlinkIcon} />, tone: 'danger', onSelect: () => { setUnlink(row); } },
          { label: t('admin.patients.permanently_delete_patient_account'), icon: <Icon icon={CircleXIcon} />, tone: 'danger', onSelect: () => { setHard(row); setGuardianAck(false); } },
        ]}
      />
    );
  };

  const columns: DataTableColumn<Row>[] = [
    {
      key: 'patient',
      primary: true,
      header: t('admin.patients.patient'),
      render: (row) => <IdentityCell name={row.name} subtitle={row.file_no} initials={row.initials} to={row.id ? detailUrl(row) : undefined} />,
    },
    {
      key: 'therapist',
      header: t('admin.patients.assigned_therapist'),
      render: (row) => (
        <span className="flex min-w-0 flex-col gap-0.5">
          {row.therapist?.id ? (
            <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.therapist.id)}`} target="_blank" rel="noopener noreferrer">{row.therapist.name}</PanelLink>
          ) : (
            <Text as="span" tone="inherit">{row.therapist?.name || '—'}</Text>
          )}
          <span className="flex flex-wrap items-baseline gap-x-2">
            {row.therapist?.type ? <Text as="span" size="label" tone="muted">{row.therapist.type}</Text> : null}
            {row.relationship_count > 1 && row.id ? (
              <PanelLink className="text-label font-medium text-primary-ink hover:underline" to={`${detailUrl(row)}#linked-clinicians`}>+{row.relationship_count - 1}{t('admin.patients.more')}</PanelLink>
            ) : null}
          </span>
        </span>
      ),
    },
    {
      key: 'contact',
      header: t('admin.patients.contact'),
      render: (row) => (
        <span className="flex min-w-0 flex-col gap-0.5">
          <Text as="span" tone="inherit"><Ltr>{row.email}</Ltr></Text>
          <span className="flex flex-wrap items-baseline gap-x-2">
            <Text as="span" size="label" tone="muted" tabular><Ltr>{row.phone_display}</Ltr></Text>
            {row.phone_kind ? <Text as="span" size="label" weight="medium">{t('admin.patients.guardian')}</Text> : null}
          </span>
        </span>
      ),
    },
    { key: 'case_status', header: t('admin.patients.case'), render: (row) => <StatusBadge status={row.case_status} /> },
    { key: 'account_status', header: t('admin.patients.account'), render: (row) => <StatusBadge status={accountStatus(row)} /> },
    {
      key: 'actions',
      header: <span className="sr-only">{t('admin.patients.actions')}</span>,
      align: 'end',
      sticky: 'end',
      render: actionsFor,
    },
  ];
  const tableView = useTableView('Patients', columns, 'xl');

  const relationships = deletion.data?.summary.relationship_count ?? 1;
  const guardianOf = deletion.data?.summary.guardian_of_others_count ?? 0;
  const soleGuardianOf = deletion.data?.summary.sole_guardian_of_others_count ?? 0;

  return (
    <Page fill>
      <PageHeader
        title={t('admin.patients.patients')}
        subtitle={t('admin.patients.manage_patient_accounts_across_the_platform')}
        actions={
          <span className="flex flex-wrap items-center gap-2">
            {tableView.control}
            <span className="flex flex-wrap items-center gap-2">
              <Button variant="secondary" type="button" busy={exporter.isPending} onClick={() => exporter.mutate({ ...filters, search: searchText.trim(), therapist: therapistText.trim() })}>{t('admin.patients.export_excel')}</Button>
              {filtered ? <Text as="span" tone="inherit">{t('admin.patients.exporting_filtered_results')}</Text> : null}
            </span>
            <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={() => add.openWith()}>{t('admin.patients.add_patient')}</Button>
          </span>
        }
      />

      <PeopleSummary columns={4}>
        <PeopleFact
          selected={!filtered}
          onSelect={clearFilters}
          tone="primary" loading={list.isPending} label={t('admin.patients.total_patients')} value={formatCount(stats?.total ?? 0)} hint={t('admin.patients.all_patients_on_the_platform')} icon={<Icon icon={UsersIcon} />} />
        <PeopleFact
          selected={applied.accountStatus === 'active'}
          onSelect={() => change({ accountStatus: applied.accountStatus === 'active' ? 'all' : 'active' })}
          tone="success" loading={list.isPending} label={t('admin.patients.active_accounts')} value={formatCount(stats?.active ?? 0)} hint={t('admin.patients.can_log_in_to_the_portal')} icon={<Icon icon={CircleCheckIcon} />} />
        <PeopleFact
          selected={applied.caseStatus === 'open'}
          onSelect={() => change({ caseStatus: applied.caseStatus === 'open' ? 'all' : 'open' })}
          tone="primary" loading={list.isPending} label={t('admin.patients.open_cases')} value={formatCount(stats?.open ?? 0)} hint={t('admin.patients.at_least_one_active_injury')} icon={<Icon icon={ClipboardListIcon} />} />
        <PeopleFact
          selected={applied.caseStatus === 'closed'}
          onSelect={() => change({ caseStatus: applied.caseStatus === 'closed' ? 'all' : 'closed' })}
          loading={list.isPending} label={t('admin.patients.closed_cases')} value={formatCount(stats?.closed ?? 0)} hint={t('admin.patients.no_active_injuries')} icon={<Icon icon={ArchiveIcon} />} />
      </PeopleSummary>

      <FilterBar
        stretch
        search={{ value: searchText, placeholder: t('admin.patients.name_email_or_phone'), label: t('admin.patients.search_patients'), onChange: setSearchText }}
        appearance="admin"
        activeCount={activeCount}
        filters={
          <>
            <LabelledFilter label={t('admin.patients.therapist')}>
              <SearchInput value={therapistText} placeholder={t('admin.patients.therapist_name_phone_or_email')} label={t('admin.patients.therapist')} onChange={setTherapistText} />
            </LabelledFilter>
            <FilterSelect
              grow
              label={t('admin.patients.case_status')}
              defaultValue="all"
              value={applied.caseStatus}
              options={[
                { value: 'all', label: t('admin.patients.all_cases') },
                { value: 'open', label: t('admin.patients.open') },
                { value: 'closed', label: t('admin.patients.closed') },
              ]}
              onChange={(value) => change({ caseStatus: value })}
            />
            <FilterSelect
              grow
              label={t('admin.patients.account_status')}
              defaultValue="all"
              value={applied.accountStatus}
              options={[
                { value: 'all', label: t('admin.patients.all_accounts') },
                { value: 'active', label: t('admin.patients.active') },
                { value: 'disabled', label: t('admin.patients.disabled') },
              ]}
              onChange={(value) => change({ accountStatus: value })}
            />
          </>
        }
        active={filtered}
        onClear={clearFilters}
        busy={list.isFetching}
      />

      <DataTable
        appearance="admin"
        columns={tableView.columns} density={tableView.density}
        rows={rows}
        rowKey={(row) => row.id ?? row.email}
        loading={list.isPending}
        refetching={list.isFetching && !list.isPending}
        error={list.isError && list.data === undefined}
        onRetry={() => void list.refetch()}
        onRowClick={(row) => { if (row.id) void navigate(detailUrl(row)); }}
        mobileBelow="xl"
        mobile={(row) => (
          <ListRow
            title={row.name}
            meta={(
              <span className="flex min-w-0 flex-col">
                <Text as="span" tone="inherit">{row.therapist?.name || '—'}{row.therapist?.type ? ` · ${row.therapist.type}` : ''}</Text>
                <Text as="span" tone="inherit"><Ltr>{row.email}</Ltr></Text>
                <Text as="span" tone="inherit"><Ltr>{row.phone_display}</Ltr>{row.phone_kind ? ` · ${t('admin.patients.guardian')}` : ''}</Text>
              </span>
            )}
            status={<><StatusBadge status={row.case_status} /><StatusBadge status={accountStatus(row)} /></>}
            actions={actionsFor(row)}
          />
        )}
        pagination={meta && rows.length > 0 ? { mode: 'cursor', currentPage: meta.current_page, perPage: meta.per_page, total: meta.total, hasPrev: meta.current_page > 1, hasMore: meta.current_page < meta.last_page, onPrev: () => setApplied((current) => ({ ...current, page: Math.max(1, current.page - 1) })), onNext: () => setApplied((current) => ({ ...current, page: current.page + 1 })), label: t('admin.patients.patients_2') } : undefined}
        empty={
          <EmptyState
            size="compact"
            icon={UsersIcon}
            title={t('admin.patients.no_patients_found')}
            description={t('admin.patients.try_adjusting_your_filters')}
          />
        }
      />

      {preview?.id ? <PatientPreview id={preview.id} name={preview.name} to={detailUrl(preview)} onClose={() => setPreview(null)} /> : null}

      <AddPatientModal form={add} phoneCountries={list.data?.phone_countries ?? []} />

      <ConfirmModal
        title={t('admin.patients.unlink_from_therapist')}
        dialogId="unlink-patient"
        open={unlink !== null}
        locked={unlinkMutation.isPending}
        onClose={() => setUnlink(null)}
        onConfirm={() => unlink?.id && confirmUnlink(unlink.id)}
        confirmLabel={t('admin.patients.unlink_from_therapist')}
        busy={unlinkMutation.isPending}
        busyLabel={t('admin.patients.unlinking')}
        confirmDisabled={unlinkMutation.isPending}
        requireText={{ word: 'DELETE', prompt: t('admin.patients.type_delete_to_confirm_2'), label: t('admin.patients.type_delete_to_confirm'), placeholder: t('admin.patients.type_delete_here') }}
        variant="danger"
      >
        <Text>
          {t('admin.patients.unlink_you_are_about_to_remove')}<strong>{unlink?.name || t('admin.patients.this_patient')}</strong>
          {unlink?.therapist?.name ? <>{t('admin.patients.from')}<strong>{unlink.therapist.name}</strong>{t('admin.patients.unlink_patient_list_preserved')}</> : t('admin.patients.unlink_this_therapists_patient_list_preserved')}
        </Text>
        {(unlink?.relationship_count ?? 1) > 1 ? <Text>{t('admin.patients.unlink_relationship_count', { count: unlink?.relationship_count ?? 1 })}</Text> : null}
      </ConfirmModal>

      <ConfirmModal
        title={t('admin.patients.cannot_unlink_patient')}
        subtitle={t('admin.patients.this_patient_stays_on_the_therapist_list')}
        dialogId="blocked-unlink-patient"
        open={blockedReasons !== null}
        onClose={() => setBlockedReasons(null)}
        cancelLabel={t('admin.patients.understood')}
        variant="alert"
      >
        <Text>{t('admin.patients.this_patient_cannot_be_removed_because')}</Text>
        <ul>{(blockedReasons ?? []).map((reason) => <li key={reason}>{reason}</li>)}</ul>
        <Text>{t('admin.patients.to_remove_access_disable_the_account')}</Text>
      </ConfirmModal>

      <ConfirmModal
        title={t('admin.patients.permanently_delete_patient_account')}
        dialogId="hard-delete-patient"
        open={hard !== null}
        locked={hardMutation.isPending}
        onClose={() => setHard(null)}
        onConfirm={() => hard?.id && confirmHardDelete(hard.id)}
        confirmLabel={t('admin.patients.permanently_delete')}
        busy={hardMutation.isPending}
        busyLabel={t('admin.patients.deleting')}
        confirmDisabled={(deletion.isError && deletion.data === undefined) || (deletion.data?.requires_guardian_ack && !guardianAck) || hardMutation.isPending}
        requireText={{ word: 'DELETE', prompt: t('admin.patients.type_delete_to_confirm_2'), label: t('admin.patients.type_delete_to_confirm'), placeholder: t('admin.patients.type_delete_here') }}
        impact={(
          <>
            {deletion.isError && deletion.data === undefined ? (
              <ErrorState size="compact" onRetry={() => void deletion.refetch()} retrying={deletion.isFetching} />
            ) : deletion.data !== undefined ? (
              <>
                <Text>{tChoice('admin.patients.this_will_permanently_delete_across', relationships)}</Text>
                {deletion.data.lines.length > 0
                  ? <ul>{deletion.data.lines.map((line) => <li key={line}>{line}</li>)}</ul>
                  : <Text>{t('admin.patients.no_clinical_records_on_file')}</Text>}
              </>
            ) : null}
            {deletion.data?.requires_guardian_ack ? (
              <>
                <Text>
                  {tChoice('admin.patients.guardian_for_other_patients', guardianOf)}
                  {soleGuardianOf > 0 ? ` ${tChoice('admin.patients.of_them_have_no_other_active_guardian', soleGuardianOf)}` : ''}
                </Text>
                <Checkbox checked={guardianAck} onCheckedChange={(checked) => setGuardianAck(checked)} label={t('admin.patients.i_understand_this_removes_guardian_access')} />
              </>
            ) : null}
          </>
        )}
        variant="danger"
      >
        <Text>{t('admin.patients.hard_delete_you_are_about_to')}<strong>{hard?.name || t('admin.patients.this_patient')}</strong>{t('admin.patients.hard_delete_entire_account')}</Text>
      </ConfirmModal>
    </Page>
  );
}

/** Name, phone and email of a person a search found, as the one line under the radio. */
const matchLabel = (item: AdminPatientSearchResult['results'][number]) =>
  [item.name, [item.phone, item.dob, item.email].filter((part) => part !== null && part !== '').join(' · ')].filter((part) => part !== '').join(' — ');

const therapistMatches = (option: AdminPatientTherapistOption, query: string) =>
  [option.name, option.email ?? '', option.phone ?? '', option.type ?? ''].join(' ').toLowerCase().includes(query);

function AddPatientModal({ form, phoneCountries }: { form: FormModalState<AddPatientFields, never>; phoneCountries: PhoneCountryOption[] }) {
  const { fields, set } = form;
  const therapists = useAdminPatientTherapists(form.open);
  const search = useSearchPatientsForCreate();
  const [mismatch, setMismatch] = useState(false);
  const errors: Record<string, string | undefined> = { ...search.fieldErrors, ...form.errors, ...(mismatch ? { password_confirmation: t('admin.patients.password_confirmation_does_not_match') } : {}) };
  const existing = fields.existing_user_id !== '';

  const runSearch = () => search.mutate({ phone: fields.phone, first_name: fields.first_name, last_name: fields.last_name, date_of_birth: fields.date_of_birth, email: fields.email }, {
    onSuccess: (data) => set({ lookup: data.state, matches: data.results, existing_user_id: '' }),
  });
  const searchAgain = () => set({ lookup: 'idle', matches: [], existing_user_id: '' });
  const create = () => {
    const different = fields.password !== fields.password_confirmation;
    setMismatch(different);
    if (different) return;
    // A refused phone on the second step (the person exists after all) sends the admin back to the search.
    form.submitWith({ onError: () => { if (fields.lookup !== 'idle') searchAgain(); } });
  };

  const busy = search.isPending || form.pending;
  const close = () => {
    search.reset();
    setMismatch(false);
    form.close();
  };

  const footer = fields.lookup === 'idle' ? (
    <>
      <Button variant="secondary" type="button" disabled={busy} busy={form.pending} busyLabel={t('admin.patients.creating')} onClick={create}>{t('admin.patients.create_patient_direct')}</Button>
      <Button variant="primary" type="button" disabled={busy} busy={search.isPending} busyLabel={t('admin.patients.searching')} onClick={runSearch}>{t('admin.patients.search')}</Button>
    </>
  ) : (
    <>
      <Button variant="secondary" type="button" disabled={busy} onClick={searchAgain}>{t('admin.patients.search_again')}</Button>
      {fields.lookup === 'notfound' || existing ? (
        <Button variant="primary" type="button" disabled={busy} busy={form.pending} busyLabel={t('admin.patients.creating')} onClick={create}>
          {fields.lookup === 'notfound' ? t('admin.patients.create_new_patient') : t('admin.patients.create_patient')}
        </Button>
      ) : null}
    </>
  );

  return (
    <FormModal
      title={t('admin.patients.add_patient')}
      titleHelp={t('admin.patients.add_patient_help')}
      dialogId="add-patient"
      {...form.modal}
      locked={busy}
      busy={busy}
      onClose={close}
      footer={footer}
      footerCancel
    >
      <FormSection title={t('admin.patients.patient_information')} columns={2}>
        <Field id="add-phone" full label={<>{t('admin.patients.phone_number')} <Text as="span" weight="regular" tone="muted">{t('admin.patients.phone_optional_with_guardian')}</Text></>} error={errors.phone}>
          <PhoneCountryInput countryCodeLabel={t('admin.ui.country_code')} id="add-phone" options={phoneCountries} value={fields.phone} placeholder={t('admin.patients.phone_placeholder')} errorKey="phone" error={errors.phone} onChange={(phone) => set({ phone })} />
        </Field>
        <Field id="add-first" label={t('admin.patients.first_name')} required error={errors.first_name}><Input id="add-first" placeholder={t('admin.patients.first_name_placeholder')} maxLength={100} disabled={existing} value={fields.first_name} onChange={(event) => set({ first_name: event.target.value })} /></Field>
        <Field id="add-middle" label={t('admin.patients.middle_name')} optional error={errors.middle_name}><Input id="add-middle" placeholder={t('admin.patients.middle_name_placeholder')} maxLength={100} disabled={existing} value={fields.middle_name} onChange={(event) => set({ middle_name: event.target.value })} /></Field>
        <Field id="add-last" label={t('admin.patients.last_name')} required error={errors.last_name}><Input id="add-last" placeholder={t('admin.patients.last_name_placeholder')} maxLength={100} disabled={existing} value={fields.last_name} onChange={(event) => set({ last_name: event.target.value })} /></Field>
        <Field id="add-dob" label={t('admin.patients.date_of_birth')} required error={errors.date_of_birth}><DatePicker id="add-dob" disabled={existing} value={fields.date_of_birth} onChange={(value) => set({ date_of_birth: value })} /></Field>
        <Field id="add-gender" label={t('admin.patients.gender')} required error={errors.gender}>
          <Select id="add-gender" disabled={existing} value={fields.gender} onChange={(event) => set({ gender: event.target.value })}>
            <option value="">{t('admin.patients.select')}</option>
            <option value="male">{t('admin.patients.male')}</option>
            <option value="female">{t('admin.patients.female')}</option>
          </Select>
        </Field>
        <Field id="add-email" label={t('admin.patients.email')} optional error={errors.email}><Input id="add-email" type="email" maxLength={255} placeholder={t('admin.patients.email_placeholder')} disabled={existing} value={fields.email} onChange={(event) => set({ email: event.target.value })} /></Field>
        <Field id="add-practice" label={t('admin.patients.practice_setting')} required hint={t('admin.patients.practice_setting_hint')} error={errors.is_clinic_patient ?? errors.is_private_patient} full>
          <div className="flex flex-wrap items-center gap-4">
            <Checkbox id="add-clinic" label={t('admin.patients.clinic_patient')} checked={fields.is_clinic_patient} onCheckedChange={(checked) => set({ is_clinic_patient: checked })} />
            <Checkbox id="add-private" label={t('admin.patients.private_patient')} checked={fields.is_private_patient} onCheckedChange={(checked) => set({ is_private_patient: checked })} />
          </div>
        </Field>
        <Field id="add-therapist" full label={t('admin.patients.therapist')} required error={errors.therapist_id}>
          <Combobox
            id="add-therapist"
            options={therapists.data ?? []}
            getKey={(option) => option.id}
            value={fields.therapist_id}
            onChange={(option) => set({ therapist_id: option.id })}
            matches={therapistMatches}
            invalid={errors.therapist_id !== undefined}
            renderValue={(option) => option.name}
            renderOption={(option) => <ComboboxOption title={option.name} meta={option.type} />}
            placeholder={t('admin.patients.select_therapist')}
            searchPlaceholder={t('admin.patients.search_therapist')}
            emptyText={t('admin.patients.no_therapists_match')}
          />
        </Field>
        {therapists.isError && therapists.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void therapists.refetch()} retrying={therapists.isFetching} />
        ) : null}
      </FormSection>

      <FormSection title={t('admin.patients.account_access')} columns={2}>
        <Field id="add-password" label={t('admin.patients.password')} error={errors.password}>
          <PasswordInput id="add-password" autoComplete="new-password" disabled={existing} value={fields.password} onChange={(event) => set({ password: event.target.value })} onGenerate={(password) => set({ password, password_confirmation: password })} />
        </Field>
        <Field id="add-password-confirmation" label={t('admin.patients.confirm_password')} error={errors.password_confirmation}>
          <PasswordInput id="add-password-confirmation" autoComplete="new-password" disabled={existing} value={fields.password_confirmation} onChange={(event) => set({ password_confirmation: event.target.value })} />
        </Field>
        <Field full><Text size="label" tone="muted">{t('admin.patients.password_hint')}</Text></Field>
      </FormSection>

      {!existing ? (
        <div className="flex flex-col gap-3">
          <Switch id="add-has-guardian" label={t('admin.patients.has_a_guardian')} checked={fields.has_guardian} onChange={(checked) => set({ has_guardian: checked })} />
          {fields.has_guardian ? (
            <FormSection title={t('admin.patients.guardian')} columns={2}>
              <Field full><Text size="label" tone="muted">{t('admin.patients.guardian_all_required')}</Text></Field>
              <Field id="add-g-first" label={t('admin.patients.guardian_first_name')} required error={errors.guardian_first_name}><Input id="add-g-first" maxLength={100} placeholder={t('admin.patients.guardian_first_name')} value={fields.guardian_first_name} onChange={(event) => set({ guardian_first_name: event.target.value })} /></Field>
              <Field id="add-g-last" label={t('admin.patients.guardian_last_name')} required error={errors.guardian_last_name}><Input id="add-g-last" maxLength={100} placeholder={t('admin.patients.guardian_last_name')} value={fields.guardian_last_name} onChange={(event) => set({ guardian_last_name: event.target.value })} /></Field>
              <Field id="add-g-phone" label={t('admin.patients.guardian_phone')} required error={errors.guardian_phone}>
                <PhoneCountryInput countryCodeLabel={t('admin.ui.country_code')} id="add-g-phone" options={phoneCountries} value={fields.guardian_phone} blurSync errorKey="guardian_phone" error={errors.guardian_phone} onChange={(phone) => set({ guardian_phone: phone })} />
              </Field>
              <Field id="add-g-rel" label={t('admin.patients.guardian_relationship')} required error={errors.guardian_relationship}>
                <Select id="add-g-rel" value={fields.guardian_relationship} onChange={(event) => set({ guardian_relationship: event.target.value })}>
                  <option value="">{t('admin.patients.select')}</option>
                  {GUARDIAN_RELATIONSHIPS.map((value) => <option key={value} value={value}>{relationshipLabel(value)}</option>)}
                </Select>
              </Field>
              {errors.guardian_confirmed || fields.guardian_confirmed ? (
                <Field full>
                  <GuardianConfirm error={errors.guardian_confirmed} checked={fields.guardian_confirmed} label={t('admin.patients.guardian_confirm')} onChange={(guardian_confirmed) => set({ guardian_confirmed })} />
                </Field>
              ) : null}
            </FormSection>
          ) : null}
        </div>
      ) : null}

      {fields.lookup === 'results' ? (
        <FormSection title={tChoice('admin.patients.patients_found', fields.matches.length)}>
          <RadioGroup
            name="existing"
            value={fields.existing_user_id}
            options={[
              ...fields.matches.map((item) => ({ value: item.id, label: matchLabel(item) })),
              { value: NEW_PATIENT, label: t('admin.patients.none_of_these_create_new_patient') },
            ]}
            onChange={(value) => (value === NEW_PATIENT ? set({ lookup: 'notfound', matches: [], existing_user_id: '' }) : set({ existing_user_id: value }))}
          />
        </FormSection>
      ) : null}
      {fields.lookup === 'notfound' ? (
        <FormSection title={t('admin.patients.no_patient_found')}>
          <Text>{t('admin.patients.patient_will_be_created_with_this_information')}</Text>
          <dl className="flex flex-col gap-1">
            {[
              [t('admin.patients.summary_name'), [fields.first_name, fields.middle_name, fields.last_name].map((part) => part.trim()).filter((part) => part !== '').join(' ')],
              [t('admin.patients.summary_phone'), fields.phone.trim()],
              [t('admin.patients.summary_date_of_birth'), fields.date_of_birth],
              [t('admin.patients.summary_gender'), fields.gender === 'male' ? t('admin.patients.male') : fields.gender === 'female' ? t('admin.patients.female') : ''],
              [t('admin.patients.summary_email'), fields.email.trim()],
            ].filter(([, value]) => value !== '').map(([label, value]) => (
              <div key={label} className="flex gap-2"><dt><Text as="span" tone="muted">{label}</Text></dt><dd>{value}</dd></div>
            ))}
          </dl>
        </FormSection>
      ) : null}
    </FormModal>
  );
}
