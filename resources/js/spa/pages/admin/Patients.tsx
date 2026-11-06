import { useState } from 'react';
import { CircleXIcon, EyeIcon, Icon, PlusIcon, SquarePenIcon, Trash2Icon, UsersIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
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
import { api } from '../../lib/api/client';
import { axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import type { NumberedPageMeta } from '../../lib/api/types';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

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
  meta: NumberedPageMeta;
  stats: { total: number; active: number; open: number; closed: number };
};

type Filters = { search: string; therapist: string; caseStatus: string; accountStatus: string; page: number };
const EMPTY: Filters = { search: '', therapist: '', caseStatus: 'all', accountStatus: 'all', page: 1 };

export function PatientsPage() {
  usePageMeta({ title: t('admin.patients.patients'), breadcrumbs: [{ url: null, label: t('admin.patients.patients') }] });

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
    onSuccess: () => { toast({ title: t('admin.patients.patient_unlinked'), body: t('admin.patients.the_patient_was_removed_from_this_therapist_relationship'), status: 'success' }); setUnlink(null); setUnlinkText(''); refresh(); },
    onError: (error) => toast({ title: t('admin.patients.cannot_unlink_patient'), body: axiosMessage(error), status: 'danger' }),
  });

  const hardMutation = useMutation({
    mutationFn: async (id: string) => api.delete(`/admin/patients/${encodeURIComponent(id)}`, { data: { confirm: 'DELETE', guardian_ack: guardianAck } }),
    onSuccess: () => { toast({ title: t('admin.patients.patient_deleted'), status: 'success' }); setHard(null); setHardText(''); setGuardianAck(false); refresh(); },
    onError: (error) => toast({ title: t('admin.patients.cannot_delete_patient'), body: axiosMessage(error), status: 'danger' }),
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
            <form method="post" action="/admin-dashboard/exports/patients" className="flex flex-wrap items-center gap-2">
              <Input type="hidden" name="_token" value={csrf()} />
              {applied.search !== '' && <Input type="hidden" name="search" value={applied.search} />}
              {applied.therapist !== '' && <Input type="hidden" name="therapist_search" value={applied.therapist} />}
              {applied.caseStatus !== 'all' && <Input type="hidden" name="case_status" value={applied.caseStatus} />}
              {applied.accountStatus !== 'all' && <Input type="hidden" name="account_status" value={applied.accountStatus} />}
              <Button variant="secondary" type="submit">{t('admin.patients.export_excel')}</Button>
              {filtered ? <span>{t('admin.patients.exporting_filtered_results')}</span> : null}
            </form>
            <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={() => setAddOpen(true)}>{t('admin.patients.add_patient')}</Button>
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

      <AddPatientModal open={addOpen} onClose={() => setAddOpen(false)} onCreated={refresh} />

      <ConfirmModal
        title={t('admin.patients.unlink_patient')}
        subtitle={t('admin.patients.type_delete_to_confirm_2')}
        dialogId="unlink-patient"
        open={unlink !== null}
        locked={unlinkMutation.isPending}
        onClose={() => setUnlink(null)}
        onConfirm={() => unlink?.id && unlinkMutation.mutate(unlink.id)}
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
        onConfirm={() => hard?.id && hardMutation.mutate(hard.id)}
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
    onError: (error) => toast({ title: t('admin.patients.search_failed'), body: axiosMessage(error), status: 'danger' }),
  });

  const create = useMutation({
    mutationFn: async () => api.post('/admin/patients', {
      first_name: first, last_name: last, date_of_birth: dob, gender, email, phone, therapist_id: therapistId, existing_user_id: existingId || null, is_clinic_patient: true, is_private_patient: false,
    }),
    onSuccess: () => { toast({ title: t('admin.patients.patient_created'), status: 'success' }); onClose(); onCreated(); },
    onError: (error) => toast({ title: t('admin.patients.could_not_create_patient'), body: axiosMessage(error), status: 'danger' }),
  });

  const busy = search.isPending || create.isPending;
  const submitLabel = state === 'idle' ? 'Search' : existingId ? 'Link patient' : 'Create patient';
  const busyLabel = state === 'idle' ? 'Searching…' : 'Saving…';
  const canSubmit = state === 'idle' ? true : therapistId !== '';

  return (
    <FormModal
      title={t('admin.patients.add_patient')}
      subtitle={t('admin.patients.search_first_then_link_an_existing_person_or')}
      dialogId="add-patient"
      open={open}
      locked={busy}
      busy={busy}
      busyLabel={busyLabel}
      submitLabel={submitLabel}
      onClose={onClose}
      onSubmit={() => {
        if (!canSubmit) return;
        if (state === 'idle') search.mutate();
        else create.mutate();
      }}
    >
      <div className="flex flex-col gap-3">
        <Field id="add-phone" label={t('admin.patients.phone')}><Input id="add-phone" value={phone} onChange={(event) => setPhone(event.target.value)} /></Field>
        <Field id="add-first" label={t('admin.patients.first_name')}><Input id="add-first" value={first} onChange={(event) => setFirst(event.target.value)} /></Field>
        <Field id="add-last" label={t('admin.patients.last_name')}><Input id="add-last" value={last} onChange={(event) => setLast(event.target.value)} /></Field>
        <Field id="add-dob" label={t('admin.patients.date_of_birth')}><DatePicker id="add-dob" value={dob} onChange={(value) => setDob(value)} /></Field>
        <Field id="add-email" label={t('admin.patients.email')}><Input id="add-email" type="email" value={email} onChange={(event) => setEmail(event.target.value)} /></Field>
        <Field id="add-gender" label={t('admin.patients.gender')}>
          <Select id="add-gender" value={gender} onChange={(event) => setGender(event.target.value)}>
            <option value="male">{t('admin.patients.male')}</option>
            <option value="female">{t('admin.patients.female')}</option>
          </Select>
        </Field>
        <Field id="add-therapist" label={t('admin.patients.therapist')}>
          <Input id="add-therapist" value={therapistQuery} onChange={(event) => { setTherapistQuery(event.target.value); setTherapistId(''); }} placeholder={t('admin.patients.search_by_name')} />
        </Field>
        {suggestions.isError && suggestions.data === undefined && therapistId === '' ? (
          <ErrorState size="compact" onRetry={() => void suggestions.refetch()} retrying={suggestions.isFetching} />
        ) : null}
        {(suggestions.data ?? []).length > 0 && therapistId === '' ? (
          <ul className="flex flex-col gap-1">
            {(suggestions.data ?? []).map((item) => (
              <li key={item.id}>
                <Button variant="secondary" type="button" onClick={() => { setTherapistId(item.id); setTherapistQuery(item.name); }}>
                  {item.name}{item.type ? ` · ${item.type}` : ''}
                </Button>
              </li>
            ))}
          </ul>
        ) : null}
        {state === 'results' ? (
          <RadioGroup
            name="existing"
            value={existingId}
            options={[
              ...results.map((item) => ({ value: item.id, label: `${item.name} ${item.phone ?? item.email ?? ''}` })),
              { value: '', label: t('admin.patients.create_a_new_patient') },
            ]}
            onChange={setExistingId}
          />
        ) : null}
        {state === 'notfound' ? <p>{t('admin.patients.no_matching_person_creating_a_new_patient')}</p> : null}
      </div>
    </FormModal>
  );
}

function csrf(): string {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}
