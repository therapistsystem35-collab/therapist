import { useMemo, useState } from 'react';
import { MapPinIcon, MapPinSolidIcon, PlusIcon, UsersIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Checkbox } from '@/components/common/Checkbox';
import { Field } from '@/components/common/Field';
import { FilterSelect } from '@/components/common/FilterSelect';
import { FormFieldError } from '@/components/common/FormFieldError';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { SearchInput } from '@/components/common/SearchInput';
import { Select } from '@/components/common/Select';
import { FormModal } from '@/components/common/modal/FormModal';
import { Alert } from '@/components/common/Alert';
import { Avatar } from '@/components/common/Avatar';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Grid, Stack } from '@/components/common/layout/layout';
import { List, ListRow } from '@/components/common/List';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Pagination } from '@/components/common/Pagination';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { formatNumber } from '../../lib/format';
import type { PhoneCountryOption } from '../../lib/phone';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';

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
  usePageMeta({ title: t('physio.patients.patients'), breadcrumbs: [{ url: null, label: t('physio.patients.patients') }] });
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

  const loadFailed = list.isError && list.data === undefined;
  const { pinned, ordered } = useMemo(() => {
    const rows = list.data?.data ?? [];
    const pinnedRows = list.data?.pin_sort ? rows.filter((row) => row.is_pinned) : [];
    const rest = list.data?.pin_sort ? rows.filter((row) => !row.is_pinned) : rows;
    return { pinned: pinnedRows, ordered: [...pinnedRows, ...rest] };
  }, [list.data]);
  const filtersActive = applied.q.trim().length >= 2 || applied.case !== 'all' || applied.account !== 'all' || applied.practice !== 'all';
  const pinLimit = list.data?.stats.pin_limit ?? 10;
  const pinnedCount = list.data?.stats.pinned_count ?? 0;

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['physio', 'patients'] });

  const pin = useMutation({
    mutationFn: async (id: string) => api.post(`/physio/patients/${encodeURIComponent(id)}/pin`),
    onSuccess: refresh,
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.patients.could_not_update_the_pin'), status: 'danger' }),
  });

  const reorder = useMutation({
    mutationFn: async (ids: string[]) => api.post('/physio/patients/pins', { ids }),
    onSuccess: refresh,
    onError: (error) => toast({ title: axiosMessage(error) || t('physio.patients.could_not_save_pinned_order_refreshing_the_list'), status: 'danger' }),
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
        title={pinDisabled ? t('physio.patients.maximum_10_pinned_patients') : row.is_pinned ? t('physio.patients.unpin_patient') : t('physio.patients.pin_patient')}
        aria-label={row.is_pinned ? t('physio.patients.unpin_patient') : t('physio.patients.pin_patient')}
        aria-pressed={row.is_pinned}
        icon={row.is_pinned ? <MapPinSolidIcon aria-hidden="true" /> : <MapPinIcon aria-hidden="true" />}
        onClick={(event) => {
          event.stopPropagation();
          pin.mutate(row.id);
        }}
      >{t('physio.patients.pin')}</Button>
    );
  }

  const columns: DataTableColumn<PatientRow>[] = [
    {
      key: 'nb',
      header: t('physio.patients.nb'),
      render: (row) => {
        const index = ordered.findIndex((item) => item.id === row.id);
        return offset + index + 1;
      },
    },
    {
      key: 'name',
      header: t('physio.patients.name'),
      render: (row) => (
        <span className="flex items-center gap-3">
          <Avatar fallback={row.initials} alt="" />
          <span>{row.name}</span>
        </span>
      ),
    },
    { key: 'phone', header: t('physio.patients.phone') },
    {
      key: 'email',
      header: t('physio.patients.email'),
      hideBelow: 'xl',
      render: (row) => row.email ?? '—',
    },
    {
      key: 'portal',
      header: t('physio.patients.portal'),
      render: (row) => <Badge tone={portalTone(row.portal_variant)}>{row.portal_label}</Badge>,
    },
    {
      key: 'case',
      header: t('physio.patients.case'),
      render: (row) => <Badge tone={row.has_open_case ? 'success' : 'neutral'}>{row.has_open_case ? t('physio.patients.open') : t('physio.patients.closed')}</Badge>,
    },
    {
      key: 'pin',
      header: <span className="sr-only">{t('physio.patients.pin')}</span>,
      align: 'end',
      render: (row) => pinButton(row),
    },
  ];

  const empty = loadFailed ? (
    <ErrorState size="compact" onRetry={() => void list.refetch()} retrying={list.isFetching} />
  ) : (
    <EmptyState
      size="compact"
      icon={UsersIcon}
      title={filtersActive ? t('physio.patients.no_patients_match_the_current_filters') : t('physio.patients.no_patients_yet')}
      description={filtersActive ? t('physio.patients.try_clearing_the_search_or_filters') : t('physio.patients.click_add_patient_to_register_your_first_patient')}
    />
  );

  return (
    <Page>
      <Stack gap="6">
        <PageHeader
          title={t('physio.patients.patients')}
          subtitle={t('physio.patients.search_filter_and_access_patient_records_quickly')}
          actions={(
            <Button
              variant="primary"
              type="button"
              icon={<PlusIcon aria-hidden="true" />}
              onClick={() => {
                setForm(blankForm());
                setErrors({});
                setSearchState('idle');
                setHits([]);
                setModalOpen(true);
              }}
            >{t('physio.patients.add_patient')}</Button>
          )}
        />

        <Toolbar
          search={(
            <SearchInput
              value={draft.q}
              placeholder={t('physio.patients.name_phone_or_email')}
              onChange={(q) => setDraft({ ...draft, q })}
              onSubmit={apply}
            />
          )}
          filters={(
            <>
              <FilterSelect
                label={t('physio.patients.case_status')}
                value={draft.case}
                onChange={(caseStatus) => setDraft({ ...draft, case: caseStatus })}
                options={[
                  { value: 'all', label: t('physio.patients.all_cases') },
                  { value: 'open', label: t('physio.patients.open') },
                  { value: 'closed', label: t('physio.patients.closed') },
                ]}
              />
              <FilterSelect
                label={t('physio.patients.portal_status')}
                value={draft.account}
                onChange={(account) => setDraft({ ...draft, account })}
                options={[
                  { value: 'all', label: t('physio.patients.all_portals') },
                  { value: 'active', label: t('physio.patients.active') },
                  { value: 'not_activated', label: t('physio.patients.not_activated') },
                ]}
              />
              <FilterSelect
                label={t('physio.patients.practice_type')}
                value={draft.practice}
                onChange={(practice) => setDraft({ ...draft, practice })}
                options={[
                  { value: 'all', label: t('physio.patients.all') },
                  { value: 'clinic', label: t('physio.patients.clinic') },
                  { value: 'private', label: t('physio.patients.private') },
                  { value: 'both', label: t('physio.patients.both') },
                ]}
              />
            </>
          )}
          actions={(
            <>
              <Button variant="secondary" type="button" disabled={list.isFetching} onClick={apply}>{t('physio.patients.apply')}</Button>
              <Button variant="secondary" type="button" disabled={list.isFetching} onClick={clear}>{t('physio.patients.clear')}</Button>
            </>
          )}
        />

        {loadFailed ? null : (
          <div className="flex flex-wrap items-center gap-3" aria-label={t('physio.patients.caseload_summary')}>
            <span>{t('physio.patients.patients_2')}{formatNumber(list.data?.stats.caseload ?? 0)}</span>
            <span aria-hidden="true">·</span>
            <span>{t('physio.patients.open_cases')}{formatNumber(list.data?.stats.open_cases ?? 0)}</span>
            <span aria-hidden="true">·</span>
            <span>{t('physio.patients.closed_cases')}{formatNumber(list.data?.stats.closed_cases ?? 0)}</span>
            {filtersActive ? (
              <>
                <span aria-hidden="true">·</span>
                <span>{t('physio.patients.showing')}{formatNumber(list.data?.meta.total ?? 0)}</span>
              </>
            ) : null}
          </div>
        )}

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
                'aria-label': t('physio.patients.view_details_for_name', { name: row.name }),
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
          {ordered.length === 0 && (list.isSuccess || loadFailed) ? empty : (
            <List label={t('physio.patients.patients')}>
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
          label={t('physio.patients.patients_3')}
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
        title={t('physio.patients.add_patient')}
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
              <p>{t('physio.patients.patient_information')}</p>
              <Grid>
                <Field id="ap-phone" label={t('physio.patients.phone')} error={errors.addForm_phone}>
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
                <Field id="ap-email" label={t('physio.patients.email')} error={errors.addForm_email}>
                  <Input
                    id="ap-email"
                    value={form.addForm_email}
                    onChange={(event) => setForm({ ...form, addForm_email: event.target.value })}
                  />
                </Field>
                <Field id="ap-first" label={t('physio.patients.first_name')} error={errors.addForm_firstName}>
                  <Input
                    id="ap-first"
                    value={form.addForm_firstName}
                    onChange={(event) => setForm({ ...form, addForm_firstName: event.target.value })}
                  />
                </Field>
                <Field id="ap-middle" label={t('physio.patients.middle_name')}>
                  <Input
                    id="ap-middle"
                    value={form.addForm_middleName}
                    onChange={(event) => setForm({ ...form, addForm_middleName: event.target.value })}
                  />
                </Field>
                <Field id="ap-last" label={t('physio.patients.last_name')} error={errors.addForm_lastName}>
                  <Input
                    id="ap-last"
                    value={form.addForm_lastName}
                    onChange={(event) => setForm({ ...form, addForm_lastName: event.target.value })}
                  />
                </Field>
                <Field id="ap-dob" label={t('physio.patients.date_of_birth')}>
                  <DatePicker id="ap-dob" value={form.addForm_dob} onChange={(value) => setForm({ ...form, addForm_dob: value })} />
                </Field>
                <Field id="ap-gender" label={t('physio.patients.gender')}>
                  <Select
                    id="ap-gender"
                    value={form.addForm_gender}
                    onChange={(event) => setForm({ ...form, addForm_gender: event.target.value })}
                  >
                    <option value="">{t('physio.patients.select')}</option>
                    <option value="male">{t('physio.patients.male')}</option>
                    <option value="female">{t('physio.patients.female')}</option>
                  </Select>
                </Field>
                <Field id="ap-practice" label={t('physio.patients.practice_setting')} error={errors.addForm_isClinicPatient} full>
                  <div className="flex flex-wrap items-center gap-4">
                    <label className="flex items-center gap-2">
                      <Checkbox
                        checked={form.addForm_isClinicPatient}
                        onCheckedChange={(checked) => setForm({ ...form, addForm_isClinicPatient: checked })}
                      />{t('physio.patients.clinic')}</label>
                    <label className="flex items-center gap-2">
                      <Checkbox
                        checked={form.addForm_isPrivatePatient}
                        onCheckedChange={(checked) => setForm({ ...form, addForm_isPrivatePatient: checked })}
                      />{t('physio.patients.private')}</label>
                  </div>
                  <FormFieldError field="addForm_isClinicPatient" error={errors.addForm_isClinicPatient} />
                </Field>
                <Field id="ap-guardian-toggle" label={t('physio.patients.guardian')} full>
                  <label className="flex items-center gap-2">
                    <Checkbox
                      checked={form.addForm_hasGuardian}
                      onCheckedChange={(checked) => setForm({ ...form, addForm_hasGuardian: checked })}
                    />{t('physio.patients.include_guardian_details')}</label>
                </Field>
                {form.addForm_hasGuardian ? (
                  <>
                    <Field id="ap-g-first" label={t('physio.patients.guardian_first_name')} error={errors.addForm_guardianFirstName}>
                      <Input
                        id="ap-g-first"
                        value={form.addForm_guardianFirstName}
                        onChange={(event) => setForm({ ...form, addForm_guardianFirstName: event.target.value })}
                      />
                    </Field>
                    <Field id="ap-g-last" label={t('physio.patients.guardian_last_name')} error={errors.addForm_guardianLastName}>
                      <Input
                        id="ap-g-last"
                        value={form.addForm_guardianLastName}
                        onChange={(event) => setForm({ ...form, addForm_guardianLastName: event.target.value })}
                      />
                    </Field>
                    <Field id="ap-g-phone" label={t('physio.patients.guardian_phone')} error={errors.addForm_guardianPhone}>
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
                    <Field id="ap-g-rel" label={t('physio.patients.relationship')} error={errors.addForm_guardianRelationship}>
                      <Select
                        id="ap-g-rel"
                        value={form.addForm_guardianRelationship}
                        onChange={(event) => setForm({ ...form, addForm_guardianRelationship: event.target.value })}
                      >
                        <option value="">{t('physio.patients.select')}</option>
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
                <p>{t('physio.patients.matching_records')}</p>
                <List label={t('physio.patients.matching_records')}>
                  {hits.map((hit) => (
                    <ListRow
                      key={hit.encrypted_user_id}
                      leading={<Avatar fallback={hit.initials} alt="" />}
                      title={hit.full_name}
                      meta={[hit.phone, hit.email].filter(Boolean).join(' · ')}
                      trailing={hit.already_mine ? (
                        <span>{t('physio.patients.already_on_your_list')}</span>
                      ) : (
                        <Button
                          variant="primary"
                          size="sm"
                          type="button"
                          onClick={() => create.mutate({ path: '/physio/patients/link', userId: hit.encrypted_user_id })}
                        >{t('physio.patients.add_to_my_list')}</Button>
                      )}
                    />
                  ))}
                </List>
                <Button variant="secondary" type="button" onClick={() => setSearchState('notfound')}>{t('physio.patients.none_of_these_create_new')}</Button>
              </Stack>
            ) : null}

            {searchState === 'toomany' ? <Alert tone="warning">{t('physio.patients.too_many_matches_add_another_detail_and')}</Alert> : null}
            {searchState === 'notfound' ? <Alert tone="neutral">{t('physio.patients.no_matching_record_you_can_create_a_new')}</Alert> : null}

            <div className="flex flex-wrap items-center justify-end gap-2">
              {searchState === 'idle' || searchState === 'toomany' ? (
                <Button variant="primary" type="button" disabled={busy} onClick={() => search.mutate()} busy={search.isPending} busyLabel={t('physio.patients.searching')}>{t('physio.patients.search')}</Button>
              ) : (
                <Button
                  variant="secondary"
                  type="button"
                  disabled={busy}
                  onClick={() => {
                    setSearchState('idle');
                    setHits([]);
                  }}
                >{t('physio.patients.search_again')}</Button>
              )}
              {searchState === 'notfound' ? (
                <Button
                  variant="primary"
                  type="button"
                  disabled={busy}
                  onClick={() => create.mutate({ path: '/physio/patients' })}
                  busy={create.isPending}
                  busyLabel={t('physio.patients.creating')}
                >{t('physio.patients.create_new_patient')}</Button>
              ) : null}
            </div>
          </Stack>
        </fieldset>
      </FormModal>
    </Page>
  );
}
