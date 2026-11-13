import { useMemo, useState } from 'react';
import { Badge } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { Checkbox } from '@/components/common/Checkbox';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DropdownMenu, DropdownMenuLinkItem } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { FilterSelect } from '@/components/common/FilterSelect';
import {
  BanIcon,
  CircleCheckIcon,
  EllipsisVerticalIcon,
  EyeIcon,
  Icon,
  LayoutGridIcon,
  ListIcon,
  PinIcon,
  PinSolidIcon,
  PlusIcon,
  SquarePenIcon,
  TableIcon,
} from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { FilterBar } from '@/components/common/FilterBar';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { SummaryStrip } from '@/components/common/SummaryStrip';
import { MediaCard } from '@/components/common/MediaCard';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Text } from '@/components/common/Text';
import { Tooltip } from '@/components/common/Tooltip';
import { useAdminExerciseOptions, useAdminExercises, type AdminExerciseCard } from '@/lib/api/admin/exercises';
import {
  usePhysioExercises,
  usePreviewPhysioExercisesActive,
  useSetMatchingPhysioExercisesActive,
  useSetPhysioExercisesActive,
  useTogglePhysioExercisePin,
  type PhysioExerciseCard,
} from '@/lib/api/physio/exercises';
import { useFetchExercise, type ExerciseOption, type ExercisePanel } from '@/lib/api/shared/exercises';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { toast } from '@/lib/toast/toast';
import {
  ExerciseFormFields,
  adminFormTarget,
  blankExerciseForm,
  exerciseFormTarget,
  exerciseFormValues,
  physioFormTarget,
  useCreateExercise,
  useUpdateExercise,
  type ExerciseFormTarget,
  type ExerciseFormValues,
} from './ExerciseFormFields';
import { ExerciseCoverPlaceholder } from '@/components/common/ExerciseCoverPlaceholder';
import { HoverPlayCover } from '@/components/common/HoverPlayCover';

type Row = AdminExerciseCard | PhysioExerciseCard;

const MAX_PINS = 15;

const NO_CHOICES = { body_areas: [], target_muscles: [], difficulties: [], legacy: {}, not_specified: 'Not specified' };
const NO_OPTIONS = { therapists: [], body_areas: [], difficulties: [], target_muscles: [], not_specified: 'Not specified' };

/** The physio fields of a row: the therapist's own rights on it (null on the admin page). */
const physioRow = (row: Row): PhysioExerciseCard | null => ('can_pin' in row ? row : null);

const labelOf = (options: ExerciseOption[], value: string): string => options.find((option) => option.value === value)?.label || value;

function activeTitle(row: PhysioExerciseCard): string {
  if (row.is_default) {
    return row.is_active ? t('physio.exercises.hide_default_title') : t('physio.exercises.show_default_title');
  }
  return row.is_active ? t('physio.exercises.mark_inactive_title') : t('physio.exercises.mark_active_title');
}

/**
 * The exercise library of the admin (every exercise, stats, library type, owner) and the physio panel (the
 * therapist's own exercises plus the default library: source filter, pins, visibility, grid or table, bulk changes).
 */
export function ExercisesPage({ panel }: { panel: ExercisePanel }) {
  const admin = panel === 'admin';
  const defaultStatus = admin ? 'all' : 'active';
  usePageMeta({
    title: admin ? t('admin.exercises.exercises') : t('physio.exercises.exercises'),
    breadcrumbs: [{ url: null, label: admin ? t('admin.exercises.exercises') : t('physio.exercises.exercises') }],
  });

  const [search, setSearch] = useState('');
  const [debounced] = useDebouncedValue(search);
  const [library, setLibrary] = useState('all');
  const [bodyArea, setBodyArea] = useState('');
  const [muscle, setMuscle] = useState('');
  const [difficulty, setDifficulty] = useState('');
  const [status, setStatus] = useState(defaultStatus);
  const [sort, setSort] = useState('name');
  const [view, setView] = useState<'grid' | 'table'>('grid');
  const [selected, setSelected] = useState<string[]>([]);
  const [bulkActive, setBulkActive] = useState<boolean | null>(null);
  const selecting = selected.length > 0;
  const [loadingEdit, setLoadingEdit] = useState<string | null>(null);

  const adminList = useAdminExercises({ search: debounced, bodyArea, difficulty, activeStatus: status, defaultFilter: library }, admin);
  const physioList = usePhysioExercises({
    q: debounced,
    library_source: library,
    body_area: bodyArea,
    target_muscle: muscle,
    difficulty,
    active_status: status,
    sort,
  }, !admin);
  const list = admin ? adminList : physioList;
  const adminOptions = useAdminExerciseOptions(admin);

  // The first page carries the stats, catalog and pin count; the last carries the running total.
  const pages = list.data?.pages;
  const tail = pages?.[pages.length - 1];
  const rows = useMemo<Row[]>(() => {
    const seen = new Set<string>();
    return (pages ?? []).flatMap((loaded) => loaded.data as Row[]).filter((row) => !seen.has(row.id) && seen.add(row.id));
  }, [pages]);

  const adminStats = adminList.data?.pages[0]?.stats;
  const physioStats = physioList.data?.pages[0]?.stats;
  const catalog = physioList.data?.pages[0]?.catalog ?? NO_CHOICES;
  const choices = (admin ? adminList.data?.pages[0]?.filterOptions : physioList.data?.pages[0]?.catalog) ?? NO_CHOICES;
  const grouped = physioList.data?.pages[0]?.filterOptions?.target_muscles_by_body_area?.[bodyArea];
  const muscles = useMemo(
    () => (bodyArea && grouped ? choices.target_muscles.filter((option) => grouped.includes(option.value)) : choices.target_muscles),
    [bodyArea, grouped, choices.target_muscles],
  );
  const libraryTotal = (admin ? adminStats?.total : physioStats?.total) ?? 0;
  const pinsAtLimit = (physioList.data?.pages[0]?.pinned_count ?? 0) >= MAX_PINS;
  const filtered = debounced !== '' || bodyArea !== '' || muscle !== '' || difficulty !== '' || status !== defaultStatus || sort !== 'name' || library !== 'all';

  const clearFilters = () => {
    setSearch('');
    setLibrary('all');
    setBodyArea('');
    setMuscle('');
    setDifficulty('');
    setStatus(defaultStatus);
    setSort('name');
  };

  const create = useFormModal<ExerciseFormValues, ExerciseFormValues, unknown, ExerciseFormTarget>(useCreateExercise(panel), {
    empty: () => blankExerciseForm(),
    variables: (values) => values,
  });
  const edit = useFormModal<ExerciseFormValues, { id: string; values: ExerciseFormValues }, unknown, ExerciseFormTarget>(useUpdateExercise(panel), {
    empty: () => blankExerciseForm(),
    variables: (values, target) => ({ id: target?.id ?? '', values }),
  });
  const openCreate = () => {
    const target = admin ? adminFormTarget(null, adminOptions.data ?? NO_OPTIONS) : physioFormTarget(null, catalog);
    create.openWith(blankExerciseForm(target.notSpecified), target);
  };

  const fetchExercise = useFetchExercise(panel);
  const openEdit = (id: string) => {
    setLoadingEdit(id);
    void fetchExercise(id)
      .then((detail) => edit.openWith(exerciseFormValues(detail.edit), exerciseFormTarget(id, detail)))
      .catch(() => toast({ title: t('kit.request_failed.load'), status: 'danger' }))
      .finally(() => setLoadingEdit(null));
  };

  const pin = useTogglePhysioExercisePin();
  const active = useSetPhysioExercisesActive();
  const bulkPreview = usePreviewPhysioExercisesActive();
  const bulkApply = useSetMatchingPhysioExercisesActive();
  const match = { q: debounced, library_source: library, body_area: bodyArea, target_muscle: muscle, difficulty, active_status: status };
  const setActive = (ids: string[], isActive: boolean) => active.mutate({ ids, isActive }, {
    onSuccess: () => {
      setSelected([]);
    },
  });
  // Every write refreshes the loaded pages, so a pin shows without patching rows by hand.
  const togglePin = (row: PhysioExerciseCard) => pin.mutate({ id: row.id, pinned: row.is_pinned });
  const openBulk = (isActive: boolean) => {
    setBulkActive(isActive);
    bulkPreview.mutate({ match, isActive }, { onError: () => setBulkActive(null) });
  };
  const applyBulk = () => {
    if (bulkActive === null || !bulkPreview.data) return;
    bulkApply.mutate({ match, isActive: bulkActive, expected: bulkPreview.data.total }, {
      onSuccess: () => {
        setBulkActive(null);
        setSelected([]);
      },
    });
  };

  const toggleSelected = (id: string) => setSelected((current) => (current.includes(id) ? current.filter((item) => item !== id) : [...current, id]));
  const selectedRows = rows.filter((row) => selected.includes(row.id));
  const detailsUrl = (id: string) => `${admin ? '/admin-dashboard/exercise-details' : '/physio-dashboard/exercises/details'}?exercise=${encodeURIComponent(id)}`;

  const selectBox = (row: Row) => {
    const own = physioRow(row);
    return own?.can_toggle_active ? (
      <Checkbox checked={selected.includes(row.id)} aria-label={t('physio.exercises.select_name', { name: row.name })} onCheckedChange={() => toggleSelected(row.id)} />
    ) : null;
  };

  function rowActions(row: Row) {
    const own = physioRow(row);
    const viewLabel = admin ? t('admin.exercises.view') : t('physio.exercises.view');
    const editLabel = admin ? t('admin.exercises.edit') : t('physio.exercises.edit');
    const canEdit = admin || own?.can_edit === true;
    const canPin = own?.can_pin === true;
    const canToggle = own?.can_toggle_active === true;
    const pinLabel = own?.is_pinned
      ? t('physio.exercises.unpin_exercise')
      : pinsAtLimit
        ? t('physio.exercises.maximum_15_pinned_exercises')
        : t('physio.exercises.pin_exercise');
    const toggleLabel = own ? (own.is_active ? t('physio.exercises.deactivate') : t('physio.exercises.activate')) : '';
    const toggleName = toggleLabel !== '' ? `${toggleLabel} ${row.name}` : '';
    const pinName = `${pinLabel}: ${row.name}`;
    const editName = `${editLabel} ${row.name}`;
    const viewName = `${viewLabel} ${row.name}`;

    return (
      <>
        <Tooltip label={viewLabel}>
          <ButtonLink to={detailsUrl(row.id)} variant="ghost" size="sm" iconOnly icon={<Icon icon={EyeIcon} />}>
            {viewName}
          </ButtonLink>
        </Tooltip>
        {canEdit ? (
          <Tooltip label={editLabel}>
            <Button
              variant="ghost"
              size="sm"
              iconOnly
              type="button"
              busy={loadingEdit === row.id}
              aria-label={editName}
              icon={<Icon icon={SquarePenIcon} />}
              onClick={() => openEdit(row.id)}
            >
              {editName}
            </Button>
          </Tooltip>
        ) : null}
        {canPin && own ? (
          <Tooltip label={pinLabel}>
            <Button
              variant="ghost"
              size="sm"
              iconOnly
              type="button"
              disabled={(pin.isPending && pin.variables?.id === own.id) || (!own.is_pinned && pinsAtLimit)}
              aria-label={pinName}
              aria-pressed={own.is_pinned}
              icon={<Icon icon={own.is_pinned ? PinSolidIcon : PinIcon} />}
              onClick={() => togglePin(own)}
            >
              {pinName}
            </Button>
          </Tooltip>
        ) : null}
        {canToggle && own ? (
          <Tooltip label={toggleLabel}>
            <Button
              variant="ghost"
              size="sm"
              iconOnly
              type="button"
              disabled={active.isPending}
              title={activeTitle(own)}
              aria-label={toggleName}
              aria-pressed={own.is_active}
              icon={<Icon icon={own.is_active ? BanIcon : CircleCheckIcon} />}
              onClick={() => setActive([own.id], !own.is_active)}
            >
              {toggleName}
            </Button>
          </Tooltip>
        ) : null}
      </>
    );
  }

  function pinCorner(row: PhysioExerciseCard) {
    if (!row.can_pin) {
      return undefined;
    }
    const atLimit = !row.is_pinned && pinsAtLimit;
    const label = row.is_pinned
      ? t('physio.exercises.unpin_exercise')
      : atLimit
        ? t('physio.exercises.maximum_15_pinned_exercises')
        : t('physio.exercises.pin_exercise');
    return (
      <Tooltip label={label}>
        <Button
          variant="ghost"
          size="sm"
          iconOnly
          type="button"
          disabled={(pin.isPending && pin.variables?.id === row.id) || atLimit}
          aria-label={`${label}: ${row.name}`}
          aria-pressed={row.is_pinned}
          icon={<Icon icon={row.is_pinned ? PinSolidIcon : PinIcon} />}
          onClick={() => togglePin(row)}
        >
          {`${label}: ${row.name}`}
        </Button>
      </Tooltip>
    );
  }

  const classification = (row: Row) => [
    row.target_munscle ? labelOf(choices.target_muscles, row.target_munscle) : null,
    row.body_area ? labelOf(choices.body_areas, row.body_area) : null,
    row.difficulety_klevel ? labelOf(choices.difficulties, row.difficulety_klevel) : null,
  ].filter(Boolean).join(' · ');

  const columns: DataTableColumn<Row>[] = [
    { key: 'select', header: <span className="sr-only">{t('physio.exercises.select')}</span>, render: selectBox },
    { key: 'name', header: t('physio.exercises.exercise') },
    {
      key: 'target_munscle',
      header: t('physio.exercises.target_muscle'),
      render: (row) => (row.target_munscle
        ? <Button variant="secondary" size="sm" type="button" onClick={() => setMuscle(row.target_munscle)}>{labelOf(choices.target_muscles, row.target_munscle)}</Button>
        : '—'),
    },
    { key: 'difficulety_klevel', header: t('physio.exercises.difficulty'), render: (row) => (row.difficulety_klevel ? labelOf(choices.difficulties, row.difficulety_klevel) : '—') },
    {
      key: 'status',
      header: t('physio.exercises.status'),
      render: (row) => <Badge tone={row.is_active ? 'success' : 'neutral'}>{row.is_active ? t('physio.exercises.active') : t('physio.exercises.inactive')}</Badge>,
    },
    { key: 'actions', header: t('physio.exercises.actions'), render: rowActions },
  ];

  const statusOptions = [
    { value: 'all', label: admin ? t('admin.exercises.active_inactive') : t('physio.exercises.active_inactive') },
    { value: 'active', label: admin ? t('admin.exercises.active_only') : t('physio.exercises.active_only') },
    { value: 'inactive', label: admin ? t('admin.exercises.inactive_only') : t('physio.exercises.inactive_only') },
  ];

  return (
    <Page>
      <PageHeader
        title={admin ? t('admin.exercises.exercises') : t('physio.exercises.exercises')}
        subtitle={admin ? t('admin.exercises.platform_wide_exercise_library_filters_and_load_more') : t('physio.exercises.manage_your_exercise_library_and_assign_to_patients')}
        actions={(
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>
              {admin ? t('admin.exercises.add_exercise') : t('physio.exercises.new_exercise')}
            </Button>
            <DropdownMenu
              align="end"
              trigger={(
                <Button variant="ghost" size="sm" iconOnly type="button" aria-label={t('physio.exercises.exercise_actions')} icon={<EllipsisVerticalIcon aria-hidden="true" />}>{t('physio.exercises.exercise_actions')}</Button>
              )}
            >
              <DropdownMenuLinkItem>
                {admin
                  ? <PanelLink to="/admin-dashboard/exercise-library-import">{t('admin.exercise_library_import.library_import')}</PanelLink>
                  : <PanelLink to="/physio-dashboard/settings?section=exercises">{t('physio.exercises.manage_library')}</PanelLink>}
              </DropdownMenuLinkItem>
            </DropdownMenu>
          </div>
        )}
      />

      {admin ? (
        <SummaryStrip
          label={t('admin.exercises.exercises')}
          loading={list.isPending}
          items={[
            { label: t('admin.exercises.total_exercises'), value: (adminStats?.total ?? 0).toLocaleString() },
            { label: t('admin.exercises.active'), value: (adminStats?.active ?? 0).toLocaleString() },
            { label: t('admin.exercises.inactive'), value: (adminStats?.inactive ?? 0).toLocaleString() },
            { label: t('admin.exercises.default_library'), value: (adminStats?.default_library ?? 0).toLocaleString() },
            { label: t('admin.exercises.with_images'), value: (adminStats?.with_images ?? 0).toLocaleString() },
            { label: t('admin.exercises.without_images'), value: (adminStats?.without_images ?? 0).toLocaleString() },
          ]}
        />
      ) : null}

      <FilterBar
        search={{ value: search, onChange: setSearch, placeholder: admin ? t('admin.exercises.search_name_area_muscle_equipment') : t('physio.exercises.search_exercises') }}
        active={filtered}
        onClear={clearFilters}
        busy={list.isFetching}
        filters={(
          <>
            {!admin ? (
              <FilterSelect
                label={t('physio.exercises.library_source')}
                value={library}
                onChange={setLibrary}
                options={[
                  { value: 'all', label: t('physio.exercises.all_value', { value: Number(physioStats?.total || 0).toLocaleString() }) },
                  { value: 'mine', label: t('physio.exercises.my_exercises_value', { value: Number(physioStats?.myCustom || 0).toLocaleString() }) },
                  { value: 'default', label: t('physio.exercises.default_library_value', { value: Number(physioStats?.defaultLibrary || 0).toLocaleString() }) },
                ]}
              />
            ) : null}
            <FilterSelect
              label={admin ? t('admin.exercises.body_area') : t('physio.exercises.body_area')}
              value={bodyArea}
              onChange={(value) => { setBodyArea(value); setMuscle(''); }}
              options={[{ value: '', label: admin ? t('admin.exercises.all_areas') : t('physio.exercises.body_area') }, ...choices.body_areas]}
            />
            {!admin ? (
              <FilterSelect
                label={t('physio.exercises.target_muscle')}
                value={muscle}
                onChange={setMuscle}
                options={[{ value: '', label: t('physio.exercises.target_muscle') }, ...muscles]}
              />
            ) : null}
            {admin ? (
              <>
                <FilterSelect
                  label={t('admin.exercises.difficulty')}
                  value={difficulty}
                  onChange={setDifficulty}
                  options={[{ value: '', label: t('admin.exercises.all_levels') }, ...choices.difficulties]}
                />
                <FilterSelect label={t('admin.exercises.status')} value={status} onChange={setStatus} options={statusOptions} />
                <FilterSelect
                  label={t('admin.exercises.library_type')}
                  value={library}
                  onChange={setLibrary}
                  options={[
                    { value: 'all', label: t('admin.exercises.all_types') },
                    { value: 'default', label: t('admin.exercises.default_library') },
                    { value: 'custom', label: t('admin.exercises.non_default') },
                  ]}
                />
              </>
            ) : null}
          </>
        )}
        actions={!admin ? (
          <SegmentedControl
            label={t('physio.exercises.exercise_layout')}
            value={view}
            onChange={(value) => setView(value === 'table' ? 'table' : 'grid')}
            options={[
              {
                value: 'grid',
                label: (
                  <>
                    <Icon icon={LayoutGridIcon} size="sm" />
                    <span className="sr-only">{t('physio.exercises.grid')}</span>
                  </>
                ),
              },
              {
                value: 'table',
                label: (
                  <>
                    <Icon icon={TableIcon} size="sm" />
                    <span className="sr-only">{t('physio.exercises.table')}</span>
                  </>
                ),
              },
            ]}
          />
        ) : undefined}
      />

      {admin ? (
        <p>{t('admin.exercises.showing')}<strong>{rows.length}</strong>{t('admin.exercises.displayed')}<strong>{(tail?.meta.total ?? 0).toLocaleString()}</strong>{t('admin.exercises.match_filters')}<strong>{libraryTotal.toLocaleString()}</strong>{t('admin.exercises.total_in_library')}</p>
      ) : null}

      {!admin && selecting ? (
        <div className="flex flex-wrap items-center gap-2" role="toolbar" aria-label={t('physio.exercises.selected_exercises')}>
          <Text tone="muted">{t('physio.exercises.n_selected', { count: selected.length })}</Text>
          {selectedRows.some((row) => row.is_active) ? (
            <Button variant="danger" type="button" disabled={active.isPending} onClick={() => setActive(selected, false)}>{t('physio.exercises.deactivate')}</Button>
          ) : null}
          <Button variant="danger" type="button" onClick={() => openBulk(false)}>{t('physio.exercise_visibility.deactivate_all')}</Button>
        </div>
      ) : null}

      <div className="flex flex-col gap-4 min-w-0 w-full">
        {list.isPending ? <PageSkeleton variant="list" /> : null}

        {(admin || view === 'grid') && rows.length > 0 ? (
          <div className="grid gap-3 grid-cols-2 md:grid-cols-4 lg:grid-cols-5">
            {rows.map((row) => {
              const own = physioRow(row);
              const canPick = Boolean(own?.can_toggle_active);
              return (
                <MediaCard
                  key={row.id}
                  size="sm"
                  title={row.name}
                  selected={canPick && selected.includes(row.id)}
                  image={row.cover_url ? <HoverPlayCover key={row.cover_url} src={row.cover_url} /> : <ExerciseCoverPlaceholder />}
                  overlay={canPick ? selectBox(row) : undefined}
                  overlayEnd={own ? pinCorner(own) : undefined}
                  badges={own ? (
                    <>
                      <Badge tone={own.is_default ? 'neutral' : 'success'}>{own.is_default ? t('physio.exercises.library') : t('physio.exercises.mine')}</Badge>
                      {!own.is_active ? <Badge tone="warning">{t('physio.exercises.inactive')}</Badge> : null}
                    </>
                  ) : (
                    <>
                      <Badge tone={row.is_active ? 'success' : 'neutral'}>{row.is_active ? t('admin.exercises.active') : t('admin.exercises.inactive')}</Badge>
                      <Badge tone="neutral">{row.is_default ? t('admin.exercises.default') : t('admin.exercises.custom')}</Badge>
                    </>
                  )}
                  meta={(
                    <span className="flex flex-col gap-1">
                      <span>{classification(row)}</span>
                      {admin && row.equipment_needed ? <span>{t('admin.exercises.equipment')}{row.equipment_needed}</span> : null}
                      {'images_count' in row ? <span>{t('admin.exercises.images')}{row.images_count}</span> : null}
                    </span>
                  )}
                  actions={selecting ? undefined : rowActions(row)}
                />
              );
            })}
          </div>
        ) : null}

        {!admin && view === 'table' && rows.length > 0 ? (
          <DataTable columns={columns} rows={rows} rowKey={(row) => row.id} loading={list.isFetching} />
        ) : null}

        {list.hasNextPage ? (
          <div className="flex justify-center">
            <Button variant="secondary" type="button" disabled={list.isFetching} onClick={() => void list.fetchNextPage()}>
              {admin ? t('admin.exercises.load_more') : list.isFetching ? t('physio.exercises.loading') : t('physio.exercises.load_more')}
            </Button>
          </div>
        ) : null}

        {list.isError && rows.length === 0 ? (
          <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
        ) : !list.isLoading && rows.length === 0 ? (
          <LibraryEmpty admin={admin} filtered={filtered || libraryTotal > 0} onReset={filtered ? clearFilters : undefined} />
        ) : null}
      </div>

      {!admin ? (
        <ConfirmModal
          title={t(bulkActive ? 'physio.exercise_visibility.activate_title' : 'physio.exercise_visibility.deactivate_title')}
          dialogId="library-bulk-confirm"
          open={bulkActive !== null}
          locked={bulkApply.isPending}
          onClose={() => setBulkActive(null)}
          onConfirm={applyBulk}
          confirmLabel={t(bulkActive ? 'physio.exercise_visibility.activate' : 'physio.exercise_visibility.deactivate')}
          busy={bulkApply.isPending}
          busyLabel={t(bulkActive ? 'physio.exercise_visibility.activating' : 'physio.exercise_visibility.deactivating')}
          confirmDisabled={bulkPreview.isPending || !bulkPreview.data || bulkPreview.data.total === 0}
          variant={bulkActive ? 'confirm' : 'danger'}
        >
          {bulkPreview.isPending || !bulkPreview.data ? <p>{t('physio.exercise_visibility.counting')}</p> : null}
          {!bulkPreview.isPending && bulkPreview.data?.total === 0 ? (
            <p>{t(bulkActive ? 'physio.exercise_visibility.nothing_active' : 'physio.exercise_visibility.nothing_inactive')}</p>
          ) : null}
          {!bulkPreview.isPending && bulkPreview.data && bulkPreview.data.total > 0 ? (
            <div className="flex flex-col gap-2">
              <p>{t(bulkActive ? 'physio.exercise_visibility.activates' : 'physio.exercise_visibility.deactivates', { count: bulkPreview.data.total })}</p>
              <p>{t('physio.exercise_visibility.default_count', { count: bulkPreview.data.default_count })}</p>
              <p>{t('physio.exercise_visibility.custom_count', { count: bulkPreview.data.custom_count })}</p>
              {bulkPreview.data.library_mode_changed ? <p>{t(bulkActive ? 'physio.exercise_visibility.library_on' : 'physio.exercise_visibility.library_off')}</p> : null}
              {!bulkActive ? <p>{t('physio.exercise_visibility.keep_note')}</p> : null}
            </div>
          ) : null}
        </ConfirmModal>
      ) : null}

      <FormModal
        title={admin ? t('admin.exercises.add_exercise') : t('physio.exercises.create_exercise')}
        subtitle={admin ? undefined : t('physio.exercises.create_and_organize_exercises_for_your_therapist_library')}
        dialogId={admin ? 'add-movement' : 'create-library-form'}
        size="lg"
        busyLabel={admin ? t('admin.exercises.saving') : t('physio.exercises.saving')}
        submitLabel={admin ? t('admin.exercises.save_changes') : t('physio.exercises.create_exercise')}
        {...create.modal}
      >
        {create.target ? (
          <ExerciseFormFields panel={panel} idPrefix="create" mode="create" fields={create.fields} target={create.target} errors={create.errors} onChange={create.set} />
        ) : null}
      </FormModal>
      <FormModal
        title={admin ? t('admin.exercises.edit_exercise') : t('physio.exercises.edit_exercise')}
        subtitle={admin ? undefined : t('physio.exercises.update_this_exercise_in_your_library')}
        dialogId={admin ? 'edit-movement' : 'edit-library-settings'}
        size="lg"
        busyLabel={admin ? t('admin.exercises.saving') : t('physio.exercises.saving')}
        submitLabel={admin ? t('admin.exercises.save_changes') : t('physio.exercises.save_changes')}
        {...edit.modal}
      >
        {edit.target ? (
          <ExerciseFormFields panel={panel} idPrefix="edit" mode="edit" fields={edit.fields} target={edit.target} errors={edit.errors} onChange={edit.set} />
        ) : null}
      </FormModal>
    </Page>
  );
}

/** True-empty and no-match copy per panel; no-match offers a reset while filters are on. */
function LibraryEmpty({ admin, filtered, onReset }: { admin: boolean; filtered: boolean; onReset?: () => void }) {
  if (admin) {
    return (
      <EmptyState
        icon={ListIcon}
        title={filtered ? t('admin.exercises.no_exercises_match') : t('admin.exercises.no_exercises_yet')}
        description={filtered ? t('admin.exercises.try_clearing_filters_or_changing_your_search') : t('admin.exercises.there_are_no_exercises_in_the_database_yet')}
      />
    );
  }

  return (
    <EmptyState
      icon={ListIcon}
      title={t('physio.exercises.no_exercises_found')}
      description={filtered ? t('physio.exercises.try_changing_your_search_or_filters_to_see') : t('physio.exercises.create_your_first_exercise_using_the_new')}
      action={onReset ? <Button variant="secondary" type="button" onClick={onReset}>{t('physio.exercises.reset_filters')}</Button> : undefined}
    />
  );
}
