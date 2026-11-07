import { useState } from 'react';
import { CircleXIcon, EyeIcon, Icon, PlusIcon, SquarePenIcon, Trash2Icon, UsersIcon } from '@/components/common/icons';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { RadioGroup } from '@/components/common/RadioGroup';
import { SearchInput } from '@/components/common/SearchInput';
import { Select } from '@/components/common/Select';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { Avatar } from '@/components/common/Avatar';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Toolbar } from '@/components/common/layout/Toolbar';
import {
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
  type CreateAdminPatientFields,
} from '../../lib/api/admin/patients';
import { useFormModal, type FormModalState } from '@/lib/hooks/useFormModal';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

type Row = AdminPatientRow;

/** `lookup` and `matches` hold the answer of the search step, so each opening starts from the search again. */
type AddPatientFields = {
  phone: string;
  first_name: string;
  last_name: string;
  date_of_birth: string;
  email: string;
  gender: string;
  therapist_query: string;
  therapist_id: string;
  existing_user_id: string;
  lookup: 'idle' | AdminPatientSearchResult['state'];
  matches: AdminPatientSearchResult['results'];
};

const EMPTY: AdminPatientFilters = { search: '', therapist: '', caseStatus: 'all', accountStatus: 'all', page: 1 };

const blankAddPatient = (): AddPatientFields => ({
  phone: '',
  first_name: '',
  last_name: '',
  date_of_birth: '',
  email: '',
  gender: 'male',
  therapist_query: '',
  therapist_id: '',
  existing_user_id: '',
  lookup: 'idle',
  matches: [],
});

const toCreatePatient = (fields: AddPatientFields): CreateAdminPatientFields => ({
  first_name: fields.first_name,
  last_name: fields.last_name,
  date_of_birth: fields.date_of_birth,
  gender: fields.gender,
  email: fields.email,
  phone: fields.phone,
  therapist_id: fields.therapist_id,
  existing_user_id: fields.existing_user_id || null,
  is_clinic_patient: true,
  is_private_patient: false,
});

export function PatientsPage() {
  usePageMeta({ title: t('admin.patients.patients'), breadcrumbs: [{ url: null, label: t('admin.patients.patients') }] });

  const [draft, setDraft] = useState(EMPTY);
  const [applied, setApplied] = useState(EMPTY);
  const add = useFormModal(useCreateAdminPatient(), { empty: blankAddPatient, variables: toCreatePatient });
  const [unlink, setUnlink] = useState<Row | null>(null);
  const [unlinkText, setUnlinkText] = useState('');
  const [hard, setHard] = useState<Row | null>(null);
  const [hardText, setHardText] = useState('');
  const [guardianAck, setGuardianAck] = useState(false);

  const list = useAdminPatients(applied);
  const exporter = useExportAdminPatients();
  const deletion = useAdminPatientDeletion(hard?.id ?? null);
  const unlinkMutation = useUnlinkAdminPatient();
  const hardMutation = useDeleteAdminPatient();

  const confirmUnlink = (id: string) => unlinkMutation.mutate(id, {
    onSuccess: () => { setUnlink(null); setUnlinkText(''); },
  });
  const confirmHardDelete = (id: string) => hardMutation.mutate({ id, guardianAck }, {
    onSuccess: () => { setHard(null); setHardText(''); setGuardianAck(false); },
  });

  const rows = list.data?.data ?? [];
  const meta = list.data?.meta;
  const stats = list.data?.stats;
  const filtered = applied.search !== '' || applied.therapist !== '' || applied.caseStatus !== 'all' || applied.accountStatus !== 'all';
  const listFailed = list.isError && list.data === undefined;

  const columns: DataTableColumn<Row>[] = [
    {
      key: 'patient',
      header: t('admin.patients.patient'),
      render: (row) => {
        const href = row.id ? `/admin-dashboard/patient-detail?patient=${encodeURIComponent(row.id)}` : null;
        return (
          <span className="flex items-center gap-3">
            <Avatar alt={row.name} fallback={row.initials} />
            <span className="flex min-w-0 flex-col gap-1">
              {href ? <PanelLink to={href}>{row.name}</PanelLink> : <span>{row.name}</span>}
              <span>{row.file_no}</span>
            </span>
          </span>
        );
      },
    },
    {
      key: 'therapist',
      header: t('admin.patients.assigned_therapist'),
      render: (row) => {
        const href = row.id ? `/admin-dashboard/patient-detail?patient=${encodeURIComponent(row.id)}` : null;
        return (
          <span className="flex min-w-0 flex-col gap-1">
            {row.therapist?.id ? (
              <PanelLink to={`/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(row.therapist.id)}`}>{row.therapist.name}</PanelLink>
            ) : (
              <span>{row.therapist?.name || '—'}</span>
            )}
            {row.therapist?.type ? <span>{row.therapist.type}</span> : null}
            {row.relationship_count > 1 && href ? (
              <PanelLink to={`${href}#linked-clinicians`}>+{row.relationship_count - 1}{t('admin.patients.more')}</PanelLink>
            ) : null}
          </span>
        );
      },
    },
    {
      key: 'contact',
      header: t('admin.patients.contact'),
      render: (row) => (
        <span className="flex min-w-0 flex-col gap-1">
          <span>{row.email}</span>
          <span>{row.phone_display}{row.phone_kind ? ` · ${row.phone_kind}` : ''}</span>
        </span>
      ),
    },
    {
      key: 'status',
      header: t('admin.patients.status'),
      render: (row) => (
        <span className="flex flex-wrap items-center gap-2">
          <Badge tone={row.case_variant === 'warning' ? 'warning' : 'neutral'}>{row.case_status}</Badge>
          <Badge tone={row.is_active ? 'success' : 'neutral'}>{row.is_active ? t('admin.patients.active') : t('admin.patients.disabled')}</Badge>
        </span>
      ),
    },
    {
      key: 'actions',
      header: t('admin.patients.actions'),
      render: (row) => {
        const href = row.id ? `/admin-dashboard/patient-detail?patient=${encodeURIComponent(row.id)}` : null;
        if (!href) return null;
        return (
          <span className="flex items-center gap-2">
            <PanelLink to={href} aria-label={t('admin.patients.view_details')}><Icon icon={EyeIcon} size="md" /></PanelLink>
            <PanelLink to={`${href}&edit=identity`} aria-label={t('admin.patients.edit')}><Icon icon={SquarePenIcon} size="md" /></PanelLink>
            <Button variant="danger" type="button" size="sm" iconOnly icon={<Icon icon={Trash2Icon} size="md" />} aria-label={t('admin.patients.unlink_from_therapist')} onClick={() => { setUnlink(row); setUnlinkText(''); }} />
            <Button variant="danger" type="button" size="sm" iconOnly icon={<Icon icon={CircleXIcon} />} aria-label={t('admin.patients.permanently_delete_patient_account')} title={t('admin.patients.permanently_delete_patient_account')} onClick={() => { setHard(row); setHardText(''); setGuardianAck(false); }} />
          </span>
        );
      },
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.patients.patients')}
        subtitle={t('admin.patients.manage_patient_accounts_across_the_platform')}
        actions={
          <span className="flex flex-wrap items-center gap-2">
            <span className="flex flex-wrap items-center gap-2">
              <Button variant="secondary" type="button" busy={exporter.isPending} onClick={() => exporter.mutate(applied)}>{t('admin.patients.export_excel')}</Button>
              {filtered ? <span>{t('admin.patients.exporting_filtered_results')}</span> : null}
            </span>
            <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={() => add.openWith()}>{t('admin.patients.add_patient')}</Button>
          </span>
        }
      />

      {listFailed ? null : (
        <StatGrid>
          <StatCard loading={list.isPending} label={t('admin.patients.total_patients')} value={(stats?.total ?? 0).toLocaleString()} delta={t('admin.patients.all_patients_on_the_platform')} icon={<Icon icon={UsersIcon} size="md" />} />
          <StatCard loading={list.isPending} label={t('admin.patients.active_accounts')} value={(stats?.active ?? 0).toLocaleString()} delta={t('admin.patients.can_log_in_to_the_portal')} tone="success" icon={<Icon icon={UsersIcon} size="md" />} />
          <StatCard loading={list.isPending} label={t('admin.patients.open_cases')} value={(stats?.open ?? 0).toLocaleString()} delta={t('admin.patients.at_least_one_active_injury')} tone="primary" icon={<Icon icon={UsersIcon} size="md" />} />
          <StatCard loading={list.isPending} label={t('admin.patients.closed_cases')} value={(stats?.closed ?? 0).toLocaleString()} delta={t('admin.patients.no_active_injuries')} icon={<Icon icon={UsersIcon} size="md" />} />
        </StatGrid>
      )}

      <Toolbar
        search={
          <SearchInput
            value={draft.search}
            placeholder={t('admin.patients.name_email_or_phone')}
            onChange={(value) => setDraft({ ...draft, search: value })}
            onSubmit={() => setApplied({ ...draft, page: 1 })}
          />
        }
        filters={
          <>
            <SearchInput
              value={draft.therapist}
              placeholder={t('admin.patients.therapist_name_phone_or_email')}
              onChange={(value) => setDraft({ ...draft, therapist: value })}
              onSubmit={() => setApplied({ ...draft, page: 1 })}
            />
            <FilterSelect
              label={t('admin.patients.case_status')}
              value={draft.caseStatus}
              options={[
                { value: 'all', label: t('admin.patients.all_cases') },
                { value: 'open', label: t('admin.patients.open') },
                { value: 'closed', label: t('admin.patients.closed') },
              ]}
              onChange={(value) => setDraft({ ...draft, caseStatus: value })}
            />
            <FilterSelect
              label={t('admin.patients.account_status')}
              value={draft.accountStatus}
              options={[
                { value: 'all', label: t('admin.patients.all_accounts') },
                { value: 'active', label: t('admin.patients.active') },
                { value: 'disabled', label: t('admin.patients.disabled') },
              ]}
              onChange={(value) => setDraft({ ...draft, accountStatus: value })}
            />
            <Button variant="secondary" type="button" onClick={() => setApplied({ ...draft, page: 1 })}>{t('admin.patients.apply')}</Button>
            <Button variant="secondary" type="button" onClick={() => { setDraft(EMPTY); setApplied(EMPTY); }}>{t('admin.patients.clear')}</Button>
          </>
        }
      />

      {listFailed ? (
        <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
      ) : (
        <DataTable
          columns={columns}
          rows={rows}
          rowKey={(row) => row.id ?? row.email}
          loading={list.isFetching}
          empty={
            <EmptyState
              size="compact"
              icon={UsersIcon}
              title={t('admin.patients.no_patients_found')}
              description={filtered ? t('admin.patients.try_adjusting_your_filters') : t('admin.patients.add_a_patient_to_get_started')}
            />
          }
        />
      )}

      {meta ? (
        <Pagination
          variant="footer"
          total={meta.total}
          perPage={meta.per_page}
          currentPage={meta.current_page}
          hasMore={meta.current_page < meta.last_page}
          hasPrev={meta.current_page > 1}
          label={t('admin.patients.patients_2')}
          onNext={() => setApplied({ ...applied, page: applied.page + 1 })}
          onPrev={() => setApplied({ ...applied, page: Math.max(1, applied.page - 1) })}
        />
      ) : null}

      <AddPatientModal form={add} />

      <ConfirmModal
        title={t('admin.patients.unlink_patient')}
        subtitle={t('admin.patients.type_delete_to_confirm_2')}
        dialogId="unlink-patient"
        open={unlink !== null}
        locked={unlinkMutation.isPending}
        onClose={() => setUnlink(null)}
        onConfirm={() => unlink?.id && confirmUnlink(unlink.id)}
        confirmLabel={t('admin.patients.unlink')}
        busy={unlinkMutation.isPending}
        busyLabel={t('admin.patients.unlinking')}
        confirmDisabled={unlinkText !== 'DELETE' || unlinkMutation.isPending}
        variant="danger"
      >
        <p>{t('admin.patients.remove')}<strong>{unlink?.name}</strong>{t('admin.patients.from')}{unlink?.therapist?.name || t('admin.patients.this_therapist')}?</p>
        <Input value={unlinkText} onChange={(event) => setUnlinkText(event.target.value)} placeholder={t('admin.patients.delete')} aria-label={t('admin.patients.type_delete_to_confirm')} />
      </ConfirmModal>

      <ConfirmModal
        title={t('admin.patients.permanently_delete_patient')}
        subtitle={t('admin.patients.type_delete_to_confirm_2')}
        dialogId="hard-delete-patient"
        open={hard !== null}
        locked={hardMutation.isPending}
        onClose={() => setHard(null)}
        onConfirm={() => hard?.id && confirmHardDelete(hard.id)}
        confirmLabel={t('admin.patients.delete_account')}
        busy={hardMutation.isPending}
        busyLabel={t('admin.patients.deleting')}
        confirmDisabled={hardText !== 'DELETE' || (deletion.isError && deletion.data === undefined) || (deletion.data?.requires_guardian_ack && !guardianAck) || hardMutation.isPending}
        variant="danger"
      >
        <p>{t('admin.patients.delete_2')}<strong>{hard?.name}</strong>{t('admin.patients.and_the_records_listed_below')}</p>
        {deletion.isError && deletion.data === undefined ? (
          <ErrorState size="compact" onRetry={() => void deletion.refetch()} retrying={deletion.isFetching} />
        ) : (
          <ul>{(deletion.data?.lines ?? []).map((line) => <li key={line}>{line}</li>)}</ul>
        )}
        {deletion.data?.requires_guardian_ack ? (
          <Checkbox checked={guardianAck} onCheckedChange={(checked) => setGuardianAck(checked)} label={t('admin.patients.this_person_is_a_guardian_of_other_patients')} />
        ) : null}
        <Input value={hardText} onChange={(event) => setHardText(event.target.value)} placeholder={t('admin.patients.delete')} aria-label={t('admin.patients.type_delete_to_confirm')} />
      </ConfirmModal>
    </Page>
  );
}

function AddPatientModal({ form }: { form: FormModalState<AddPatientFields, never> }) {
  const { fields, set } = form;
  const suggestions = useAdminPatientTherapists(fields.therapist_query, form.open);
  const search = useSearchPatientsForCreate();
  const errors = { ...search.fieldErrors, ...form.errors };

  const runSearch = () => search.mutate({ phone: fields.phone, first_name: fields.first_name, last_name: fields.last_name, date_of_birth: fields.date_of_birth, email: fields.email }, {
    onSuccess: (data) => set({ lookup: data.state, matches: data.results, existing_user_id: '' }),
  });

  const busy = search.isPending || form.pending;
  const submitLabel = fields.lookup === 'idle' ? 'Search' : fields.existing_user_id ? 'Link patient' : 'Create patient';
  const busyLabel = fields.lookup === 'idle' ? 'Searching…' : 'Saving…';
  const canSubmit = fields.lookup === 'idle' ? true : fields.therapist_id !== '';

  return (
    <FormModal
      title={t('admin.patients.add_patient')}
      subtitle={t('admin.patients.search_first_then_link_an_existing_person_or')}
      dialogId="add-patient"
      busyLabel={busyLabel}
      submitLabel={submitLabel}
      {...form.modal}
      locked={busy}
      busy={busy}
      onClose={() => {
        search.reset();
        form.close();
      }}
      onSubmit={() => {
        if (!canSubmit) return;
        if (fields.lookup === 'idle') runSearch();
        else form.submit();
      }}
    >
      <div className="flex flex-col gap-3">
        <Field id="add-phone" label={t('admin.patients.phone')} error={errors.phone}><Input id="add-phone" value={fields.phone} onChange={(event) => set({ phone: event.target.value })} /></Field>
        <Field id="add-first" label={t('admin.patients.first_name')} error={errors.first_name}><Input id="add-first" value={fields.first_name} onChange={(event) => set({ first_name: event.target.value })} /></Field>
        <Field id="add-last" label={t('admin.patients.last_name')} error={errors.last_name}><Input id="add-last" value={fields.last_name} onChange={(event) => set({ last_name: event.target.value })} /></Field>
        <Field id="add-dob" label={t('admin.patients.date_of_birth')} error={errors.date_of_birth}><DatePicker id="add-dob" value={fields.date_of_birth} onChange={(value) => set({ date_of_birth: value })} /></Field>
        <Field id="add-email" label={t('admin.patients.email')} error={errors.email}><Input id="add-email" type="email" value={fields.email} onChange={(event) => set({ email: event.target.value })} /></Field>
        <Field id="add-gender" label={t('admin.patients.gender')} error={errors.gender}>
          <Select id="add-gender" value={fields.gender} onChange={(event) => set({ gender: event.target.value })}>
            <option value="male">{t('admin.patients.male')}</option>
            <option value="female">{t('admin.patients.female')}</option>
          </Select>
        </Field>
        <Field id="add-therapist" label={t('admin.patients.therapist')} error={errors.therapist_id}>
          <Input id="add-therapist" value={fields.therapist_query} onChange={(event) => set({ therapist_query: event.target.value, therapist_id: '' })} placeholder={t('admin.patients.search_by_name')} />
        </Field>
        {suggestions.isError && suggestions.data === undefined && fields.therapist_id === '' ? (
          <ErrorState size="compact" onRetry={() => void suggestions.refetch()} retrying={suggestions.isFetching} />
        ) : null}
        {(suggestions.data ?? []).length > 0 && fields.therapist_id === '' ? (
          <ul className="flex flex-col gap-1">
            {(suggestions.data ?? []).map((item) => (
              <li key={item.id}>
                <Button variant="secondary" type="button" onClick={() => set({ therapist_id: item.id, therapist_query: item.name })}>
                  {item.name}{item.type ? ` · ${item.type}` : ''}
                </Button>
              </li>
            ))}
          </ul>
        ) : null}
        {fields.lookup === 'results' ? (
          <RadioGroup
            name="existing"
            value={fields.existing_user_id}
            options={[
              ...fields.matches.map((item) => ({ value: item.id, label: `${item.name} ${item.phone ?? item.email ?? ''}` })),
              { value: '', label: t('admin.patients.create_a_new_patient') },
            ]}
            onChange={(existing_user_id) => set({ existing_user_id })}
          />
        ) : null}
        {fields.lookup === 'notfound' ? <p>{t('admin.patients.no_matching_person_creating_a_new_patient')}</p> : null}
      </div>
    </FormModal>
  );
}
