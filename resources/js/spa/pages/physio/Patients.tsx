import { useMemo, useState } from 'react';
import { MapPinIcon, PlusIcon, UsersIcon } from '@heroicons/react/24/outline';
import { MapPinIcon as MapPinSolidIcon } from '@heroicons/react/24/solid';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Checkbox } from '../../components/form/Checkbox';
import { Field } from '../../components/form/Field';
import { FilterSelect } from '../../components/form/FilterSelect';
import { FormFieldError } from '../../components/form/FormFieldError';
import { Input } from '../../components/form/Input';
import { PhoneCountryInput } from '../../components/form/PhoneCountryInput';
import { SearchInput } from '../../components/form/SearchInput';
import { Select } from '../../components/form/Select';
import { FormModal } from '../../components/modal/FormModal';
import { Alert } from '../../components/ui/Alert';
import { Avatar } from '../../components/ui/Avatar';
import { Badge, type BadgeTone } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { DataTable, type DataTableColumn } from '../../components/ui/DataTable';
import { EmptyState } from '../../components/ui/EmptyState';
import { Grid, Stack } from '../../components/ui/layout';
import { List, ListRow } from '../../components/ui/List';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { Pagination } from '../../components/ui/Pagination';
import { Toolbar } from '../../components/ui/Toolbar';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { formatNumber } from '../../lib/format';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';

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

function portalTone(variant: string): BadgeTone {
  if (variant === 'active') {
    return 'success';
  }
  if (variant === 'not_activated' || variant === 'inactive') {
    return 'warning';
  }
  return 'neutral';
}

export function PhysioPatientsPage() {
  usePageMeta({ title: 'Patients', breadcrumbs: [{ url: null, label: 'Patients' }] });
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
  const offset = (page - 1) * (list.data?.meta.per_page ?? 20);
  const ordered = useMemo(() => [...pinned, ...rest], [pinned, rest]);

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

  function pinButton(row: PatientRow) {
    const pinDisabled = !row.is_pinned && pinnedCount >= pinLimit;
    return (
      <Button
        variant="secondary"
        size="sm"
        iconOnly
        type="button"
        disabled={pinDisabled || pin.isPending}
        title={pinDisabled ? 'Maximum 10 pinned patients' : row.is_pinned ? 'Unpin patient' : 'Pin patient'}
        aria-label={row.is_pinned ? 'Unpin patient' : 'Pin patient'}
        aria-pressed={row.is_pinned}
        icon={row.is_pinned ? <MapPinSolidIcon className="size-4" aria-hidden="true" /> : <MapPinIcon className="size-4" aria-hidden="true" />}
        onClick={(event) => {
          event.stopPropagation();
          pin.mutate(row.id);
        }}
      >
        Pin
      </Button>
    );
  }

  const columns: DataTableColumn<PatientRow>[] = [
    {
      key: 'nb',
      header: 'NB',
      render: (row) => {
        const index = ordered.findIndex((item) => item.id === row.id);
        return offset + index + 1;
      },
    },
    {
      key: 'name',
      header: 'Name',
      render: (row) => (
        <span className="flex items-center gap-3">
          <Avatar fallback={row.initials} alt="" />
          <span>{row.name}</span>
        </span>
      ),
    },
    { key: 'phone', header: 'Phone' },
    {
      key: 'email',
      header: 'Email',
      hideBelow: 'xl',
      render: (row) => row.email ?? '—',
    },
    {
      key: 'portal',
      header: 'Portal',
      render: (row) => <Badge tone={portalTone(row.portal_variant)}>{row.portal_label}</Badge>,
    },
    {
      key: 'case',
      header: 'Case',
      render: (row) => <Badge tone={row.has_open_case ? 'success' : 'neutral'}>{row.has_open_case ? 'Open' : 'Closed'}</Badge>,
    },
    {
      key: 'pin',
      header: <span className="sr-only">Pin</span>,
      align: 'end',
      render: (row) => pinButton(row),
    },
  ];

  const empty = (
    <EmptyState
      size="compact"
      icon={UsersIcon}
      title={filtersActive ? 'No patients match the current filters.' : 'No patients yet.'}
      description={filtersActive ? 'Try clearing the search or filters.' : 'Click + Add Patient to register your first patient.'}
    />
  );

  return (
    <Page>
      <Stack gap="6">
        <PageHeader
          title="Patients"
          subtitle="Search, filter, and access patient records quickly."
          actions={(
            <Button
              variant="primary"
              type="button"
              icon={<PlusIcon className="size-4" aria-hidden="true" />}
              onClick={() => {
                setForm(blankForm());
                setErrors({});
                setSearchState('idle');
                setHits([]);
                setModalOpen(true);
              }}
            >
              Add patient
            </Button>
          )}
        />

        <Toolbar
          search={(
            <SearchInput
              value={draft.q}
              placeholder="Name, phone, or email…"
              onChange={(q) => setDraft({ ...draft, q })}
              onSubmit={apply}
            />
          )}
          filters={(
            <>
              <FilterSelect
                label="Case status"
                value={draft.case}
                onChange={(caseStatus) => setDraft({ ...draft, case: caseStatus })}
                options={[
                  { value: 'all', label: 'All cases' },
                  { value: 'open', label: 'Open' },
                  { value: 'closed', label: 'Closed' },
                ]}
              />
              <FilterSelect
                label="Portal status"
                value={draft.account}
                onChange={(account) => setDraft({ ...draft, account })}
                options={[
                  { value: 'all', label: 'All portals' },
                  { value: 'active', label: 'Active' },
                  { value: 'not_activated', label: 'Not activated' },
                ]}
              />
              <FilterSelect
                label="Practice type"
                value={draft.practice}
                onChange={(practice) => setDraft({ ...draft, practice })}
                options={[
                  { value: 'all', label: 'All' },
                  { value: 'clinic', label: 'Clinic' },
                  { value: 'private', label: 'Private' },
                  { value: 'both', label: 'Both' },
                ]}
              />
            </>
          )}
          actions={(
            <>
              <Button variant="secondary" type="button" disabled={list.isFetching} onClick={apply}>Apply</Button>
              <Button variant="secondary" type="button" disabled={list.isFetching} onClick={clear}>Clear</Button>
            </>
          )}
        />

        <div className="flex flex-wrap items-center gap-3" aria-label="Caseload summary">
          <span>Patients {formatNumber(list.data?.stats.caseload ?? 0)}</span>
          <span aria-hidden="true">·</span>
          <span>Open cases {formatNumber(list.data?.stats.open_cases ?? 0)}</span>
          <span aria-hidden="true">·</span>
          <span>Closed cases {formatNumber(list.data?.stats.closed_cases ?? 0)}</span>
          {filtersActive ? (
            <>
              <span aria-hidden="true">·</span>
              <span>Showing {formatNumber(list.data?.meta.total ?? 0)}</span>
            </>
          ) : null}
        </div>

        <div className="hidden md:block">
          <DataTable
            columns={columns}
            rows={ordered}
            loading={list.isFetching}
            empty={empty}
            rowKey={(row) => row.id}
            onRowClick={(row) => openProfile(row.id)}
            emphasized={(row) => row.is_pinned}
            rowProps={(row) => {
              const draggable = list.data?.pin_sort === true && row.is_pinned;
              return {
                role: 'link',
                'aria-label': `View details for ${row.name}`,
                draggable,
                onDragStart: draggable
                  ? (event) => event.dataTransfer.setData('text/plain', row.id)
                  : undefined,
                onDragOver: draggable
                  ? (event) => event.preventDefault()
                  : undefined,
                onDrop: draggable
                  ? (event) => {
                      event.preventDefault();
                      onDrop(row.id, event.dataTransfer.getData('text/plain'));
                    }
                  : undefined,
              };
            }}
          />
        </div>

        <div className="md:hidden">
          {ordered.length === 0 && list.isSuccess ? empty : (
            <List label="Patients">
              {ordered.map((row) => (
                <ListRow
                  key={row.id}
                  leading={<Avatar fallback={row.initials} alt="" />}
                  title={row.name}
                  meta={row.phone}
                  trailing={pinButton(row)}
                  onClick={() => openProfile(row.id)}
                />
              ))}
            </List>
          )}
        </div>

        <Pagination
          variant="footer"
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
      </Stack>

      <FormModal
        title="Add patient"
        titleHelp="Search needs a phone or any 2 fields. To create, enter first name, last name, and phone — or a complete guardian set when guardian is enabled."
        dialogId="ap"
        open={modalOpen}
        locked={busy}
        onClose={() => setModalOpen(false)}
      >
        <fieldset disabled={busy}>
          <Stack gap="4">
            {errors.addForm_phone ? <Alert tone="danger">{errors.addForm_phone}</Alert> : null}
            <Stack gap="3">
              <p>Patient information</p>
              <Grid>
                <Field id="ap-phone" label="Phone" error={errors.addForm_phone}>
                  <PhoneCountryInput
                    id="ap-phone"
                    options={list.data?.phone_countries ?? []}
                    value={form.addForm_phone}
                    placeholder="81 234 567"
                    errorKey="addForm_phone"
                    error={errors.addForm_phone}
                    onChange={(phone) => setForm({ ...form, addForm_phone: phone })}
                  />
                </Field>
                <Field id="ap-email" label="Email" error={errors.addForm_email}>
                  <Input
                    id="ap-email"
                    value={form.addForm_email}
                    onChange={(event) => setForm({ ...form, addForm_email: event.target.value })}
                  />
                </Field>
                <Field id="ap-first" label="First name" error={errors.addForm_firstName}>
                  <Input
                    id="ap-first"
                    value={form.addForm_firstName}
                    onChange={(event) => setForm({ ...form, addForm_firstName: event.target.value })}
                  />
                </Field>
                <Field id="ap-middle" label="Middle name">
                  <Input
                    id="ap-middle"
                    value={form.addForm_middleName}
                    onChange={(event) => setForm({ ...form, addForm_middleName: event.target.value })}
                  />
                </Field>
                <Field id="ap-last" label="Last name" error={errors.addForm_lastName}>
                  <Input
                    id="ap-last"
                    value={form.addForm_lastName}
                    onChange={(event) => setForm({ ...form, addForm_lastName: event.target.value })}
                  />
                </Field>
                <Field id="ap-dob" label="Date of birth">
                  <Input
                    id="ap-dob"
                    type="date"
                    value={form.addForm_dob}
                    onChange={(event) => setForm({ ...form, addForm_dob: event.target.value })}
                  />
                </Field>
                <Field id="ap-gender" label="Gender">
                  <Select
                    id="ap-gender"
                    value={form.addForm_gender}
                    onChange={(event) => setForm({ ...form, addForm_gender: event.target.value })}
                  >
                    <option value="">Select</option>
                    <option value="male">Male</option>
                    <option value="female">Female</option>
                  </Select>
                </Field>
                <Field id="ap-practice" label="Practice setting" error={errors.addForm_isClinicPatient} full>
                  <div className="flex flex-wrap items-center gap-4">
                    <label className="flex items-center gap-2">
                      <Checkbox
                        checked={form.addForm_isClinicPatient}
                        onChange={(event) => setForm({ ...form, addForm_isClinicPatient: event.target.checked })}
                      />
                      Clinic
                    </label>
                    <label className="flex items-center gap-2">
                      <Checkbox
                        checked={form.addForm_isPrivatePatient}
                        onChange={(event) => setForm({ ...form, addForm_isPrivatePatient: event.target.checked })}
                      />
                      Private
                    </label>
                  </div>
                  <FormFieldError field="addForm_isClinicPatient" error={errors.addForm_isClinicPatient} />
                </Field>
                <Field id="ap-guardian-toggle" label="Guardian" full>
                  <label className="flex items-center gap-2">
                    <Checkbox
                      checked={form.addForm_hasGuardian}
                      onChange={(event) => setForm({ ...form, addForm_hasGuardian: event.target.checked })}
                    />
                    Include guardian details
                  </label>
                </Field>
                {form.addForm_hasGuardian ? (
                  <>
                    <Field id="ap-g-first" label="Guardian first name" error={errors.addForm_guardianFirstName}>
                      <Input
                        id="ap-g-first"
                        value={form.addForm_guardianFirstName}
                        onChange={(event) => setForm({ ...form, addForm_guardianFirstName: event.target.value })}
                      />
                    </Field>
                    <Field id="ap-g-last" label="Guardian last name" error={errors.addForm_guardianLastName}>
                      <Input
                        id="ap-g-last"
                        value={form.addForm_guardianLastName}
                        onChange={(event) => setForm({ ...form, addForm_guardianLastName: event.target.value })}
                      />
                    </Field>
                    <Field id="ap-g-phone" label="Guardian phone" error={errors.addForm_guardianPhone}>
                      <PhoneCountryInput
                        id="ap-g-phone"
                        options={list.data?.phone_countries ?? []}
                        value={form.addForm_guardianPhone}
                        blurSync
                        errorKey="addForm_guardianPhone"
                        error={errors.addForm_guardianPhone}
                        onChange={(phone) => setForm({ ...form, addForm_guardianPhone: phone })}
                      />
                    </Field>
                    <Field id="ap-g-rel" label="Relationship" error={errors.addForm_guardianRelationship}>
                      <Select
                        id="ap-g-rel"
                        value={form.addForm_guardianRelationship}
                        onChange={(event) => setForm({ ...form, addForm_guardianRelationship: event.target.value })}
                      >
                        <option value="">Select</option>
                        {['mother', 'father', 'legal guardian', 'grandparent', 'sibling', 'other'].map((value) => (
                          <option key={value} value={value}>{value}</option>
                        ))}
                      </Select>
                    </Field>
                  </>
                ) : null}
              </Grid>
            </Stack>

            {searchState === 'results' ? (
              <Stack gap="3">
                <p>Matching records</p>
                <List label="Matching records">
                  {hits.map((hit) => (
                    <ListRow
                      key={hit.encrypted_user_id}
                      leading={<Avatar fallback={hit.initials} alt="" />}
                      title={hit.full_name}
                      meta={[hit.phone, hit.email].filter(Boolean).join(' · ')}
                      trailing={hit.already_mine ? (
                        <span>Already on your list</span>
                      ) : (
                        <Button
                          variant="primary"
                          size="sm"
                          type="button"
                          onClick={() => create.mutate({ path: '/physio/patients/link', userId: hit.encrypted_user_id })}
                        >
                          Add to my list
                        </Button>
                      )}
                    />
                  ))}
                </List>
                <Button variant="secondary" type="button" onClick={() => setSearchState('notfound')}>
                  None of these — create new
                </Button>
              </Stack>
            ) : null}

            {searchState === 'toomany' ? <Alert tone="warning">Too many matches. Add another detail and search again.</Alert> : null}
            {searchState === 'notfound' ? <Alert tone="neutral">No matching record. You can create a new patient with these details.</Alert> : null}

            <div className="flex flex-wrap items-center justify-end gap-2">
              {searchState === 'idle' || searchState === 'toomany' ? (
                <Button variant="primary" type="button" disabled={busy} onClick={() => search.mutate()} busy={search.isPending} busyLabel="Searching…">
                  Search
                </Button>
              ) : (
                <Button
                  variant="secondary"
                  type="button"
                  disabled={busy}
                  onClick={() => {
                    setSearchState('idle');
                    setHits([]);
                  }}
                >
                  ← Search again
                </Button>
              )}
              {searchState === 'notfound' ? (
                <Button
                  variant="primary"
                  type="button"
                  disabled={busy}
                  onClick={() => create.mutate({ path: '/physio/patients' })}
                  busy={create.isPending}
                  busyLabel="Creating…"
                >
                  Create new patient
                </Button>
              ) : null}
            </div>
          </Stack>
        </fieldset>
      </FormModal>
    </Page>
  );
}
