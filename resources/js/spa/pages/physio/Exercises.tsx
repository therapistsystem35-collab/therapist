import { useEffect, useMemo, useState } from 'react';
import { EllipsisVerticalIcon, ListIcon, PlusIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Checkbox } from '@/components/common/Checkbox';
import { FilterSelect } from '@/components/common/FilterSelect';
import { SearchInput } from '@/components/common/SearchInput';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { DataTable, type DataTableColumn } from '@/components/common/DataTable';
import { DropdownMenu, DropdownMenuItem, DropdownMenuLinkItem } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import type { NumberedPageMeta } from '../../lib/api/types';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { ExerciseFormModal, blankExerciseFields, type ExerciseFields, type ExerciseOption } from './ExerciseForm';
import { t, tChoice } from '@/lib/i18n/t';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';

type CardRow = {
  id: string;
  name: string;
  is_active: boolean;
  is_default: boolean;
  can_edit: boolean;
  can_pin: boolean;
  can_toggle_active: boolean;
  is_pinned: boolean;
  body_area: string;
  target_munscle: string;
  difficulety_klevel: string;
  cover_url: string | null;
};

type List = {
  data: CardRow[];
  meta: NumberedPageMeta & { has_more: boolean };
  stats?: { total: number; myCustom: number; defaultLibrary: number };
  pinned_count: number;
  catalog: { body_areas: ExerciseOption[]; target_muscles: ExerciseOption[]; difficulties: ExerciseOption[] };
  filterOptions?: { target_muscles_by_body_area?: Record<string, string[]> };
};

const EMPTY_CATALOG = { body_areas: [] as ExerciseOption[], target_muscles: [] as ExerciseOption[], difficulties: [] as ExerciseOption[] };

function labelOf(options: ExerciseOption[], value: string): string {
  return options.find((option) => option.value === value)?.label || value;
}

function activeTitle(exercise: CardRow): string {
  if (exercise.is_default) {
    return exercise.is_active
      ? 'Hide from your library and the assign picker. Existing sessions are not affected.'
      : 'Show in your library and the assign picker again.';
  }
  return exercise.is_active ? 'Mark inactive. Existing sessions are not affected.' : 'Mark active again.';
}

type VisibilityChange = { default_count: number; custom_count: number; total: number; library_mode_changed: boolean };

export function ExercisesPage() {
  usePageMeta({ title: t('physio.exercises.exercises'), breadcrumbs: [{ url: null, label: t('physio.exercises.exercises') }] });
  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [source, setSource] = useState('all');
  const [bodyArea, setBodyArea] = useState('');
  const [muscle, setMuscle] = useState('');
  const [difficulty, setDifficulty] = useState('');
  const [status, setStatus] = useState('active');
  const [sort, setSort] = useState('name');
  const [view, setView] = useState<'grid' | 'table'>('grid');
  const [selectMode, setSelectMode] = useState(false);
  const [page, setPage] = useState(1);
  const [rows, setRows] = useState<CardRow[]>([]);
  const [selected, setSelected] = useState<string[]>([]);
  const [createOpen, setCreateOpen] = useState(false);
  const [createFields, setCreateFields] = useState<ExerciseFields>(blankExerciseFields());
  const [editId, setEditId] = useState<string | null>(null);
  const [editFields, setEditFields] = useState<ExerciseFields>(blankExerciseFields());
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [bulkActive, setBulkActive] = useState<boolean | null>(null);

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(search), 200);
    return () => window.clearTimeout(timer);
  }, [search]);
  const filterKey = JSON.stringify([debounced, source, bodyArea, muscle, difficulty, status, sort]);
  const [rowsFilterKey, setRowsFilterKey] = useState(filterKey);
  if (rowsFilterKey !== filterKey) {
    setRowsFilterKey(filterKey);
    setPage(1);
    setRows([]);
  }

  const params = {
    page,
    q: debounced,
    library_source: source,
    body_area: bodyArea,
    target_muscle: muscle,
    difficulty,
    active_status: status,
    sort,
  };
  const list = useQuery({
    queryKey: queryKeys.physio.exercises(params),
    queryFn: async () => (await api.get<List>('/physio/exercises', { params })).data,
  });
  const editor = useQuery({
    queryKey: queryKeys.physio.exercise(editId ?? ''),
    queryFn: async () => (await api.get<{ data: { edit: ExerciseFields; legacy: ExerciseFields } }>(`/physio/exercises/${encodeURIComponent(editId ?? '')}`)).data.data,
    enabled: editId !== null,
  });
  const [editorSource, setEditorSource] = useState<typeof editor.data>(undefined);
  if (editor.data !== editorSource) {
    setEditorSource(editor.data);
    if (editor.data) setEditFields(editor.data.edit);
  }
  const [rowsSource, setRowsSource] = useState<List | undefined>(undefined);
  if (list.data !== rowsSource) {
    setRowsSource(list.data);
    const loaded = list.data;
    if (loaded) {
      setRows((current) => (
        loaded.meta.current_page === 1
          ? loaded.data
          : [...current, ...loaded.data.filter((row) => !current.some((item) => item.id === row.id))]
      ));
    }
  }

  const catalog = list.data?.catalog ?? EMPTY_CATALOG;
  const stats = list.data?.stats;
  const muscles = useMemo(() => {
    const grouped = list.data?.filterOptions?.target_muscles_by_body_area?.[bodyArea];
    return bodyArea && grouped
      ? catalog.target_muscles.filter((option) => grouped.includes(option.value))
      : catalog.target_muscles;
  }, [bodyArea, catalog.target_muscles, list.data]);
  const pinsAtLimit = (list.data?.pinned_count ?? 0) >= 15;
  const advanced = bodyArea !== '' || muscle !== '' || difficulty !== '' || status !== 'active' || sort !== 'name' || debounced !== '';

  const refresh = () => {
    setPage(1);
    setRows([]);
    void queryClient.invalidateQueries({ queryKey: ['physio', 'exercises'] });
  };
  const save = useMutation({
    mutationFn: async ({ id, fields, files }: { id: string | null; fields: ExerciseFields; files: File[] }) => {
      if (id) return api.put(`/physio/exercises/${encodeURIComponent(id)}`, fields);
      const body = new FormData();
      Object.entries(fields).forEach(([key, value]) => body.append(key, typeof value === 'boolean' ? (value ? '1' : '0') : value));
      files.forEach((file) => body.append('documents[]', file));
      return api.post('/physio/exercises', body);
    },
    onSuccess: (response, variables) => {
      const warning = (response.data as { data?: { warning?: string | null; name?: string } })?.data?.warning;
      const name = (response.data as { data?: { name?: string } })?.data?.name ?? variables.fields.name;
      toast({
        title: warning ? t('physio.exercises.name_was_saved_but_an_attachment_failed', { name }) : `${name} was saved.`,
        body: warning ?? undefined,
        status: warning ? 'danger' : 'success',
      });
      setCreateOpen(false);
      setEditId(null);
      setErrors({});
      setCreateFields(blankExerciseFields());
      refresh();
    },
    onError: (error) => {
      setErrors(axiosFieldErrors(error));
      toast({ title: t('physio.exercises.unable_to_save_exercise'), body: axiosMessage(error), status: 'danger' });
    },
  });
  const pin = useMutation({
    mutationFn: async (id: string) => (await api.post<{ data: { is_pinned: boolean } }>(`/physio/exercises/${encodeURIComponent(id)}/pin`)).data.data,
    onSuccess: (result, id) => {
      setRows((current) => current.map((row) => (row.id === id ? { ...row, is_pinned: result.is_pinned } : row)));
      void queryClient.invalidateQueries({ queryKey: ['physio', 'exercises'] });
    },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });
  const active = useMutation({
    mutationFn: async ({ id, ids, isActive }: { id?: string; ids?: string[]; isActive: boolean }) => {
      if (id) return api.post(`/physio/exercises/${encodeURIComponent(id)}/active`, { is_active: isActive });
      return api.post('/physio/exercises/active', { ids, is_active: isActive });
    },
    onSuccess: () => {
      setSelected([]);
      refresh();
    },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });

  const filterParams = {
    q: debounced,
    library_source: source,
    body_area: bodyArea,
    target_muscle: muscle,
    difficulty,
    active_status: status,
  };
  const bulkPreview = useMutation({
    mutationFn: async (isActive: boolean) => (await api.post<{ data: VisibilityChange }>('/physio/exercises/active/preview', { ...filterParams, is_active: isActive })).data.data,
    onError: (error) => {
      setBulkActive(null);
      toast({ title: axiosMessage(error), status: 'danger' });
    },
  });
  const bulkApply = useMutation({
    mutationFn: async (isActive: boolean) => (await api.post<{ data: VisibilityChange }>('/physio/exercises/active/filter', { ...filterParams, is_active: isActive })).data.data,
    onSuccess: (change, isActive) => {
      setBulkActive(null);
      setSelected([]);
      toast({ title: tChoice(isActive ? 'physio.exercise_visibility.done_activated' : 'physio.exercise_visibility.done_deactivated', change.total, { count: change.total }), status: 'success' });
      refresh();
    },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });
  const openBulk = (isActive: boolean) => {
    setBulkActive(isActive);
    bulkPreview.mutate(isActive);
  };

  const toggle = (id: string) => setSelected((current) => (current.includes(id) ? current.filter((item) => item !== id) : [...current, id]));
  const selectedRows = rows.filter((row) => selected.includes(row.id));

  const clearFilters = () => {
    setSearch('');
    setSource('all');
    setBodyArea('');
    setMuscle('');
    setDifficulty('');
    setStatus('active');
    setSort('name');
  };

  function cardActions(exercise: CardRow) {
    return (
      <div className="flex flex-wrap items-center gap-2">
        {exercise.can_edit ? (
          <Button variant="secondary" size="sm" type="button" onClick={() => { setErrors({}); setEditId(exercise.id); }}>{t('physio.exercises.edit')}</Button>
        ) : null}
        {!exercise.can_edit && exercise.is_default && exercise.can_toggle_active ? (
          <Button
            variant="secondary"
            size="sm"
            type="button"
            disabled={active.isPending}
            title={activeTitle(exercise)}
            aria-pressed={exercise.is_active}
            onClick={() => active.mutate({ id: exercise.id, isActive: !exercise.is_active })}
          >
            {exercise.is_active ? t('physio.exercises.deactivate') : t('physio.exercises.activate')}
          </Button>
        ) : null}
        <PanelLink to={`/physio-dashboard/exercises/details?exercise=${encodeURIComponent(exercise.id)}`}>{t('physio.exercises.view')}</PanelLink>
        {(exercise.can_pin || (exercise.can_edit && exercise.can_toggle_active)) ? (
          <DropdownMenu
            align="end"
            trigger={(
              <Button variant="secondary" size="sm" iconOnly type="button" aria-label={t('physio.exercises.exercise_actions')} icon={<EllipsisVerticalIcon aria-hidden="true" />}>{t('physio.exercises.exercise_actions')}</Button>
            )}
          >
            {exercise.can_pin ? (
              <DropdownMenuItem
                disabled={pin.isPending || (!exercise.is_pinned && pinsAtLimit)}
                title={exercise.is_pinned ? t('physio.exercises.unpin_exercise') : pinsAtLimit ? t('physio.exercises.maximum_15_pinned_exercises') : t('physio.exercises.pin_exercise')}
                onSelect={() => pin.mutate(exercise.id)}
              >
                {exercise.is_pinned ? t('physio.exercises.unpin') : t('physio.exercises.pin')}
              </DropdownMenuItem>
            ) : null}
            {exercise.can_edit && exercise.can_toggle_active ? (
              <DropdownMenuItem
                disabled={active.isPending}
                title={activeTitle(exercise)}
                onSelect={() => active.mutate({ id: exercise.id, isActive: !exercise.is_active })}
              >
                {exercise.is_active ? t('physio.exercises.deactivate') : t('physio.exercises.activate')}
              </DropdownMenuItem>
            ) : null}
          </DropdownMenu>
        ) : null}
      </div>
    );
  }

  const columns: DataTableColumn<CardRow>[] = [
    {
      key: 'select',
      header: <span className="sr-only">{t('physio.exercises.select')}</span>,
      render: (exercise) => (
        exercise.can_toggle_active && selectMode ? (
          <Checkbox checked={selected.includes(exercise.id)} aria-label={t('physio.exercises.select_name', { name: exercise.name })} onCheckedChange={() => toggle(exercise.id)} />
        ) : null
      ),
    },
    { key: 'name', header: t('physio.exercises.exercise') },
    {
      key: 'target_munscle',
      header: t('physio.exercises.target_muscle'),
      render: (exercise) => (
        exercise.target_munscle
          ? <Button variant="secondary" size="sm" type="button" onClick={() => setMuscle(exercise.target_munscle)}>{labelOf(catalog.target_muscles, exercise.target_munscle)}</Button>
          : '—'
      ),
    },
    {
      key: 'difficulety_klevel',
      header: t('physio.exercises.difficulty'),
      render: (exercise) => (exercise.difficulety_klevel ? labelOf(catalog.difficulties, exercise.difficulety_klevel) : '—'),
    },
    {
      key: 'status',
      header: t('physio.exercises.status'),
      render: (exercise) => <Badge tone={exercise.is_active ? 'success' : 'neutral'}>{exercise.is_active ? t('physio.exercises.active') : t('physio.exercises.inactive')}</Badge>,
    },
    {
      key: 'actions',
      header: t('physio.exercises.actions'),
      render: (exercise) => cardActions(exercise),
    },
  ];

  return (
    <Page>
      <PageHeader
        title={t('physio.exercises.exercises')}
        subtitle={t('physio.exercises.manage_your_exercise_library_and_assign_to_patients')}
        actions={(
          <div className="flex flex-wrap items-center gap-2">
            <Button
              variant="primary"
              type="button"
              icon={<PlusIcon aria-hidden="true" />}
              onClick={() => {
                setErrors({});
                setCreateFields(blankExerciseFields());
                setCreateOpen(true);
              }}
            >{t('physio.exercises.new_exercise')}</Button>
            <DropdownMenu
              align="end"
              trigger={(
                <Button variant="secondary" size="sm" iconOnly type="button" aria-label={t('physio.exercises.exercise_actions')} icon={<EllipsisVerticalIcon aria-hidden="true" />}>{t('physio.exercises.exercise_actions')}</Button>
              )}
            >
              <DropdownMenuLinkItem>
                <PanelLink to="/physio-dashboard/settings?section=exercises">{t('physio.exercises.manage_library')}</PanelLink>
              </DropdownMenuLinkItem>
            </DropdownMenu>
          </div>
        )}
      />

      <Toolbar
        search={<SearchInput value={search} placeholder={t('physio.exercises.search_exercises')} onChange={setSearch} />}
        filters={(
          <>
            <SegmentedControl
              label={t('physio.exercises.library_source')}
              value={source}
              onChange={setSource}
              options={[
                { value: 'all', label: t('physio.exercises.all_value', { value: Number(stats?.total || 0).toLocaleString() }) },
                { value: 'mine', label: t('physio.exercises.my_exercises_value', { value: Number(stats?.myCustom || 0).toLocaleString() }) },
                { value: 'default', label: t('physio.exercises.default_library_value', { value: Number(stats?.defaultLibrary || 0).toLocaleString() }) },
              ]}
            />
            <FilterSelect
              label={t('physio.exercises.body_area')}
              value={bodyArea}
              onChange={(value) => { setBodyArea(value); setMuscle(''); }}
              options={[{ value: '', label: t('physio.exercises.body_area') }, ...catalog.body_areas]}
            />
            <FilterSelect
              label={t('physio.exercises.target_muscle')}
              value={muscle}
              onChange={setMuscle}
              options={[{ value: '', label: t('physio.exercises.target_muscle') }, ...muscles]}
            />
            <FilterSelect
              label={t('physio.exercises.difficulty')}
              value={difficulty}
              onChange={setDifficulty}
              options={[{ value: '', label: t('physio.exercises.difficulty') }, ...catalog.difficulties]}
            />
            <FilterSelect
              label={t('physio.exercises.status')}
              value={status}
              onChange={setStatus}
              options={[
                { value: 'active', label: t('physio.exercises.active_only') },
                { value: 'all', label: t('physio.exercises.active_inactive') },
                { value: 'inactive', label: t('physio.exercises.inactive_only') },
              ]}
            />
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
          </>
        )}
        actions={(
          <>
            <SegmentedControl
              label={t('physio.exercises.exercise_layout')}
              value={view}
              onChange={(value) => setView(value as 'grid' | 'table')}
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
            {advanced ? (
              <Button variant="secondary" type="button" onClick={clearFilters}>{t('physio.exercises.clear_filters')}</Button>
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

      <div className="min-w-0 w-full">
        <SectionOverlay show={list.isLoading} message={t('physio.exercises.loading_exercises')} />
        {view === 'grid' && rows.length > 0 ? (
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            {rows.map((exercise) => (
              <Card
                key={exercise.id}
                title={exercise.name}
                subtitle={[
                  exercise.target_munscle ? labelOf(catalog.target_muscles, exercise.target_munscle) : null,
                  exercise.body_area ? labelOf(catalog.body_areas, exercise.body_area) : null,
                  exercise.difficulety_klevel ? labelOf(catalog.difficulties, exercise.difficulety_klevel) : null,
                ].filter(Boolean).join(' · ') || undefined}
                actions={cardActions(exercise)}
              >
                <div className="flex flex-col gap-3">
                  <div className="flex flex-wrap items-center gap-2">
                    {exercise.can_toggle_active && selectMode ? (
                      <Checkbox
                        checked={selected.includes(exercise.id)}
                        aria-label={t('physio.exercises.select_name', { name: exercise.name })}
                        onCheckedChange={() => toggle(exercise.id)}
                      />
                    ) : null}
                    <Badge tone={exercise.is_default ? 'neutral' : 'success'}>{exercise.is_default ? t('physio.exercises.library') : t('physio.exercises.mine')}</Badge>
                    {!exercise.is_active ? <Badge tone="warning">{t('physio.exercises.inactive')}</Badge> : null}
                  </div>
                  {exercise.cover_url ? (
                    <img src={exercise.cover_url} alt={exercise.name} />
                  ) : (
                    <p>{t('physio.exercises.no_cover_image')}</p>
                  )}
                </div>
              </Card>
            ))}
          </div>
        ) : null}

        {view === 'table' && rows.length > 0 ? (
          <DataTable columns={columns} rows={rows} rowKey={(row) => row.id} loading={list.isFetching} />
        ) : null}

        {list.data?.meta.has_more ? (
          <div className="flex justify-center">
            <Button variant="secondary" type="button" disabled={list.isFetching} onClick={() => setPage((current) => current + 1)}>
              {list.isFetching ? t('physio.exercises.loading') : t('physio.exercises.load_more')}
            </Button>
          </div>
        ) : null}

        {list.isError && rows.length === 0 ? (
          <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
        ) : null}
        {!list.isLoading && !list.isError && rows.length === 0 && (stats?.total ?? 0) > 0 ? (
          <EmptyState
            title={t('physio.exercises.no_exercises_found')}
            description={t('physio.exercises.try_changing_your_search_or_filters_to_see')}
            icon={ListIcon}
            actions={advanced ? <Button variant="secondary" type="button" onClick={clearFilters}>{t('physio.exercises.reset_filters')}</Button> : undefined}
          />
        ) : null}
        {!list.isLoading && !list.isError && rows.length === 0 && (stats?.total ?? 0) === 0 ? (
          <EmptyState title={t('physio.exercises.no_exercises_found')} description={t('physio.exercises.create_your_first_exercise_using_the_new')} icon={ListIcon} />
        ) : null}
      </div>

      {selected.length > 0 ? (
        <div className="flex flex-wrap items-center gap-2" role="toolbar" aria-label={t('physio.exercises.selected_exercises')}>
          {selectedRows.some((row) => !row.is_active) ? (
            <Button variant="secondary" type="button" disabled={active.isPending} onClick={() => active.mutate({ ids: selected, isActive: true })}>{t('physio.exercises.activate')}</Button>
          ) : null}
          {selectedRows.some((row) => row.is_active) ? (
            <Button variant="secondary" type="button" disabled={active.isPending} onClick={() => active.mutate({ ids: selected, isActive: false })}>{t('physio.exercises.deactivate')}</Button>
          ) : null}
        </div>
      ) : null}

      <ConfirmModal
        title={t(bulkActive ? 'physio.exercise_visibility.activate_title' : 'physio.exercise_visibility.deactivate_title')}
        dialogId="library-bulk-confirm"
        open={bulkActive !== null}
        locked={bulkApply.isPending}
        onClose={() => setBulkActive(null)}
        onConfirm={() => { if (bulkActive !== null) bulkApply.mutate(bulkActive); }}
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

      <ExerciseFormModal
        idPrefix="library-form"
        fields={createFields}
        onChange={setCreateFields}
        options={catalog}
        errors={errors}
        busy={save.isPending}
        title={t('physio.exercises.create_exercise')}
        subtitle={t('physio.exercises.create_and_organize_exercises_for_your_therapist_library')}
        dialogId="create-library-form"
        open={createOpen}
        onClose={() => setCreateOpen(false)}
        withFiles
        submitLabel={t('physio.exercises.create_exercise')}
        busyLabel={t('physio.exercises.saving')}
        onSubmit={(files) => save.mutate({ id: null, fields: createFields, files })}
      />
      <ExerciseFormModal
        idPrefix="edit-exercise"
        fields={editFields}
        onChange={setEditFields}
        options={catalog}
        legacy={editor.data?.legacy}
        errors={errors}
        busy={save.isPending}
        title={t('physio.exercises.edit_exercise')}
        subtitle={t('physio.exercises.update_this_exercise_in_your_library')}
        dialogId="edit-library-settings"
        open={editId !== null}
        onClose={() => setEditId(null)}
        submitLabel={t('physio.exercises.save_changes')}
        busyLabel={t('physio.exercises.saving')}
        onSubmit={() => save.mutate({ id: editId, fields: editFields, files: [] })}
      />
    </Page>
  );
}
