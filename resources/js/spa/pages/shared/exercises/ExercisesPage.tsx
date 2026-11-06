import { useEffect, useMemo, useState } from 'react';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Checkbox } from '@/components/common/Checkbox';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DropdownMenu, DropdownMenuItem, DropdownMenuLinkItem } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { FilterSelect } from '@/components/common/FilterSelect';
import { EllipsisVerticalIcon, Icon, ListIcon, PlusIcon, SquarePenIcon } from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { MediaCard } from '@/components/common/MediaCard';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { FormModal } from '@/components/common/modal/FormModal';
import { SearchInput } from '@/components/common/SearchInput';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { useAdminExerciseOptions, useAdminExercises, useFetchAdminExercise, type AdminExerciseCard } from '@/lib/api/admin/exercises';
import {
  useFetchPhysioExercise,
  usePhysioExercises,
  usePreviewPhysioExercisesActive,
  useSetMatchingPhysioExercisesActive,
  useSetPhysioExercisesActive,
  useTogglePhysioExercisePin,
  type PhysioExerciseCard,
} from '@/lib/api/physio/exercises';
import type { ExerciseOption, ExercisePanel } from '@/lib/api/shared/exercises';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { toast } from '@/lib/toast/toast';
import { valueOptions } from './ExerciseDetailFields';
import {
  ExerciseFormFields,
  adminFormTarget,
  blankExerciseForm,
  exerciseFormValues,
  physioFormTarget,
  useCreateExercise,
  useUpdateExercise,
  type ExerciseFormTarget,
  type ExerciseFormValues,
} from './ExerciseFormFields';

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
 * therapist's own exercises plus the default library: source tabs, pins, visibility, grid or table, bulk changes).
 */
export function ExercisesPage({ panel }: { panel: ExercisePanel }) {
  const admin = panel === 'admin';
  const defaultStatus = admin ? 'all' : 'active';
  usePageMeta({
    title: admin ? t('admin.exercises.exercises') : t('physio.exercises.exercises'),
    breadcrumbs: [{ url: null, label: admin ? t('admin.exercises.exercises') : t('physio.exercises.exercises') }],
  });

  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [library, setLibrary] = useState('all');
  const [bodyArea, setBodyArea] = useState('');
  const [muscle, setMuscle] = useState('');
  const [difficulty, setDifficulty] = useState('');
  const [status, setStatus] = useState(defaultStatus);
  const [sort, setSort] = useState('name');
  const [view, setView] = useState<'grid' | 'table'>('grid');
  const [selectMode, setSelectMode] = useState(false);
  const [selected, setSelected] = useState<string[]>([]);
  const [bulkActive, setBulkActive] = useState<boolean | null>(null);
  const [page, setPage] = useState(1);
  const [rows, setRows] = useState<Row[]>([]);
  const [loadingEdit, setLoadingEdit] = useState<string | null>(null);

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(search), admin ? 300 : 200);
    return () => window.clearTimeout(timer);
  }, [search, admin]);

  const filterKey = JSON.stringify([debounced, library, bodyArea, muscle, difficulty, status, sort]);
  const [pageFilterKey, setPageFilterKey] = useState(filterKey);
  if (filterKey !== pageFilterKey) {
    setPageFilterKey(filterKey);
    setPage(1);
  }

  const adminList = useAdminExercises({ search: debounced, bodyArea, difficulty, activeStatus: status, defaultFilter: library, page }, admin);
  const physioList = usePhysioExercises({
    page,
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

  const [rowsSource, setRowsSource] = useState<typeof list.data>(undefined);
  if (list.data !== rowsSource) {
    setRowsSource(list.data);
    const loaded = list.data;
    if (loaded) {
      const next: Row[] = loaded.data;
      setRows((current) => (loaded.meta.current_page === 1 ? next : [...current, ...next.filter((row) => !current.some((item) => item.id === row.id))]));
    }
  }

  const adminStats = adminList.data?.stats;
  const physioStats = physioList.data?.stats;
  const catalog = physioList.data?.catalog ?? NO_CHOICES;
  const adminFilters = adminList.data?.filterOptions;
  const bodyAreas = admin ? valueOptions(adminFilters?.body_areas ?? []) : catalog.body_areas;
  const difficulties = admin ? valueOptions(adminFilters?.difficulties ?? []) : catalog.difficulties;
  const grouped = physioList.data?.filterOptions?.target_muscles_by_body_area?.[bodyArea];
  const muscles = useMemo(
    () => (bodyArea && grouped ? catalog.target_muscles.filter((option) => grouped.includes(option.value)) : catalog.target_muscles),
    [bodyArea, grouped, catalog.target_muscles],
  );
  const libraryTotal = (admin ? adminStats?.total : physioStats?.total) ?? 0;
  const pinsAtLimit = (physioList.data?.pinned_count ?? 0) >= MAX_PINS;
  const filtered = debounced !== '' || bodyArea !== '' || muscle !== '' || difficulty !== '' || status !== defaultStatus || sort !== 'name' || (admin && library !== 'all');

  const restart = () => setPage(1);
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
    onSaved: restart,
  });
  const edit = useFormModal<ExerciseFormValues, { id: string; values: ExerciseFormValues }, unknown, ExerciseFormTarget>(useUpdateExercise(panel), {
    empty: () => blankExerciseForm(),
    variables: (values, target) => ({ id: target?.id ?? '', values }),
    onSaved: restart,
  });
  const openCreate = () => {
    const target = admin ? adminFormTarget(null, adminOptions.data ?? NO_OPTIONS) : physioFormTarget(null, catalog);
    create.openWith(blankExerciseForm(target.notSpecified), target);
  };

  const fetchAdmin = useFetchAdminExercise();
  const fetchPhysio = useFetchPhysioExercise();
  const openEdit = (id: string) => {
    setLoadingEdit(id);
    const opened = admin
      ? fetchAdmin(id).then((detail) => edit.openWith(exerciseFormValues(detail.edit), adminFormTarget(id, detail.options)))
      : fetchPhysio(id).then((detail) => edit.openWith(exerciseFormValues(detail.edit), physioFormTarget(id, detail.catalog, detail.legacy)));
    void opened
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
      restart();
    },
  });
  const togglePin = (row: PhysioExerciseCard) => pin.mutate({ id: row.id, pinned: row.is_pinned }, {
    onSuccess: (result) => setRows((current) => current.map((item) => (item.id === row.id && 'is_pinned' in item ? { ...item, is_pinned: result.is_pinned } : item))),
  });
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
        restart();
      },
    });
  };

  const toggleSelected = (id: string) => setSelected((current) => (current.includes(id) ? current.filter((item) => item !== id) : [...current, id]));
  const selectedRows = rows.filter((row) => selected.includes(row.id));
  const detailsUrl = (id: string) => `${admin ? '/admin-dashboard/exercise-details' : '/physio-dashboard/exercises/details'}?exercise=${encodeURIComponent(id)}`;

  const selectBox = (row: Row) => {
    const own = physioRow(row);
    return own?.can_toggle_active && selectMode ? (
      <Checkbox checked={selected.includes(row.id)} aria-label={t('physio.exercises.select_name', { name: row.name })} onCheckedChange={() => toggleSelected(row.id)} />
    ) : null;
  };

  function rowActions(row: Row) {
    const own = physioRow(row);
    return (
      <span className="flex flex-wrap items-center gap-2">
        {admin || own?.can_edit ? (
          <Button variant="secondary" size="sm" type="button" icon={<Icon icon={SquarePenIcon} />} busy={loadingEdit === row.id} onClick={() => openEdit(row.id)}>
            {admin ? t('admin.exercises.edit') : t('physio.exercises.edit')}
          </Button>
        ) : null}
        {own && !own.can_edit && own.is_default && own.can_toggle_active ? (
          <Button
            variant="secondary"
            size="sm"
            type="button"
            disabled={active.isPending}
            title={activeTitle(own)}
            aria-pressed={own.is_active}
            onClick={() => setActive([own.id], !own.is_active)}
          >
            {own.is_active ? t('physio.exercises.deactivate') : t('physio.exercises.activate')}
          </Button>
        ) : null}
        <PanelLink to={detailsUrl(row.id)}>{admin ? t('admin.exercises.view') : t('physio.exercises.view')}</PanelLink>
        {own && (own.can_pin || (own.can_edit && own.can_toggle_active)) ? (
          <DropdownMenu
            align="end"
            trigger={(
              <Button variant="secondary" size="sm" iconOnly type="button" aria-label={t('physio.exercises.exercise_actions')} icon={<EllipsisVerticalIcon aria-hidden="true" />}>{t('physio.exercises.exercise_actions')}</Button>
            )}
          >
            {own.can_pin ? (
              <DropdownMenuItem
                disabled={pin.isPending || (!own.is_pinned && pinsAtLimit)}
                title={own.is_pinned ? t('physio.exercises.unpin_exercise') : pinsAtLimit ? t('physio.exercises.maximum_15_pinned_exercises') : t('physio.exercises.pin_exercise')}
                onSelect={() => togglePin(own)}
              >
                {own.is_pinned ? t('physio.exercises.unpin') : t('physio.exercises.pin')}
              </DropdownMenuItem>
            ) : null}
            {own.can_edit && own.can_toggle_active ? (
              <DropdownMenuItem disabled={active.isPending} title={activeTitle(own)} onSelect={() => setActive([own.id], !own.is_active)}>
                {own.is_active ? t('physio.exercises.deactivate') : t('physio.exercises.activate')}
              </DropdownMenuItem>
            ) : null}
          </DropdownMenu>
        ) : null}
      </span>
    );
  }

  const choiceLabel = (options: ExerciseOption[], value: string) => (admin ? value : labelOf(options, value));
  const classification = (row: Row) => [
    row.target_munscle ? choiceLabel(catalog.target_muscles, row.target_munscle) : null,
    row.body_area ? choiceLabel(bodyAreas, row.body_area) : null,
    row.difficulety_klevel ? choiceLabel(difficulties, row.difficulety_klevel) : null,
  ].filter(Boolean).join(' · ');

  const columns: DataTableColumn<Row>[] = [
    { key: 'select', header: <span className="sr-only">{t('physio.exercises.select')}</span>, render: selectBox },
    { key: 'name', header: t('physio.exercises.exercise') },
    {
      key: 'target_munscle',
      header: t('physio.exercises.target_muscle'),
      render: (row) => (row.target_munscle
        ? <Button variant="secondary" size="sm" type="button" onClick={() => setMuscle(row.target_munscle)}>{labelOf(catalog.target_muscles, row.target_munscle)}</Button>
        : '—'),
    },
    { key: 'difficulety_klevel', header: t('physio.exercises.difficulty'), render: (row) => (row.difficulety_klevel ? labelOf(catalog.difficulties, row.difficulety_klevel) : '—') },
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
                <Button variant="secondary" size="sm" iconOnly type="button" aria-label={t('physio.exercises.exercise_actions')} icon={<EllipsisVerticalIcon aria-hidden="true" />}>{t('physio.exercises.exercise_actions')}</Button>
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
        <StatGrid>
          <StatCard loading={list.isPending} label={t('admin.exercises.total_exercises')} value={(adminStats?.total ?? 0).toLocaleString()} delta={t('admin.exercises.all_records_in_the_library')} />
          <StatCard loading={list.isPending} label={t('admin.exercises.active')} value={(adminStats?.active ?? 0).toLocaleString()} delta={t('admin.exercises.available_for_assignment')} tone="success" />
          <StatCard loading={list.isPending} label={t('admin.exercises.inactive')} value={(adminStats?.inactive ?? 0).toLocaleString()} delta={t('admin.exercises.hidden_from_active_use')} />
          <StatCard loading={list.isPending} label={t('admin.exercises.default_library')} value={(adminStats?.default_library ?? 0).toLocaleString()} delta={t('admin.exercises.marked_as_default_stock')} />
          <StatCard loading={list.isPending} label={t('admin.exercises.with_images')} value={(adminStats?.with_images ?? 0).toLocaleString()} delta={t('admin.exercises.at_least_one_image_attachment')} />
          <StatCard loading={list.isPending} label={t('admin.exercises.without_images')} value={(adminStats?.without_images ?? 0).toLocaleString()} delta={t('admin.exercises.no_cover_image_yet')} />
        </StatGrid>
      ) : null}

      <Toolbar
        search={<SearchInput value={search} placeholder={admin ? t('admin.exercises.search_name_area_muscle_equipment') : t('physio.exercises.search_exercises')} onChange={setSearch} />}
        filters={(
          <>
            {!admin ? (
              <SegmentedControl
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
              options={[{ value: '', label: admin ? t('admin.exercises.all_areas') : t('physio.exercises.body_area') }, ...bodyAreas]}
            />
            {!admin ? (
              <FilterSelect
                label={t('physio.exercises.target_muscle')}
                value={muscle}
                onChange={setMuscle}
                options={[{ value: '', label: t('physio.exercises.target_muscle') }, ...muscles]}
              />
            ) : null}
            <FilterSelect
              label={admin ? t('admin.exercises.difficulty') : t('physio.exercises.difficulty')}
              value={difficulty}
              onChange={setDifficulty}
              options={[{ value: '', label: admin ? t('admin.exercises.all_levels') : t('physio.exercises.difficulty') }, ...difficulties]}
            />
            <FilterSelect label={admin ? t('admin.exercises.status') : t('physio.exercises.status')} value={status} onChange={setStatus} options={statusOptions} />
            {admin ? (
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
            ) : (
              <FilterSelect
                label={t('physio.exercises.sort')}
                value={sort}
                onChange={setSort}
                options={[
                  { value: 'name', label: t('physio.exercises.name_a_z') },
                  { value: 'difficulty', label: t('physio.exercises.difficulty') },
                  { value: 'recent', label: t('physio.exercises.recently_added') },
                ]}
              />
            )}
          </>
        )}
        actions={(
          <>
            {!admin ? (
              <>
                <SegmentedControl
                  label={t('physio.exercises.exercise_layout')}
                  value={view}
                  onChange={(value) => setView(value === 'table' ? 'table' : 'grid')}
                  options={[
                    { value: 'grid', label: t('physio.exercises.grid') },
                    { value: 'table', label: t('physio.exercises.table') },
                  ]}
                />
                <Button
                  variant="secondary"
                  type="button"
                  aria-pressed={selectMode}
                  onClick={() => {
                    setSelectMode((on) => !on);
                    setSelected([]);
                  }}
                >
                  {selectMode ? t('physio.exercises.done_selecting') : t('physio.exercises.select')}
                </Button>
              </>
            ) : null}
            {filtered ? (
              <Button variant="secondary" type="button" onClick={clearFilters}>{admin ? t('admin.exercises.clear_filters') : t('physio.exercises.clear_filters')}</Button>
            ) : null}
            {selectMode ? (
              <>
                <Button variant="secondary" type="button" onClick={() => openBulk(true)}>{t('physio.exercise_visibility.activate_all')}</Button>
                <Button variant="secondary" type="button" onClick={() => openBulk(false)}>{t('physio.exercise_visibility.deactivate_all')}</Button>
              </>
            ) : null}
          </>
        )}
      />

      {admin ? (
        <p>{t('admin.exercises.showing')}<strong>{rows.length}</strong>{t('admin.exercises.displayed')}<strong>{(list.data?.meta.total ?? 0).toLocaleString()}</strong>{t('admin.exercises.match_filters')}<strong>{libraryTotal.toLocaleString()}</strong>{t('admin.exercises.total_in_library')}</p>
      ) : null}

      <div className="flex flex-col gap-4 min-w-0 w-full">
        <SectionOverlay show={list.isLoading} message={admin ? undefined : t('physio.exercises.loading_exercises')} />

        {(admin || view === 'grid') && rows.length > 0 ? (
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            {rows.map((row) => {
              const own = physioRow(row);
              return (
                <div key={row.id} className="flex flex-col gap-2">
                  <MediaCard
                    title={row.name}
                    image={row.cover_url ?? undefined}
                    badges={own ? (
                      <>
                        {selectBox(row)}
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
                        {own && !own.cover_url ? <span>{t('physio.exercises.no_cover_image')}</span> : null}
                      </span>
                    )}
                  />
                  {rowActions(row)}
                </div>
              );
            })}
          </div>
        ) : null}

        {!admin && view === 'table' && rows.length > 0 ? (
          <DataTable columns={columns} rows={rows} rowKey={(row) => row.id} loading={list.isFetching} />
        ) : null}

        {list.data?.meta.has_more ? (
          <div className="flex justify-center">
            <Button variant="secondary" type="button" disabled={list.isFetching} onClick={() => setPage((current) => current + 1)}>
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

      {selected.length > 0 ? (
        <div className="flex flex-wrap items-center gap-2" role="toolbar" aria-label={t('physio.exercises.selected_exercises')}>
          {selectedRows.some((row) => !row.is_active) ? (
            <Button variant="secondary" type="button" disabled={active.isPending} onClick={() => setActive(selected, true)}>{t('physio.exercises.activate')}</Button>
          ) : null}
          {selectedRows.some((row) => row.is_active) ? (
            <Button variant="secondary" type="button" disabled={active.isPending} onClick={() => setActive(selected, false)}>{t('physio.exercises.deactivate')}</Button>
          ) : null}
        </div>
      ) : null}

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
        size="wide"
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
        size="wide"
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
      actions={onReset ? <Button variant="secondary" type="button" onClick={onReset}>{t('physio.exercises.reset_filters')}</Button> : undefined}
    />
  );
}
