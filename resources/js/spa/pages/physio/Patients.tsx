import { GuardianConfirm } from '@/components/common/GuardianConfirm';
import { useMemo, useState } from 'react';
import { useReadOnly } from '@/components/common/readOnly';
import { CheckIcon, ChevronDownIcon, ClockIcon, PinIcon, PinSolidIcon, PlusIcon, UsersIcon, XIcon } from '@/components/common/icons';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { Field } from '@/components/common/Field';
import { FilterSelect, type FilterOption } from '@/components/common/FilterSelect';
import { Input } from '@/components/common/Input';
import { PhoneCountryInput } from '@/components/common/PhoneCountryInput';
import { FilterBar } from '@/components/common/FilterBar';
import { FormSection } from '@/components/common/FormSection';
import { IdentityCell } from '@/components/common/IdentityCell';
import { Select } from '@/components/common/Select';
import { FormModal } from '@/components/common/modal/FormModal';
import { Alert } from '@/components/common/Alert';
import { Avatar } from '@/components/common/Avatar';
import { Badge, type BadgeTone } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { EmptyState } from '@/components/common/EmptyState';
import { Grid, Stack } from '@/components/common/layout/layout';
import { List, ListRow } from '@/components/common/List';
import { Page } from '@/components/common/layout/Page';
import { Separator } from '@/components/common/Separator';
import { Switch } from '@/components/common/Switch';
import { ToggleChip } from '@/components/common/ToggleChip';
import { Text } from '@/components/common/Text';
import {
  useCreatePatient,
  useLinkPatient,
  usePhysioPatients,
  useRecentPatients,
  useReorderPinnedPatients,
  useSearchPatients,
  useTogglePatientPin,
  type AddPatientFields,
  type PatientRow,
  type PatientSearchHit,
} from '@/lib/api/physio/patients';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { formatNumber } from '../../lib/format';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { DatePicker } from '@/components/common/DatePicker';
import { t } from '@/lib/i18n/t';
import { Ltr } from '@/components/common/Ltr';
import { Popover } from '@/components/common/Popover';

const blankForm = (): AddPatientFields => ({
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

/** Plain filter options; the "Case:" style prefix is the select's `valuePrefix`. */
function plainOptions(options: [string, string][]): FilterOption[] {
  return options.map(([value, label]) => ({ value, label }));
}

/** Stored value sent to the API (English) and the label key shown. */
const RELATIONSHIPS: [string, string][] = [
  ['mother', 'relationship_mother'],
  ['father', 'relationship_father'],
  ['son', 'relationship_son'],
  ['daughter', 'relationship_daughter'],
  ['legal guardian', 'relationship_legal_guardian'],
  ['grandparent', 'relationship_grandparent'],
  ['sibling', 'relationship_sibling'],
  ['other', 'relationship_other'],
];

function portalTone(variant: string): BadgeTone {
  if (variant === 'active') {
    return 'success';
  }
  if (variant === 'not_activated') {
    return 'outline';
  }
  if (variant === 'inactive') {
    return 'warning';
  }
  return 'neutral';
}

const profileUrl = (patientId: string) => `/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(patientId)}`;

export function PhysioPatientsPage() {
  const readOnly = useReadOnly();
  usePageMeta({ title: t('physio.patients.patients'), breadcrumbs: [{ url: null, label: t('physio.patients.patients') }] });
  const navigate = useNavigate();
  const [params, setParams] = useSearchParams();
  const applied = {
    q: params.get('q') ?? '',
    case: params.get('case') ?? 'all',
    account: params.get('account') ?? 'all',
    practice: params.get('practice') ?? 'all',
  };
  const [cursor, setCursor] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [searchState, setSearchState] = useState<'idle' | 'results' | 'toomany' | 'notfound'>('idle');
  const [hits, setHits] = useState<PatientSearchHit[]>([]);

  const recent = useRecentPatients();
  const list = usePhysioPatients({ ...applied, q: applied.q.trim() === '*' ? '' : applied.q.trim() }, cursor);
  const pin = useTogglePatientPin();
  const reorder = useReorderPinnedPatients();
  const search = useSearchPatients();
  const link = useLinkPatient();
  const openCreated = (added: { data: { id: string } }) => navigate(`/physio-dashboard/patients/profile?patient_id=${encodeURIComponent(added.data.id)}`);
  const modal = useFormModal(useCreatePatient(), { empty: blankForm, variables: (fields) => fields, onSaved: openCreated });
  const form = modal.fields;
  const setForm = (next: AddPatientFields) => modal.set(next);
  const errors = { ...search.fieldErrors, ...link.fieldErrors, ...modal.errors };

  // A create refused over the phone (already registered) sends the dialog back to the lookup, as the old page did.
  const createPhoneError = modal.errors.addForm_phone;
  const [seenPhoneError, setSeenPhoneError] = useState<string | undefined>(undefined);
  if (createPhoneError !== seenPhoneError) {
    setSeenPhoneError(createPhoneError);
    if (createPhoneError) {
      setSearchState('idle');
      setHits([]);
    }
  }

  const loadFailed = list.isError && list.data === undefined;
  const { pinned, ordered } = useMemo(() => {
    const rows = list.data?.rows ?? [];
    const pinnedRows = list.data?.pin_sort ? rows.filter((row) => row.is_pinned) : [];
    const rest = list.data?.pin_sort ? rows.filter((row) => !row.is_pinned) : rows;
    return { pinned: pinnedRows, ordered: [...pinnedRows, ...rest] };
  }, [list.data]);
  const filtersActive = applied.q.trim().length >= 2 || applied.case !== 'all' || applied.account !== 'all' || applied.practice !== 'all';
  const moreCount = (applied.case !== 'all' ? 1 : 0) + (applied.account !== 'all' ? 1 : 0) + (applied.practice !== 'all' ? 1 : 0);
  const caseOptions: [string, string][] = [
    ['all', t('physio.patients.all')],
    ['open', t('physio.patients.open')],
    ['closed', t('physio.patients.closed')],
  ];
  const portalOptions: [string, string][] = [
    ['all', t('physio.patients.all')],
    ['active', t('physio.patients.active')],
    ['not_activated', t('physio.patients.not_activated')],
  ];
  const practiceOptions: [string, string][] = [
    ['all', t('physio.patients.all')],
    ['clinic', t('physio.patients.clinic')],
    ['private', t('physio.patients.private')],
    ['both', t('physio.patients.both')],
  ];
  const pinLimit = list.data?.stats.pin_limit ?? 10;
  const pinnedCount = list.data?.stats.pinned_count ?? 0;
  const caseload = list.data?.stats.caseload ?? 0;
  const openCases = list.data?.stats.open_cases ?? 0;
  const closedCases = list.data?.stats.closed_cases ?? 0;

  const openAddPatient = () => {
    search.reset();
    link.reset();
    setSearchState('idle');
    setHits([]);
    modal.openWith();
  };

  const runSearch = () => search.mutate(form, {
    onSuccess: (result) => {
      setSearchState(result.state);
      setHits(result.results ?? []);
    },
  });

  const linkHit = (userId: string) => link.mutate({ userId, fields: form }, {
    onSuccess: (added) => {
      modal.close();
      openCreated(added);
    },
  });

  const busy = search.isPending || modal.pending || link.isPending;
  const offset = (page - 1) * (list.data?.meta.per_page ?? 20);

  // Every filter applies at once, in the address; a new filter starts again at page one.
  function update(patch: Partial<typeof applied>) {
    const merged = { ...applied, ...patch };
    const next = new URLSearchParams();
    if (merged.q.trim() !== '') next.set('q', merged.q);
    if (merged.case !== 'all') next.set('case', merged.case);
    if (merged.account !== 'all') next.set('account', merged.account);
    if (merged.practice !== 'all') next.set('practice', merged.practice);
    setCursor(null);
    setPage(1);
    setParams(next);
  }

  function clear() {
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
    const pinLabel = t(row.is_pinned ? 'physio.patients.unpin_name' : 'physio.patients.pin_name', { name: row.name });
    return (
      <Button writes
        variant="ghost"
        size="sm"
        iconOnly
        type="button"
        disabled={pinDisabled || pin.isPending}
        title={pinDisabled ? t('physio.patients.maximum_10_pinned_patients') : pinLabel}
        aria-label={pinLabel}
        aria-pressed={row.is_pinned}
        icon={row.is_pinned ? <PinSolidIcon aria-hidden="true" /> : <PinIcon aria-hidden="true" />}
        onClick={(event) => {
          event.stopPropagation();
          pin.mutate(row);
        }}
      >{pinLabel}</Button>
    );
  }

  const columns: DataTableColumn<PatientRow>[] = [
    {
      key: 'nb',
      header: t('physio.patients.nb'),
      tone: 'muted',
      render: (row) => {
        const index = ordered.findIndex((item) => item.id === row.id);
        return offset + index + 1;
      },
    },
    {
      key: 'name',
      header: t('physio.patients.name'),
      render: (row) => (
        <IdentityCell name={row.name} initials={row.initials} tone="primary" />
      ),
    },
    { key: 'phone', header: t('physio.patients.phone'), render: (row) => (row.phone ? <Ltr>{row.phone}</Ltr> : row.phone) },
    {
      key: 'email',
      header: t('physio.patients.email'),
      hideBelow: 'xl',
      render: (row) => (row.email ? <Ltr>{row.email}</Ltr> : '—'),
    },
    {
      key: 'portal',
      header: t('physio.patients.portal'),
      render: (row) => <Badge tone={portalTone(row.portal_variant)}>{row.portal_variant === 'active' ? t('physio.patients.active') : t('physio.patients.not_activated')}</Badge>,
    },
    {
      key: 'case',
      header: t('physio.patients.case'),
      render: (row) => <Badge tone={row.has_open_case ? 'info' : 'neutral'}>{row.has_open_case ? t('physio.patients.open') : t('physio.patients.closed')}</Badge>,
    },
    {
      key: 'pin',
      header: <span className="sr-only">{t('physio.patients.pin')}</span>,
      align: 'end',
      render: (row) => pinButton(row),
    },
  ];

  const activeFilters = [
    ...(applied.q.trim().length >= 2 ? [{ key: 'search', label: `${t('physio.patients.search_label')}: ${applied.q.trim()}`, clear: () => update({ q: '' }) }] : []),
    ...(applied.case !== 'all' ? [{ key: 'case', label: `${t('physio.patients.filter_case_prefix')}: ${caseOptions.find(([value]) => value === applied.case)?.[1] ?? applied.case}`, clear: () => update({ case: 'all' }) }] : []),
    ...(applied.account !== 'all' ? [{ key: 'portal', label: `${t('physio.patients.filter_portal_prefix')}: ${portalOptions.find(([value]) => value === applied.account)?.[1] ?? applied.account}`, clear: () => update({ account: 'all' }) }] : []),
    ...(applied.practice !== 'all' ? [{ key: 'practice', label: `${t('physio.patients.filter_practice_prefix')}: ${practiceOptions.find(([value]) => value === applied.practice)?.[1] ?? applied.practice}`, clear: () => update({ practice: 'all' }) }] : []),
  ];
  const activeFilterLabels = activeFilters.map(({ label }) => label);
  const noResults = !list.isPending && (list.data?.total ?? 0) === 0;
  const empty = (
    <EmptyState
      size="compact"
      icon={UsersIcon}
      title={filtersActive ? t('physio.patients.no_patients_match_the_current_filters') : t('physio.patients.no_patients_yet')}
      description={filtersActive
        ? t('physio.patients.no_patients_for_filters', { filters: activeFilterLabels.join(', ') })
        : t('physio.patients.click_add_patient_to_register_your_first_patient')}
      action={filtersActive && noResults ? <Button touch variant="secondary" onClick={clear}>{t('physio.patients.clear_filters')}</Button> : undefined}
    />
  );

  const countCards = [
    { key: 'all', label: t('physio.patients.count_total'), value: caseload },
    { key: 'open', label: t('physio.patients.count_open_label'), value: openCases },
    { key: 'closed', label: t('physio.patients.count_closed_label'), value: closedCases },
  ] as const;

  return (
    <Page>
      <Stack gap="3">
        <div className="flex min-w-0 flex-wrap items-center justify-between gap-3">
          <h1 className="text-xl font-semibold tracking-tight">{t('physio.patients.patients')}</h1>
          <Button writes
            variant="primary"
            touch
            type="button"
            icon={<PlusIcon aria-hidden="true" />}
            onClick={openAddPatient}
          >{t('physio.patients.add_patient')}</Button>
        </div>

        <div className="grid grid-cols-3 gap-2" role="group" aria-label={t('physio.patients.caseload_summary')} aria-busy={list.isPending || undefined}>
          {countCards.map((card) => {
            const selected = applied.case === card.key;
            return (
              <button
                key={card.key}
                type="button"
                aria-label={`${list.data === undefined ? '' : formatNumber(card.value)} ${card.label}`.trim()}
                aria-pressed={selected}
                onClick={() => update({ case: selected && card.key !== 'all' ? 'all' : card.key })}
                className={`relative flex min-h-14 min-w-0 items-center justify-between gap-2 rounded-lg border px-3 py-2 text-start focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring ${selected ? 'border-primary bg-primary/10 text-foreground' : 'border-border bg-card hover:bg-accent/50'}`}
              >
                <span className="flex min-w-0 flex-col">
                  <span className="text-lg font-semibold leading-tight tabular-nums">{list.data === undefined ? '—' : formatNumber(card.value)}</span>
                  <span className="truncate text-xs text-muted-foreground">{card.label}</span>
                </span>
                {selected ? <CheckIcon aria-hidden="true" className="size-4 shrink-0 text-primary" /> : null}
              </button>
            );
          })}
        </div>

      <FilterBar
        search={{ value: applied.q, onChange: (q) => update({ q }), placeholder: t('physio.patients.name_phone_or_email'), debounceMs: 300 }}
        filters={(
          <>
            <FilterSelect
              compact
              touch
              label={t('physio.patients.case_status')}
              value={applied.case}
              defaultValue="all"
              onChange={(caseStatus) => update({ case: caseStatus })}
              valuePrefix={t('physio.patients.filter_case_prefix')}
              options={plainOptions(caseOptions)}
            />
            <FilterSelect
              compact
              touch
              label={t('physio.patients.portal_status')}
              value={applied.account}
              defaultValue="all"
              onChange={(account) => update({ account })}
              valuePrefix={t('physio.patients.filter_portal_prefix')}
              options={plainOptions(portalOptions)}
            />
            <FilterSelect
              compact
              touch
              label={t('physio.patients.practice_type')}
              value={applied.practice}
              defaultValue="all"
              onChange={(practice) => update({ practice })}
              valuePrefix={t('physio.patients.filter_practice_prefix')}
              options={plainOptions(practiceOptions)}
            />
          </>
        )}
        collapseOnMobile
        touch
        moreCount={moreCount}
        active={filtersActive && !noResults}
        activeCount={moreCount + (applied.q.trim().length >= 2 ? 1 : 0)}
        clearLabel={t('physio.patients.clear_filters')}
        onClear={clear}
        busy={list.isFetching}
        actions={(recent.data ?? []).length > 0 ? (
          <Popover
            label={t('physio.patients.recently_opened')}
            width="md"
            trigger={<Button touch variant="secondary" icon={<><ClockIcon aria-hidden="true" /><ChevronDownIcon aria-hidden="true" /></>}>{t('physio.patients.recently_opened')}</Button>}
          >
            <div className="grid gap-1">
              {(recent.data ?? []).map((patient) => (
                <ButtonLink key={patient.id} to={profileUrl(patient.id)} variant="ghost" size="md">
                  {patient.file_no ? `${patient.name} · ${patient.file_no}` : patient.name}
                </ButtonLink>
              ))}
            </div>
          </Popover>
        ) : undefined}
      />

      {activeFilterLabels.length > 0 ? (
        <div className="flex min-w-0 flex-wrap items-center gap-2" role="group" aria-label={t('physio.patients.active_filters')}>
          {activeFilters.map(({ key, label, clear: clearOne }) => (
            <span key={key} className="inline-flex max-w-full items-center gap-1 rounded-full border border-border bg-muted/60 ps-3 pe-1 py-1 text-xs">
              <span className="truncate">{label}</span>
              <Button
                variant="ghost"
                size="md"
                iconOnly
                hitArea="md"
                aria-label={t('physio.patients.remove_filter', { filter: label })}
                onClick={clearOne}
                icon={<XIcon aria-hidden="true" />}
              >{t('physio.patients.remove_filter', { filter: label })}</Button>
            </span>
          ))}
        </div>
      ) : null}

      <DataTable
        columns={columns}
        headerTone="muted"
        rows={ordered}
        loading={list.isPending}
        refetching={list.isFetching && !list.isPending}
        error={loadFailed}
        onRetry={() => void list.refetch()}
        empty={empty}
        rowKey={(row) => row.id}
        onRowClick={(row) => openProfile(row.id)}
        emphasized={(row) => row.is_pinned}
        mobile={(row) => (
          <ListRow
            leading={<Avatar fallback={row.initials} alt="" tone="primary" />}
            title={row.name}
            meta={row.phone ? <Ltr>{row.phone}</Ltr> : row.phone}
            actions={pinButton(row)}
            onClick={() => openProfile(row.id)}
          />
        )}
        pagination={list.data ? {
          mode: 'cursor',
          currentPage: page,
          perPage: list.data.meta.per_page ?? 20,
          total: list.data.total,
          hasPrev: Boolean(list.data.meta.prev_cursor),
          hasMore: list.data.meta.has_more ?? false,
          label: t('physio.patients.patients_3'),
          onNext: () => {
            if (!list.data?.meta.next_cursor) return;
            setCursor(list.data.meta.next_cursor);
            setPage((current) => current + 1);
          },
          onPrev: () => {
            if (!list.data?.meta.prev_cursor) return;
            setCursor(list.data.meta.prev_cursor);
            setPage((current) => Math.max(1, current - 1));
          },
        } : undefined}
        rowProps={(row) => {
          const draggable = !readOnly && list.data?.pin_sort === true && row.is_pinned;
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
      </Stack>

      <FormModal
        title={t('physio.patients.add_patient')}
        titleHelp={t('physio.patients.add_patient_help')}
        dialogId="ap"
        size="lg"
        open={modal.open}
        locked={busy}
        onClose={() => { if (!busy) modal.close(); }}
        footerCancel
        footer={(
          <>
            {searchState === 'idle' || searchState === 'toomany' ? (
              <Button variant="primary" type="button" disabled={busy} onClick={runSearch} busy={search.isPending} busyLabel={t('physio.patients.searching')}>{t('physio.patients.search')}</Button>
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
            {searchState !== 'notfound' ? (
              <Button writes
                variant="secondary"
                type="button"
                disabled={busy}
                onClick={modal.submit}
                busy={modal.pending}
                busyLabel={t('physio.patients.creating')}
              >{t('physio.patients.create_patient')}</Button>
            ) : (
              <Button writes
                variant="primary"
                type="button"
                disabled={busy}
                onClick={modal.submit}
                busy={modal.pending}
                busyLabel={t('physio.patients.creating')}
              >{t('physio.patients.create_new_patient')}</Button>
            )}
          </>
        )}
      >
        <Stack gap="2">
          <Text tone="muted">{t('physio.patients.add_patient_lookup_hint')}</Text>
          <Text tone="muted" size="label">{t('physio.patients.required_note')}</Text>
        </Stack>
        <fieldset disabled={busy}>
          <Stack gap="4">
            {errors.patient ? <Alert tone="danger">{errors.patient}</Alert> : null}
            {errors.addForm_phone ? <Alert tone="danger">{errors.addForm_phone}</Alert> : null}
            <Grid>
              <Field id="ap-phone" label={t('physio.patients.phone')} error={errors.addForm_phone} required={!form.addForm_hasGuardian}>
                <PhoneCountryInput
                  id="ap-phone"
                  ltr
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
                  placeholder={t('physio.patients.email_placeholder')}
                  id="ap-email"
                  dir="ltr"
                  value={form.addForm_email}
                  onChange={(event) => setForm({ ...form, addForm_email: event.target.value })}
                />
              </Field>
              <Field id="ap-first" label={t('physio.patients.first_name')} error={errors.addForm_firstName} required>
                <Input
                  id="ap-first"
                  placeholder={t('physio.patients.first_name_placeholder')}
                  value={form.addForm_firstName}
                  onChange={(event) => setForm({ ...form, addForm_firstName: event.target.value })}
                />
              </Field>
              <Field id="ap-last" label={t('physio.patients.last_name')} error={errors.addForm_lastName} required>
                <Input
                  id="ap-last"
                  placeholder={t('physio.patients.last_name_placeholder')}
                  value={form.addForm_lastName}
                  onChange={(event) => setForm({ ...form, addForm_lastName: event.target.value })}
                />
              </Field>
              <Field id="ap-middle" label={t('physio.patients.middle_name')}>
                <Input
                  id="ap-middle"
                  placeholder={t('physio.patients.middle_name_placeholder')}
                  value={form.addForm_middleName}
                  onChange={(event) => setForm({ ...form, addForm_middleName: event.target.value })}
                />
              </Field>
              <Field id="ap-dob" label={t('physio.patients.date_of_birth')}>
                <DatePicker id="ap-dob" captionLayout="dropdown" value={form.addForm_dob} onChange={(value) => setForm({ ...form, addForm_dob: value })} />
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
              <Field id="ap-practice" label={t('physio.patients.practice_setting')} hint={t('physio.patients.practice_setting_hint')} error={errors.addForm_isClinicPatient}>
                <div className="flex flex-wrap items-center gap-2">
                  <ToggleChip
                    pressed={form.addForm_isClinicPatient}
                    onPressedChange={(pressed) => setForm({ ...form, addForm_isClinicPatient: pressed })}
                  >{t('physio.patients.clinic')}</ToggleChip>
                  <ToggleChip
                    pressed={form.addForm_isPrivatePatient}
                    onPressedChange={(pressed) => setForm({ ...form, addForm_isPrivatePatient: pressed })}
                  >{t('physio.patients.private')}</ToggleChip>
                </div>
              </Field>
            </Grid>

            <Separator />
            <Switch
              id="ap-has-guardian"
              label={t('physio.patients.patient_has_guardian')}
              checked={form.addForm_hasGuardian}
              onChange={(checked) => setForm({ ...form, addForm_hasGuardian: checked })}
            />

            {form.addForm_hasGuardian ? (
              <FormSection title={t('physio.patients.guardian')} columns={2}>
                <Field id="ap-g-first" label={t('physio.patients.guardian_first_name')} error={errors.addForm_guardianFirstName} required>
                  <Input
                    id="ap-g-first"
                    placeholder={t('physio.patients.guardian_first_name_placeholder')}
                    value={form.addForm_guardianFirstName}
                    onChange={(event) => setForm({ ...form, addForm_guardianFirstName: event.target.value })}
                  />
                </Field>
                <Field id="ap-g-last" label={t('physio.patients.guardian_last_name')} error={errors.addForm_guardianLastName} required>
                  <Input
                    id="ap-g-last"
                    placeholder={t('physio.patients.guardian_last_name_placeholder')}
                    value={form.addForm_guardianLastName}
                    onChange={(event) => setForm({ ...form, addForm_guardianLastName: event.target.value })}
                  />
                </Field>
                <Field id="ap-g-phone" label={t('physio.patients.guardian_phone')} error={errors.addForm_guardianPhone} required>
                  <PhoneCountryInput
                    id="ap-g-phone"
                    ltr
                    options={list.data?.phone_countries ?? []}
                    value={form.addForm_guardianPhone}
                    blurSync
                    errorKey="addForm_guardianPhone"
                    error={errors.addForm_guardianPhone}
                    onChange={(phone) => setForm({ ...form, addForm_guardianPhone: phone })}
                  />
                </Field>
                <Field id="ap-g-rel" label={t('physio.patients.relationship')} error={errors.addForm_guardianRelationship} required>
                  <Select
                    id="ap-g-rel"
                    value={form.addForm_guardianRelationship}
                    onChange={(event) => setForm({ ...form, addForm_guardianRelationship: event.target.value })}
                  >
                    <option value="">{t('physio.patients.select')}</option>
                    {RELATIONSHIPS.map(([value, key]) => (
                      <option key={value} value={value}>{t(`physio.patients.${key}`)}</option>
                    ))}
                  </Select>
                </Field>
                {errors.addForm_guardianConfirmed || form.addForm_guardianConfirmed ? (
                  <GuardianConfirm error={errors.addForm_guardianConfirmed} checked={form.addForm_guardianConfirmed === true} label={t('physio.guardians.confirm')} onChange={(confirmed) => setForm({ ...form, addForm_guardianConfirmed: confirmed })} />
                ) : null}
              </FormSection>
            ) : null}

            {searchState === 'results' ? (
              <FormSection title={t('physio.patients.matching_records')}>
                <List label={t('physio.patients.matching_records')}>
                  {hits.map((hit) => (
                    <ListRow
                      key={hit.encrypted_user_id}
                      leading={<Avatar fallback={hit.initials} alt="" tone="primary" />}
                      title={hit.full_name}
                      meta={hit.phone || hit.email ? [hit.phone, hit.email].filter(Boolean).map((value, index) => (
                        <span key={index}>{index > 0 ? ' · ' : null}<Ltr>{value}</Ltr></span>
                      )) : ''}
                      trailing={hit.already_mine ? (
                        <Text as="span">{t('physio.patients.already_on_your_list')}</Text>
                      ) : (
                        <Button writes
                          variant="primary"
                          size="sm"
                          type="button"
                          onClick={() => linkHit(hit.encrypted_user_id)}
                        >{t('physio.patients.add_to_my_list')}</Button>
                      )}
                    />
                  ))}
                </List>
                <Button variant="secondary" type="button" onClick={() => setSearchState('notfound')}>{t('physio.patients.none_of_these_create_new')}</Button>
              </FormSection>
            ) : null}

            {searchState === 'toomany' ? <Alert tone="warning">{t('physio.patients.too_many_matches_add_another_detail_and')}</Alert> : null}
            {searchState === 'notfound' ? <Alert tone="neutral">{t('physio.patients.no_matching_record_you_can_create_a_new')}</Alert> : null}
          </Stack>
        </fieldset>
      </FormModal>
    </Page>
  );
}
