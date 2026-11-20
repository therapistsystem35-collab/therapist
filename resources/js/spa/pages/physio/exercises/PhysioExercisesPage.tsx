import { useEffect, useMemo, useState } from 'react';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Checkbox } from '@/components/common/Checkbox';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DropdownMenu, DropdownMenuLinkItem } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { FilterBar } from '@/components/common/FilterBar';
import { FilterSelect } from '@/components/common/FilterSelect';
import { EllipsisVerticalIcon, Icon, LayoutGridIcon, ListIcon, PlusIcon, TableIcon } from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { FormModal } from '@/components/common/modal/FormModal';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Tabs } from '@/components/common/Tabs';
import { Text } from '@/components/common/Text';
import { Skeleton } from '@/components/common/Skeleton';
import {
  usePhysioExercises,
  usePreviewPhysioExercisesActive,
  useSetMatchingPhysioExercisesActive,
  useSetPhysioExercisesActive,
  useTogglePhysioExercisePin,
  type PhysioExerciseCard,
} from '@/lib/api/physio/exercises';
import { useFetchExercise } from '@/lib/api/shared/exercises';
import { useDebouncedValue } from '@/lib/hooks/useDebouncedValue';
import { useFormModal } from '@/lib/hooks/useFormModal';
import { t } from '@/lib/i18n/t';
import { PanelLink } from '@/lib/navigation/PanelLink';
import { usePageMeta } from '@/lib/shell/pageMeta';
import { toast } from '@/lib/toast/toast';
import {
  ExerciseFormFields,
  blankExerciseForm,
  exerciseFormTarget,
  exerciseFormValues,
  physioFormTarget,
  useCreateExercise,
  useUpdateExercise,
  type ExerciseFormTarget,
  type ExerciseFormValues,
} from '../../shared/exercises/ExerciseFormFields';
import { ExerciseActions, ExerciseCard, labelOf, type ExerciseActionHandlers, type ExerciseChoices } from './ExerciseCard';
import { ExerciseBulkModal } from './ExerciseBulkModal';
import { DEFAULT_FILTERS, countSelectFilters, useExerciseFilters, type ExerciseFilters } from './exerciseFilters';

const MAX_PINS = 15;

const NO_CHOICES = { body_areas: [], target_muscles: [], difficulties: [], legacy: {}, not_specified: 'Not specified' };

/** The filters the "Clear filters" action resets; the source tab stays. */
const CLEARED: Partial<ExerciseFilters> = { q: '', body_area: '', target_muscle: '', difficulty: '', active_status: DEFAULT_FILTERS.active_status, sort: DEFAULT_FILTERS.sort };

/** The last defined value: a filter change loads a new list, and the counts and choices must not blink out meanwhile. */
function useLatest<T>(value: T | undefined): T | undefined {
  const [kept, setKept] = useState(value);
  if (value !== undefined && value !== kept) {
    setKept(value);
  }
  return value ?? kept;
}

/** Grid placeholders while the first page loads, laid out like the cards. */
function ExerciseGridSkeleton() {
  return (
    <div aria-busy="true" className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
      <span className="sr-only">{t('kit.loading')}</span>
      {Array.from({ length: 10 }, (_, index) => (
        <div key={index} className="overflow-hidden rounded-lg border border-border bg-card">
          <div className="aspect-[3/2] bg-primary/5" />
          <div className="grid gap-2 p-2.5">
            <Skeleton width="sm" />
            <Skeleton width="lg" />
          </div>
        </div>
      ))}
    </div>
  );
}

/**
 * The therapist's exercise library: their own exercises and the default library, with source tabs, filters kept in the
 * URL, a grid or a table, pins, activation and bulk changes. (The admin's library is shared/exercises/ExercisesPage.)
 */
export function PhysioExercisesPage() {
  usePageMeta({
    title: t('physio.exercises.exercises'),
    breadcrumbs: [{ url: null, label: t('physio.exercises.exercises') }],
  });

  const [filters, change] = useExerciseFilters();
  const [search, setSearch] = useState(filters.q);
  const [view, setView] = useState<'grid' | 'table'>('grid');
  const [selecting, setSelecting] = useState(false);
  const [selected, setSelected] = useState<string[]>([]);
  const [bulkActive, setBulkActive] = useState<boolean | null>(null);
  const [loadingEdit, setLoadingEdit] = useState<string | null>(null);

  const endSelecting = () => {
    setSelecting(false);
    setSelected([]);
  };
  // A new list is a new selection: ids no longer on screen must not be changed by a bulk action.
  const changeFilters = (patch: Partial<ExerciseFilters>) => {
    setSelected([]);
    change(patch);
  };
  useDebouncedValue(search, (next) => changeFilters({ q: next }));

  const list = usePhysioExercises({
    q: filters.q,
    library_source: filters.source,
    body_area: filters.body_area,
    target_muscle: filters.target_muscle,
    difficulty: filters.difficulty,
    active_status: filters.active_status,
    sort: filters.sort,
    withStats: true,
  });
  const pages = list.data?.pages;
  const rows = useMemo<PhysioExerciseCard[]>(() => {
    const seen = new Set<string>();
    return (pages ?? []).flatMap((loaded) => loaded.data).filter((row) => !seen.has(row.id) && seen.add(row.id));
  }, [pages]);

  const stats = useLatest(pages?.[0]?.stats);
  const catalog = useLatest(pages?.[0]?.catalog) ?? NO_CHOICES;
  const targetsByArea = useLatest(pages?.[0]?.filterOptions?.target_muscles_by_body_area);
  const pinsAtLimit = (useLatest(pages?.[0]?.pinned_count) ?? 0) >= MAX_PINS;
  const grouped = targetsByArea?.[filters.body_area];
  const muscles = useMemo(
    () => (filters.body_area && grouped ? catalog.target_muscles.filter((option) => grouped.includes(option.value)) : catalog.target_muscles),
    [filters.body_area, grouped, catalog.target_muscles],
  );
  const choices: ExerciseChoices = catalog;

  const filtered = search !== '' || filters.q !== '' || countSelectFilters(filters) > 0;
  const narrowed = filtered || filters.source !== DEFAULT_FILTERS.source;

  const clearFilters = () => {
    setSearch('');
    changeFilters(CLEARED);
  };
  const clearAll = () => {
    setSearch('');
    changeFilters({ ...CLEARED, source: DEFAULT_FILTERS.source });
  };

  const create = useFormModal<ExerciseFormValues, ExerciseFormValues, unknown, ExerciseFormTarget>(useCreateExercise('physio'), {
    empty: () => blankExerciseForm(),
    variables: (values) => values,
  });
  const edit = useFormModal<ExerciseFormValues, { id: string; values: ExerciseFormValues }, unknown, ExerciseFormTarget>(useUpdateExercise('physio'), {
    empty: () => blankExerciseForm(),
    variables: (values, target) => ({ id: target?.id ?? '', values }),
  });
  const openCreate = () => {
    const target = physioFormTarget(null, catalog);
    create.openWith(blankExerciseForm(target.notSpecified), target);
  };
  const fetchExercise = useFetchExercise('physio');
  const openEdit = (id: string) => {
    setLoadingEdit(id);
    void fetchExercise(id)
      .then((detail) => edit.openWith(exerciseFormValues(detail.edit), exerciseFormTarget(id, detail)))
      .catch(() => toast({ title: t('kit.request_failed.load'), status: 'danger' }))
      .finally(() => setLoadingEdit(null));
  };

  const selectedRows = rows.filter((row) => selected.includes(row.id));
  const pin = useTogglePhysioExercisePin();
  const active = useSetPhysioExercisesActive();
  const bulkPreview = usePreviewPhysioExercisesActive();
  const bulkApply = useSetMatchingPhysioExercisesActive();
  const match = { q: filters.q, library_source: filters.source, body_area: filters.body_area, target_muscle: filters.target_muscle, difficulty: filters.difficulty, active_status: filters.active_status };
  // Only the selected exercises the change would alter (activating an active one is no change).
  const setSelectedActive = (isActive: boolean) => active.mutate(
    { ids: selectedRows.filter((row) => row.is_active !== isActive).map((row) => row.id), isActive },
    { onSuccess: () => setSelected([]) },
  );
  const openBulk = (isActive: boolean) => {
    setBulkActive(isActive);
    bulkPreview.mutate({ match, isActive }, { onError: () => setBulkActive(null) });
  };
  const applyBulk = () => {
    if (bulkActive === null || !bulkPreview.data) return;
    bulkApply.mutate({ match, isActive: bulkActive, expected: bulkPreview.data.total }, {
      onSuccess: () => {
        setBulkActive(null);
        endSelecting();
      },
    });
  };

  // Escape leaves select mode, unless it is closing a dialog or the filters drawer.
  useEffect(() => {
    if (!selecting) return undefined;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === 'Escape' && document.querySelector('dialog[open], [role="dialog"], [role="alertdialog"]') === null) {
        endSelecting();
      }
    };
    document.addEventListener('keydown', onKey);
    return () => document.removeEventListener('keydown', onKey);
  }, [selecting]);

  const toggleSelected = (id: string) => setSelected((current) => (current.includes(id) ? current.filter((item) => item !== id) : [...current, id]));

  const handlers: ExerciseActionHandlers = {
    pinsAtLimit,
    pinningId: pin.isPending ? (pin.variables?.id ?? null) : null,
    loadingEditId: loadingEdit,
    toggleBusy: active.isPending,
    onEdit: openEdit,
    onPin: (row) => pin.mutate({ id: row.id, pinned: row.is_pinned }),
    onToggleActive: (row) => active.mutate({ ids: [row.id], isActive: !row.is_active }),
  };

  const count = (value: number | undefined) => (value === undefined ? '—' : value.toLocaleString());
  const tabs = [
    { id: 'all', label: t('physio.exercises.all_value', { value: count(stats?.total) }) },
    { id: 'mine', label: t('physio.exercises.my_exercises_value', { value: count(stats?.myCustom) }) },
    { id: 'default', label: t('physio.exercises.default_library_value', { value: count(stats?.defaultLibrary) }) },
  ];

  const columns: DataTableColumn<PhysioExerciseCard>[] = [
    ...(selecting ? [{
      key: 'select',
      header: <span className="sr-only">{t('physio.exercises.select')}</span>,
      render: (row: PhysioExerciseCard) => (row.can_toggle_active
        ? <Checkbox checked={selected.includes(row.id)} aria-label={t('physio.exercises.select_name', { name: row.name })} onCheckedChange={() => toggleSelected(row.id)} />
        : null),
    }] : []),
    { key: 'name', header: t('physio.exercises.exercise') },
    {
      key: 'target_munscle',
      header: t('physio.exercises.target_muscle'),
      render: (row) => (row.target_munscle
        ? <Button variant="secondary" size="sm" onClick={() => changeFilters({ target_muscle: row.target_munscle })}>{labelOf(choices.target_muscles, row.target_munscle)}</Button>
        : '—'),
    },
    { key: 'difficulety_klevel', header: t('physio.exercises.difficulty'), render: (row) => (row.difficulety_klevel ? labelOf(choices.difficulties, row.difficulety_klevel) : '—') },
    {
      key: 'status',
      header: t('physio.exercises.status'),
      render: (row) => <Badge tone={row.is_active ? 'success' : 'neutral'}>{row.is_active ? t('physio.exercises.active') : t('physio.exercises.inactive')}</Badge>,
    },
    { key: 'actions', header: t('physio.exercises.actions'), render: (row) => <ExerciseActions row={row} handlers={handlers} layout="table" /> },
  ];

  const statusOptions = [
    { value: 'active', label: t('physio.exercises.active_only') },
    { value: 'all', label: t('physio.exercises.all_statuses') },
    { value: 'inactive', label: t('physio.exercises.inactive_only') },
  ];
  const sortOptions = [
    { value: 'name', label: t('physio.exercises.name_a_z') },
    { value: 'recent', label: t('physio.exercises.recently_added') },
  ];

  const hasRows = rows.length > 0;

  return (
    <Page>
      <PageHeader
        title={t('physio.exercises.exercises')}
        subtitle={t('physio.exercises.manage_your_exercise_library_and_assign_to_patients')}
        actions={(
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="primary" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>{t('physio.exercises.new_exercise')}</Button>
            <DropdownMenu
              align="end"
              trigger={(
                <Button variant="ghost" size="sm" iconOnly aria-label={t('physio.exercises.exercise_actions')} icon={<EllipsisVerticalIcon aria-hidden="true" />}>{t('physio.exercises.exercise_actions')}</Button>
              )}
            >
              <DropdownMenuLinkItem>
                <PanelLink to="/physio-dashboard/settings?section=exercises">{t('physio.exercises.manage_library')}</PanelLink>
              </DropdownMenuLinkItem>
            </DropdownMenu>
          </div>
        )}
      />

      <Tabs
        appearance="underline"
        label={t('physio.exercises.library_source')}
        tabs={tabs}
        value={filters.source}
        onChange={(source) => changeFilters({ source: source as ExerciseFilters['source'] })}
        actions={(
          <div className="hidden lg:block">
            <SegmentedControl
              label={t('physio.exercises.exercise_layout')}
              value={view}
              onChange={(value) => setView(value === 'table' ? 'table' : 'grid')}
              options={[
                { value: 'grid', label: (<><Icon icon={LayoutGridIcon} size="sm" /><span className="sr-only">{t('physio.exercises.grid')}</span></>) },
                { value: 'table', label: (<><Icon icon={TableIcon} size="sm" /><span className="sr-only">{t('physio.exercises.table')}</span></>) },
              ]}
            />
          </div>
        )}
      />

      <FilterBar
        search={{ value: search, onChange: setSearch, placeholder: t('physio.exercises.search_exercises') }}
        active={filtered}
        onClear={clearFilters}
        busy={list.isFetching}
        collapseOnMobile
        moreCount={countSelectFilters(filters)}
        filters={(
          <>
            <FilterSelect
              compact
              label={t('physio.exercises.body_area')}
              value={filters.body_area}
              defaultValue=""
              onChange={(value) => changeFilters({ body_area: value, target_muscle: '' })}
              options={[{ value: '', label: t('physio.exercises.body_area') }, ...catalog.body_areas]}
            />
            <FilterSelect
              compact
              label={t('physio.exercises.target_muscle')}
              value={filters.target_muscle}
              defaultValue=""
              onChange={(value) => changeFilters({ target_muscle: value })}
              options={[{ value: '', label: t('physio.exercises.target_muscle') }, ...muscles]}
            />
            <FilterSelect
              compact
              label={t('physio.exercises.difficulty')}
              value={filters.difficulty}
              defaultValue=""
              onChange={(value) => changeFilters({ difficulty: value })}
              options={[{ value: '', label: t('physio.exercises.difficulty') }, ...catalog.difficulties]}
            />
            <FilterSelect
              compact
              label={t('physio.exercises.status')}
              value={filters.active_status}
              defaultValue={DEFAULT_FILTERS.active_status}
              onChange={(value) => changeFilters({ active_status: value as ExerciseFilters['active_status'] })}
              options={statusOptions}
            />
            <FilterSelect
              compact
              label={t('physio.exercises.sort')}
              value={filters.sort}
              defaultValue={DEFAULT_FILTERS.sort}
              onChange={(value) => changeFilters({ sort: value as ExerciseFilters['sort'] })}
              options={sortOptions}
            />
          </>
        )}
        actions={!selecting ? <Button variant="secondary" onClick={() => setSelecting(true)}>{t('physio.exercises.select')}</Button> : undefined}
      />

      {selecting ? (
        <div
          role="toolbar"
          aria-label={t('physio.exercises.selected_exercises')}
          className="sticky bottom-16 z-20 flex flex-wrap items-center gap-2 rounded-lg border border-border bg-card p-3 shadow-card md:bottom-4"
        >
          <Text tone="muted">{t('physio.exercises.n_selected', { count: selected.length })}</Text>
          {selectedRows.some((row) => !row.is_active) ? (
            <Button variant="secondary" disabled={active.isPending} onClick={() => setSelectedActive(true)}>{t('physio.exercises.activate')}</Button>
          ) : null}
          {selectedRows.some((row) => row.is_active) ? (
            <Button variant="danger" disabled={active.isPending} onClick={() => setSelectedActive(false)}>{t('physio.exercises.deactivate')}</Button>
          ) : null}
          <Button variant="danger" onClick={() => openBulk(false)}>{t('physio.exercise_visibility.deactivate_all')}</Button>
          {filters.active_status !== 'active' ? (
            <Button variant="secondary" onClick={() => openBulk(true)}>{t('physio.exercise_visibility.activate_all')}</Button>
          ) : null}
          <Button variant="ghost" onClick={endSelecting}>{t('kit.cancel')}</Button>
        </div>
      ) : null}

      <div className="flex w-full min-w-0 flex-col gap-4">
        {list.isPending ? <ExerciseGridSkeleton /> : null}

        {hasRows ? (
          <div className={`grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5 ${view === 'table' ? 'lg:hidden' : ''}`}>
            {rows.map((row) => (
              <ExerciseCard
                key={row.id}
                row={row}
                choices={choices}
                handlers={handlers}
                selecting={selecting}
                selected={selected.includes(row.id)}
                onSelect={toggleSelected}
              />
            ))}
          </div>
        ) : null}

        {hasRows && view === 'table' ? (
          <div className="hidden lg:block">
            <DataTable columns={columns} rows={rows} rowKey={(row) => row.id} loading={list.isFetching} />
          </div>
        ) : null}

        {list.hasNextPage ? (
          <div className="flex justify-center">
            <Button variant="secondary" disabled={list.isFetching} onClick={() => void list.fetchNextPage()}>
              {list.isFetching ? t('physio.exercises.loading') : t('physio.exercises.load_more')}
            </Button>
          </div>
        ) : null}

        {list.isError && !hasRows ? (
          <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
        ) : !list.isPending && !hasRows ? (
          <EmptyState
            icon={ListIcon}
            title={narrowed ? t('physio.exercises.no_exercises_match') : t('physio.exercises.no_exercises_yet')}
            action={narrowed
              ? <Button variant="secondary" onClick={clearAll}>{t('physio.exercises.clear_filters')}</Button>
              : <Button variant="primary" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>{t('physio.exercises.new_exercise')}</Button>}
          />
        ) : null}
      </div>

      <ExerciseBulkModal
        isActive={bulkActive}
        preview={bulkPreview.data}
        counting={bulkPreview.isPending}
        applying={bulkApply.isPending}
        onClose={() => setBulkActive(null)}
        onConfirm={applyBulk}
      />

      <FormModal
        title={t('physio.exercises.create_exercise')}
        subtitle={t('physio.exercises.create_and_organize_exercises_for_your_therapist_library')}
        dialogId="create-library-form"
        size="lg"
        busyLabel={t('physio.exercises.saving')}
        submitLabel={t('physio.exercises.create_exercise')}
        {...create.modal}
      >
        {create.target ? (
          <ExerciseFormFields panel="physio" idPrefix="create" mode="create" fields={create.fields} target={create.target} errors={create.errors} onChange={create.set} />
        ) : null}
      </FormModal>
      <FormModal
        title={t('physio.exercises.edit_exercise')}
        subtitle={t('physio.exercises.update_this_exercise_in_your_library')}
        dialogId="edit-library-settings"
        size="lg"
        busyLabel={t('physio.exercises.saving')}
        submitLabel={t('physio.exercises.save_changes')}
        {...edit.modal}
      >
        {edit.target ? (
          <ExerciseFormFields panel="physio" idPrefix="edit" mode="edit" fields={edit.fields} target={edit.target} errors={edit.errors} onChange={edit.set} />
        ) : null}
      </FormModal>
    </Page>
  );
}
