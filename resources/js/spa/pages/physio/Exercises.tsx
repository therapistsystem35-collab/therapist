import { useEffect, useMemo, useState } from 'react';
import { EllipsisVerticalIcon, PlusIcon, QueueListIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Checkbox } from '../../components/form/Checkbox';
import { FilterSelect } from '../../components/form/FilterSelect';
import { SearchInput } from '../../components/form/SearchInput';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { Card } from '../../components/ui/Card';
import { DataTable, type DataTableColumn } from '../../components/ui/DataTable';
import { DropdownMenu } from '../../components/ui/DropdownMenu';
import { EmptyState } from '../../components/ui/EmptyState';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { SegmentedControl } from '../../components/ui/SegmentedControl';
import { Toolbar } from '../../components/ui/Toolbar';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { ExerciseFormModal, blankExerciseFields, type ExerciseFields, type ExerciseOption } from './ExerciseForm';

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
  meta: { current_page: number; last_page: number; per_page: number; total: number; has_more: boolean };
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

export function ExercisesPage() {
  usePageMeta({ title: 'Exercises', breadcrumbs: [{ url: null, label: 'Exercises' }] });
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

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(search), 200);
    return () => window.clearTimeout(timer);
  }, [search]);
  useEffect(() => {
    setPage(1);
    setRows([]);
  }, [debounced, source, bodyArea, muscle, difficulty, status, sort]);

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
  useEffect(() => {
    if (editor.data) setEditFields(editor.data.edit);
  }, [editor.data]);
  useEffect(() => {
    if (!list.data) return;
    setRows((current) => (
      list.data.meta.current_page === 1
        ? list.data.data
        : [...current, ...list.data.data.filter((row) => !current.some((item) => item.id === row.id))]
    ));
  }, [list.data]);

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
        title: warning ? `${name} was saved, but an attachment failed` : `${name} was saved.`,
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
      toast({ title: 'Unable to save exercise', body: axiosMessage(error), status: 'danger' });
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
          <Button variant="secondary" size="sm" type="button" onClick={() => { setErrors({}); setEditId(exercise.id); }}>
            Edit
          </Button>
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
            {exercise.is_active ? 'Deactivate' : 'Activate'}
          </Button>
        ) : null}
        <PanelLink to={`/physio-dashboard/exercises/details?exercise=${encodeURIComponent(exercise.id)}`}>View</PanelLink>
        {(exercise.can_pin || (exercise.can_edit && exercise.can_toggle_active)) ? (
          <DropdownMenu
            align="end"
            trigger={(
              <Button variant="secondary" size="sm" iconOnly type="button" aria-label="Exercise actions" icon={<EllipsisVerticalIcon aria-hidden="true" />}>
                Exercise actions
              </Button>
            )}
          >
            {(close) => (
              <>
                {exercise.can_pin ? (
                  <Button
                    variant="secondary"
                    type="button"
                    role="menuitem"
                    disabled={pin.isPending || (!exercise.is_pinned && pinsAtLimit)}
                    title={exercise.is_pinned ? 'Unpin exercise' : pinsAtLimit ? 'Maximum 15 pinned exercises' : 'Pin exercise'}
                    onClick={() => { close(); pin.mutate(exercise.id); }}
                  >
                    {exercise.is_pinned ? 'Unpin' : 'Pin'}
                  </Button>
                ) : null}
                {exercise.can_edit && exercise.can_toggle_active ? (
                  <Button
                    variant="secondary"
                    type="button"
                    role="menuitem"
                    disabled={active.isPending}
                    title={activeTitle(exercise)}
                    onClick={() => { close(); active.mutate({ id: exercise.id, isActive: !exercise.is_active }); }}
                  >
                    {exercise.is_active ? 'Deactivate' : 'Activate'}
                  </Button>
                ) : null}
              </>
            )}
          </DropdownMenu>
        ) : null}
      </div>
    );
  }

  const columns: DataTableColumn<CardRow>[] = [
    {
      key: 'select',
      header: <span className="sr-only">Select</span>,
      render: (exercise) => (
        exercise.can_toggle_active && selectMode ? (
          <Checkbox checked={selected.includes(exercise.id)} aria-label={`Select ${exercise.name}`} onChange={() => toggle(exercise.id)} />
        ) : null
      ),
    },
    { key: 'name', header: 'Exercise' },
    {
      key: 'target_munscle',
      header: 'Target muscle',
      render: (exercise) => (
        exercise.target_munscle
          ? <Button variant="secondary" size="sm" type="button" onClick={() => setMuscle(exercise.target_munscle)}>{labelOf(catalog.target_muscles, exercise.target_munscle)}</Button>
          : '—'
      ),
    },
    {
      key: 'difficulety_klevel',
      header: 'Difficulty',
      render: (exercise) => (exercise.difficulety_klevel ? labelOf(catalog.difficulties, exercise.difficulety_klevel) : '—'),
    },
    {
      key: 'status',
      header: 'Status',
      render: (exercise) => <Badge tone={exercise.is_active ? 'success' : 'neutral'}>{exercise.is_active ? 'Active' : 'Inactive'}</Badge>,
    },
    {
      key: 'actions',
      header: 'Actions',
      render: (exercise) => cardActions(exercise),
    },
  ];

  return (
    <Page>
      <PageHeader
        title="Exercises"
        subtitle="Manage your exercise library and assign to patients."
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
            >
              New exercise
            </Button>
            <DropdownMenu
              align="end"
              trigger={(
                <Button variant="secondary" size="sm" iconOnly type="button" aria-label="Exercise actions" icon={<EllipsisVerticalIcon aria-hidden="true" />}>
                  Exercise actions
                </Button>
              )}
            >
              {(close) => (
                <PanelLink to="/physio-dashboard/settings?section=exercises" onClick={close}>
                  Manage library
                </PanelLink>
              )}
            </DropdownMenu>
          </div>
        )}
      />

      <Toolbar
        search={<SearchInput value={search} placeholder="Search exercises" onChange={setSearch} />}
        filters={(
          <>
            <SegmentedControl
              label="Library source"
              value={source}
              onChange={setSource}
              options={[
                { value: 'all', label: `All · ${Number(stats?.total || 0).toLocaleString()}` },
                { value: 'mine', label: `My exercises · ${Number(stats?.myCustom || 0).toLocaleString()}` },
                { value: 'default', label: `Default library · ${Number(stats?.defaultLibrary || 0).toLocaleString()}` },
              ]}
            />
            <FilterSelect
              label="Body area"
              value={bodyArea}
              onChange={(value) => { setBodyArea(value); setMuscle(''); }}
              options={[{ value: '', label: 'Body area' }, ...catalog.body_areas]}
            />
            <FilterSelect
              label="Target muscle"
              value={muscle}
              onChange={setMuscle}
              options={[{ value: '', label: 'Target muscle' }, ...muscles]}
            />
            <FilterSelect
              label="Difficulty"
              value={difficulty}
              onChange={setDifficulty}
              options={[{ value: '', label: 'Difficulty' }, ...catalog.difficulties]}
            />
            <FilterSelect
              label="Status"
              value={status}
              onChange={setStatus}
              options={[
                { value: 'active', label: 'Active only' },
                { value: 'all', label: 'Active + inactive' },
                { value: 'inactive', label: 'Inactive only' },
              ]}
            />
            <FilterSelect
              label="Sort"
              value={sort}
              onChange={setSort}
              options={[
                { value: 'name', label: 'Name A–Z' },
                { value: 'difficulty', label: 'Difficulty' },
                { value: 'recent', label: 'Recently added' },
              ]}
            />
          </>
        )}
        actions={(
          <>
            <SegmentedControl
              label="Exercise layout"
              value={view}
              onChange={(value) => setView(value as 'grid' | 'table')}
              options={[
                { value: 'grid', label: 'Grid' },
                { value: 'table', label: 'Table' },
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
              {selectMode ? 'Done selecting' : 'Select'}
            </Button>
            {advanced ? (
              <Button variant="secondary" type="button" onClick={clearFilters}>Clear filters</Button>
            ) : null}
          </>
        )}
      />

      <div className="relative min-w-0 w-full">
        <SectionOverlay show={list.isLoading} message="Loading exercises…" />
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
                        aria-label={`Select ${exercise.name}`}
                        onChange={() => toggle(exercise.id)}
                      />
                    ) : null}
                    <Badge tone={exercise.is_default ? 'neutral' : 'success'}>{exercise.is_default ? 'Library' : 'Mine'}</Badge>
                    {!exercise.is_active ? <Badge tone="warning">Inactive</Badge> : null}
                  </div>
                  {exercise.cover_url ? (
                    <img src={exercise.cover_url} alt={exercise.name} />
                  ) : (
                    <p>No cover image</p>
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
              {list.isFetching ? 'Loading…' : 'Load more'}
            </Button>
          </div>
        ) : null}

        {!list.isLoading && rows.length === 0 && (stats?.total ?? 0) > 0 ? (
          <EmptyState
            title="No exercises found"
            description="Try changing your search or filters to see more exercises."
            icon={QueueListIcon}
            actions={advanced ? <Button variant="secondary" type="button" onClick={clearFilters}>Reset filters</Button> : undefined}
          />
        ) : null}
        {!list.isLoading && rows.length === 0 && (stats?.total ?? 0) === 0 ? (
          <EmptyState title="No exercises found" description="Create your first exercise using the New Exercise button." icon={QueueListIcon} />
        ) : null}
      </div>

      {selected.length > 0 ? (
        <div className="flex flex-wrap items-center gap-2" role="toolbar" aria-label="Selected exercises">
          {selectedRows.some((row) => !row.is_active) ? (
            <Button variant="secondary" type="button" disabled={active.isPending} onClick={() => active.mutate({ ids: selected, isActive: true })}>
              Activate
            </Button>
          ) : null}
          {selectedRows.some((row) => row.is_active) ? (
            <Button variant="secondary" type="button" disabled={active.isPending} onClick={() => active.mutate({ ids: selected, isActive: false })}>
              Deactivate
            </Button>
          ) : null}
        </div>
      ) : null}

      <ExerciseFormModal
        idPrefix="physio-exercise"
        fields={createFields}
        onChange={setCreateFields}
        options={catalog}
        errors={errors}
        busy={save.isPending}
        title="Create exercise"
        subtitle="Create and organize exercises for your therapist library."
        dialogId="create-physio-exercise"
        open={createOpen}
        onClose={() => setCreateOpen(false)}
        withFiles
        submitLabel="Create exercise"
        busyLabel="Saving…"
        onSubmit={(files) => save.mutate({ id: null, fields: createFields, files })}
      />
      <ExerciseFormModal
        idPrefix="physio-edit-exercise"
        fields={editFields}
        onChange={setEditFields}
        options={catalog}
        legacy={editor.data?.legacy}
        errors={errors}
        busy={save.isPending}
        title="Edit exercise"
        subtitle="Update this exercise in your library."
        dialogId="physio-edit-exercise-library"
        open={editId !== null}
        onClose={() => setEditId(null)}
        submitLabel="Save changes"
        busyLabel="Saving…"
        onSubmit={() => save.mutate({ id: editId, fields: editFields, files: [] })}
      />
    </Page>
  );
}
