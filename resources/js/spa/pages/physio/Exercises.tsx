import { useEffect, useMemo, useState } from 'react';
import { EllipsisVerticalIcon, QueueListIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { SectionOverlay } from '../../components/loading/SectionOverlay';
import { DropdownMenu } from '../../components/laralcn/DropdownMenu';
import { Icon } from '../../components/ui/Icon';
import { EmptyState } from '../../components/ui/EmptyState';
import { api } from '../../lib/api/client';
import { axiosFieldErrors, axiosMessage } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { physioBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import { ExerciseFormModal, blankExerciseFields, type ExerciseFields, type ExerciseOption } from './ExerciseForm';

type Card = {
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
  data: Card[];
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

function dots(level: string): number {
  return ({ beginner: 1, easy: 2, intermediate: 3, advanced: 4, expert: 5 } as Record<string, number>)[level.toLowerCase()] || 0;
}

function activeTitle(exercise: Card): string {
  if (exercise.is_default) return exercise.is_active ? 'Hide from your library and the assign picker. Existing sessions are not affected.' : 'Show in your library and the assign picker again.';
  return exercise.is_active ? 'Mark inactive. Existing sessions are not affected.' : 'Mark active again.';
}

export function ExercisesPage() {
  usePageMeta({ title: 'Exercises', breadcrumbs: [{ url: null, label: 'Exercises' }] });
  usePageStyles({ page: ['css/filament/Physio/Pages/exercises.css'], bundles: physioBundleStyles('Exercises') });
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
  const [filtersOpen, setFiltersOpen] = useState(false);
  const [selectMode, setSelectMode] = useState(false);
  const [page, setPage] = useState(1);
  const [rows, setRows] = useState<Card[]>([]);
  const [selected, setSelected] = useState<string[]>([]);
  const [menuOpen, setMenuOpen] = useState(false);
  const [createOpen, setCreateOpen] = useState(false);
  const [createFields, setCreateFields] = useState<ExerciseFields>(blankExerciseFields());
  const [editId, setEditId] = useState<string | null>(null);
  const [editFields, setEditFields] = useState<ExerciseFields>(blankExerciseFields());
  const [errors, setErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(search), 200);
    return () => window.clearTimeout(timer);
  }, [search]);
  useEffect(() => { setPage(1); setRows([]); }, [debounced, source, bodyArea, muscle, difficulty, status, sort]);

  const params = { page, q: debounced, library_source: source, body_area: bodyArea, target_muscle: muscle, difficulty, active_status: status, sort };
  const list = useQuery({
    queryKey: queryKeys.physio.exercises(params),
    queryFn: async () => (await api.get<List>('/physio/exercises', { params })).data,
  });
  const editor = useQuery({
    queryKey: queryKeys.physio.exercise(editId ?? ''),
    queryFn: async () => (await api.get<{ data: { edit: ExerciseFields; legacy: ExerciseFields } }>(`/physio/exercises/${encodeURIComponent(editId ?? '')}`)).data.data,
    enabled: editId !== null,
  });
  useEffect(() => { if (editor.data) setEditFields(editor.data.edit); }, [editor.data]);
  useEffect(() => {
    if (!list.data) return;
    setRows((current) => (list.data.meta.current_page === 1 ? list.data.data : [...current, ...list.data.data.filter((row) => !current.some((item) => item.id === row.id))]));
  }, [list.data]);

  const catalog = list.data?.catalog ?? EMPTY_CATALOG;
  const stats = list.data?.stats;
  const muscles = useMemo(() => {
    const grouped = list.data?.filterOptions?.target_muscles_by_body_area?.[bodyArea];
    return bodyArea && grouped ? catalog.target_muscles.filter((option) => grouped.includes(option.value)) : catalog.target_muscles;
  }, [bodyArea, catalog.target_muscles, list.data]);
  const pinsAtLimit = (list.data?.pinned_count ?? 0) >= 15;
  const advanced = bodyArea !== '' || muscle !== '' || difficulty !== '' || status !== 'active' || sort !== 'name' || debounced !== '';

  const refresh = () => { setPage(1); setRows([]); void queryClient.invalidateQueries({ queryKey: ['physio', 'exercises'] }); };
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
      toast({ title: warning ? `${name} was saved, but an attachment failed` : `${name} was saved.`, body: warning ?? undefined, status: warning ? 'danger' : 'success' });
      setCreateOpen(false);
      setEditId(null);
      setErrors({});
      setCreateFields(blankExerciseFields());
      refresh();
    },
    onError: (error) => { setErrors(axiosFieldErrors(error)); toast({ title: 'Unable to save exercise', body: axiosMessage(error), status: 'danger' }); },
  });
  const pin = useMutation({
    mutationFn: async (id: string) => (await api.post<{ data: { is_pinned: boolean } }>(`/physio/exercises/${encodeURIComponent(id)}/pin`)).data.data,
    onSuccess: (result, id) => { setRows((current) => current.map((row) => (row.id === id ? { ...row, is_pinned: result.is_pinned } : row))); void queryClient.invalidateQueries({ queryKey: ['physio', 'exercises'] }); },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });
  const active = useMutation({
    mutationFn: async ({ id, ids, isActive }: { id?: string; ids?: string[]; isActive: boolean }) => {
      if (id) return api.post(`/physio/exercises/${encodeURIComponent(id)}/active`, { is_active: isActive });
      return api.post('/physio/exercises/active', { ids, is_active: isActive });
    },
    onSuccess: () => { setSelected([]); refresh(); },
    onError: (error) => toast({ title: axiosMessage(error), status: 'danger' }),
  });

  const toggle = (id: string) => setSelected((current) => (current.includes(id) ? current.filter((item) => item !== id) : [...current, id]));
  const selectedRows = rows.filter((row) => selected.includes(row.id));
  const chips = [
    debounced && { key: 'search', label: `Search: ${debounced}` },
    source !== 'all' && { key: 'source', label: source === 'mine' ? 'My exercises' : 'Default library' },
    bodyArea && { key: 'body', label: `Area: ${labelOf(catalog.body_areas, bodyArea)}` },
    muscle && { key: 'muscle', label: `Muscle: ${labelOf(catalog.target_muscles, muscle)}` },
    difficulty && { key: 'difficulty', label: `Difficulty: ${labelOf(catalog.difficulties, difficulty)}` },
    sort !== 'name' && { key: 'sort', label: sort === 'recent' ? 'Recently added' : 'Difficulty sort' },
  ].filter(Boolean) as { key: string; label: string }[];

  const clearChip = (key: string) => {
    if (key === 'search') setSearch('');
    if (key === 'source') setSource('all');
    if (key === 'body') setBodyArea('');
    if (key === 'muscle') setMuscle('');
    if (key === 'difficulty') setDifficulty('');
    if (key === 'sort') setSort('name');
  };

  const cardActions = (exercise: Card) => (
    <div className="exercise-card__footer">
      {exercise.can_edit && <button type="button" className="exercise-card__action" onClick={() => { setErrors({}); setEditId(exercise.id); }}>Edit</button>}
      {!exercise.can_edit && exercise.is_default && exercise.can_toggle_active && (
        <button type="button" className="exercise-card__action" disabled={active.isPending} title={activeTitle(exercise)} aria-pressed={exercise.is_active} onClick={() => active.mutate({ id: exercise.id, isActive: !exercise.is_active })}>{exercise.is_active ? 'Deactivate' : 'Activate'}</button>
      )}
      <PanelLink className="exercise-card__icon-btn" to={`/physio-dashboard/exercises/details?exercise=${encodeURIComponent(exercise.id)}`} aria-label={`View ${exercise.name}`} title="View"><Icon name="eye" className="exercise-card__icon" /></PanelLink>
      {(exercise.can_pin || (exercise.can_edit && exercise.can_toggle_active)) && (
        <div className="exercise-card__more">
          <DropdownMenu className="exercise-card__menu" align="end" trigger={<button type="button" className="exercise-card__icon-btn" aria-label="Exercise actions"><svg className="exercise-card__icon" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.6" /><circle cx="12" cy="12" r="1.6" /><circle cx="19" cy="12" r="1.6" /></svg></button>}>
            {(close) => (
              <>
                {exercise.can_pin && <button type="button" role="menuitem" className="exercise-card__menu-item" disabled={pin.isPending || (!exercise.is_pinned && pinsAtLimit)} title={exercise.is_pinned ? 'Unpin exercise' : pinsAtLimit ? 'Maximum 15 pinned exercises' : 'Pin exercise'} onClick={() => { close(); pin.mutate(exercise.id); }}>{exercise.is_pinned ? 'Unpin' : 'Pin'}</button>}
                {exercise.can_edit && exercise.can_toggle_active && <button type="button" role="menuitem" className="exercise-card__menu-item" disabled={active.isPending} title={activeTitle(exercise)} onClick={() => { close(); active.mutate({ id: exercise.id, isActive: !exercise.is_active }); }}>{exercise.is_active ? 'Deactivate' : 'Activate'}</button>}
              </>
            )}
          </DropdownMenu>
        </div>
      )}
    </div>
  );

  return (
    <div className="exercises-page exercises-library-page">
      <div className="exercises-page__library-island">
        <header className="exercises-page__header">
          <div className="exercises-page__header-row">
            <div className="exercises-page__header-copy">
              <h1 className="exercises-page__title">Exercises</h1>
              <p className="exercises-page__intro">Manage your exercise library and assign to patients.</p>
            </div>
            <div className="exercises-page__header-actions">
              <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={() => { setErrors({}); setCreateFields(blankExerciseFields()); setCreateOpen(true); }}><Icon name="plus" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">New exercise</span></button>
              <div className="exercises-page__menu">
                <button type="button" className="exercises-page__menu-btn" aria-expanded={menuOpen} aria-haspopup="menu" aria-label="Exercise actions" onClick={() => setMenuOpen((open) => !open)}><EllipsisVerticalIcon className="pcd-icon pcd-icon--md" aria-hidden="true" /></button>
                {menuOpen && <div className="exercises-page__menu-panel" role="menu"><PanelLink to="/physio-dashboard/settings?section=exercises" className="exercises-page__menu-item" role="menuitem" onClick={() => setMenuOpen(false)}>Manage library</PanelLink></div>}
              </div>
            </div>
          </div>
        </header>
        <section className="exercises-filters" aria-label="Filter exercises">
          <div className="exercises-filters__sources">
            <div className="exercises-filters__pills" role="tablist" aria-label="Library source">
              {([['all', 'All', stats?.total], ['mine', 'My exercises', stats?.myCustom], ['default', 'Default library', stats?.defaultLibrary]] as const).map(([value, label, count]) => (
                <button key={value} type="button" className={`exercises-filters__pill${source === value ? ' is-on' : ''}`} role="tab" aria-selected={source === value} onClick={() => setSource(value)}>{label} · <span>{Number(count || 0).toLocaleString()}</span></button>
              ))}
            </div>
            <div className="exercises-filters__source-end">
              <div className="exercises-filters__view" role="group" aria-label="Exercise layout">
                <button type="button" className={`exercises-filters__view-btn${view === 'grid' ? ' is-on' : ''}`} aria-pressed={view === 'grid'} aria-label="Grid view" onClick={() => setView('grid')}><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M4 4h7v7H4V4zm9 0h7v7h-7V4zM4 13h7v7H4v-7zm9 0h7v7h-7v-7z" /></svg></button>
                <button type="button" className={`exercises-filters__view-btn${view === 'table' ? ' is-on' : ''}`} aria-pressed={view === 'table'} aria-label="Table view" onClick={() => setView('table')}><svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M4 5h16v3H4V5zm0 5.5h16v3H4v-3zM4 16h16v3H4v-3z" /></svg></button>
              </div>
              <button type="button" className="exercises-filters__toggle" aria-expanded={filtersOpen} aria-controls="exercises-filter-form" onClick={() => setFiltersOpen((open) => !open)}>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" /></svg>
                <span>Filters</span>
                {advanced && <span className="exercises-filters__toggle-dot" />}
              </button>
            </div>
          </div>
          <div id="exercises-filter-form" className={`exercises-filters__form${filtersOpen ? ' is-open' : ''}`}>
            <div className="filter-search exercises-filters__search"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10.5 4a6.5 6.5 0 1 1 0 13a6.5 6.5 0 0 1 0-13Zm0-2a8.5 8.5 0 1 0 5.33 15.13l4.02 4.02l1.41-1.41l-4.02-4.02A8.5 8.5 0 0 0 10.5 2Z" /></svg><input type="search" placeholder="Search exercises" value={search} autoComplete="off" onChange={(event) => setSearch(event.target.value)} /></div>
            <label className="exercises-filters__field"><span className="exercises-filters__select-label">Body area</span><select className="filter-select" value={bodyArea} onChange={(event) => { setBodyArea(event.target.value); setMuscle(''); }}><option value="">Body area</option>{catalog.body_areas.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</select></label>
            <label className="exercises-filters__field"><span className="exercises-filters__select-label">Target muscle</span><select className="filter-select" value={muscle} onChange={(event) => setMuscle(event.target.value)}><option value="">Target muscle</option>{muscles.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</select></label>
            <label className="exercises-filters__field"><span className="exercises-filters__select-label">Difficulty</span><select className="filter-select" value={difficulty} onChange={(event) => setDifficulty(event.target.value)}><option value="">Difficulty</option>{catalog.difficulties.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</select></label>
            <label className="exercises-filters__field"><span className="exercises-filters__select-label">Status</span><select className="filter-select" value={status} onChange={(event) => setStatus(event.target.value)}><option value="active">Active only</option><option value="all">Active + inactive</option><option value="inactive">Inactive only</option></select></label>
            <label className="exercises-filters__field"><span className="exercises-filters__select-label">Sort</span><select className="filter-select" value={sort} onChange={(event) => setSort(event.target.value)}><option value="name">Name A–Z</option><option value="difficulty">Difficulty</option><option value="recent">Recently added</option></select></label>
            <button type="button" className={`exercises-filters__select-btn${selectMode ? ' is-on' : ''}`} aria-pressed={selectMode} onClick={() => { setSelectMode((on) => !on); setSelected([]); }}>{selectMode ? 'Done selecting' : 'Select'}</button>
          </div>
          {chips.length > 0 && <div className="exercises-filters__chips">{chips.map((chip) => <button key={chip.key} type="button" className="exercise-filter-chip" onClick={() => clearChip(chip.key)}><span>{chip.label}</span><span aria-hidden="true">×</span></button>)}<button type="button" className="exercise-filter-chip exercise-filter-chip--clear" onClick={() => { setSearch(''); setSource('all'); setBodyArea(''); setMuscle(''); setDifficulty(''); setStatus('active'); setSort('name'); }}>Clear all</button></div>}
        </section>
        <div className="exercise-cards-container tl-loading-section-anchor tl-loading-section-anchor--min">
          <SectionOverlay show={list.isLoading} message="Loading exercises…" />
          {view === 'grid' && rows.length > 0 && (
            <div className="exercise-grid">
              {rows.map((exercise) => (
                <div key={exercise.id} className={`exercise-card${exercise.is_default ? ' exercise-card--default-library' : ''}${!exercise.is_default && !exercise.is_active ? ' exercise-card--inactive-own' : ''}${!exercise.is_active ? ' exercises-page__card--inactive' : ''}${selected.includes(exercise.id) ? ' exercises-page__card--selected' : ''}`} data-exercise-id={exercise.id}>
                  <div className={`exercise-card-image${exercise.cover_url ? ' exercise-card-image--has-cover' : ''}`}>
                    {exercise.can_toggle_active && selectMode && <label className="exercises-page__card-check exercise-card__check"><input className="exercise-card__check-input" type="checkbox" checked={selected.includes(exercise.id)} aria-label={`Select ${exercise.name}`} onChange={() => toggle(exercise.id)} /><span className="exercise-card__check-face" aria-hidden="true" /></label>}
                    <span className={`exercise-card__badge ${exercise.is_default ? 'exercise-card__badge--library' : 'exercise-card__badge--mine'}`}>{exercise.is_default ? 'Library' : 'Mine'}</span>
                    {exercise.cover_url ? <img className="exercise-card-cover-wrap" src={exercise.cover_url} alt={exercise.name} /> : <span className="exercise-card__play" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M9.2 7.4v9.2l8.2-4.6-8.2-4.6z" /></svg></span>}
                  </div>
                  <div className="exercise-card-content">
                    <h2 className="exercise-name">{exercise.name}</h2>
                    {(exercise.target_munscle || exercise.body_area) && <p className="exercise-card__meta">{exercise.target_munscle && <button type="button" className="exercise-card__meta-btn" onClick={() => setMuscle(exercise.target_munscle)}>{labelOf(catalog.target_muscles, exercise.target_munscle)}</button>}{exercise.target_munscle && exercise.body_area && ' · '}{exercise.body_area && <span>{labelOf(catalog.body_areas, exercise.body_area)}</span>}</p>}
                    {(exercise.difficulety_klevel || !exercise.is_active) && <div className="exercise-card__level">{exercise.difficulety_klevel && <span className="exercise-card__dots" aria-hidden="true">{[1, 2, 3, 4, 5].map((dot) => <span key={dot} className={`exercise-card__dot${dots(exercise.difficulety_klevel) >= dot ? ' is-on' : ''}`} />)}</span>}{exercise.difficulety_klevel && <span className="exercise-card__level-label">{labelOf(catalog.difficulties, exercise.difficulety_klevel)}</span>}{!exercise.is_active && <span className="exercise-card__inactive">Inactive</span>}</div>}
                  </div>
                  {cardActions(exercise)}
                </div>
              ))}
            </div>
          )}
          {view === 'table' && rows.length > 0 && (
            <div className="exercise-table-wrap">
              <table className="exercise-table">
                <thead><tr><th className="exercise-table__check-col" scope="col"><span className="sr-only">Select</span></th><th scope="col">Exercise</th><th scope="col">Target muscle</th><th scope="col">Difficulty</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                  {rows.map((exercise) => (
                    <tr key={exercise.id} className={`${!exercise.is_active ? 'exercises-page__card--inactive' : ''}${selected.includes(exercise.id) ? ' exercises-page__card--selected' : ''}`}>
                      <td className="exercise-table__check-col">{exercise.can_toggle_active && selectMode && <label className="exercise-table__check exercise-card__check"><input className="exercise-card__check-input" type="checkbox" checked={selected.includes(exercise.id)} aria-label={`Select ${exercise.name}`} onChange={() => toggle(exercise.id)} /><span className="exercise-card__check-face" aria-hidden="true" /></label>}</td>
                      <td><div className="exercise-table__name"><span className="exercise-table__title">{exercise.name}</span></div></td>
                      <td>{exercise.target_munscle ? <button type="button" className="exercise-card__meta-btn" onClick={() => setMuscle(exercise.target_munscle)}>{labelOf(catalog.target_muscles, exercise.target_munscle)}</button> : '—'}</td>
                      <td>{exercise.difficulety_klevel ? labelOf(catalog.difficulties, exercise.difficulety_klevel) : '—'}</td>
                      <td>{exercise.is_active ? 'Active' : 'Inactive'}</td>
                      <td><div className="exercise-table__actions">{cardActions(exercise)}</div></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          {list.data?.meta.has_more && <div className="exercise-load-more"><button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" disabled={list.isFetching} onClick={() => setPage((current) => current + 1)}><span className="pcd-btn__label">{list.isFetching ? 'Loading…' : 'Load more'}</span></button></div>}
          {!list.isLoading && rows.length === 0 && (stats?.total ?? 0) > 0 && <EmptyState title="No exercises found" description="Try changing your search or filters to see more exercises." icon={QueueListIcon} actions={advanced ? <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => { setSearch(''); setSource('all'); setBodyArea(''); setMuscle(''); setDifficulty(''); setStatus('active'); setSort('name'); }}><span className="pcd-btn__label">Reset filters</span></button> : undefined} />}
          {!list.isLoading && rows.length === 0 && (stats?.total ?? 0) === 0 && <EmptyState title="No exercises found" description="Create your first exercise using the New Exercise button." icon={QueueListIcon} />}
        </div>
        {selected.length > 0 && (
          <div className="exercises-selection-actions" role="toolbar" aria-label="Selected exercises">
            {selectedRows.some((row) => !row.is_active) && <button type="button" className="exercises-selection-actions__btn" disabled={active.isPending} title="Activate selected" aria-label="Activate selected" onClick={() => active.mutate({ ids: selected, isActive: true })}><Icon name="check" className="exercises-selection-actions__icon" /><span>Activate</span></button>}
            {selectedRows.some((row) => row.is_active) && <button type="button" className="exercises-selection-actions__btn exercises-selection-actions__btn--off" disabled={active.isPending} title="Deactivate selected" aria-label="Deactivate selected" onClick={() => active.mutate({ ids: selected, isActive: false })}><Icon name="x-mark" className="exercises-selection-actions__icon" /><span>Deactivate</span></button>}
          </div>
        )}
      </div>
      <ExerciseFormModal idPrefix="physio-exercise" fields={createFields} onChange={setCreateFields} options={catalog} errors={errors} busy={save.isPending} title="Create exercise" subtitle="Create and organize exercises for your therapist library." dialogId="create-physio-exercise" open={createOpen} onClose={() => setCreateOpen(false)} withFiles submitLabel="Create exercise" busyLabel="Saving…" onSubmit={(files) => save.mutate({ id: null, fields: createFields, files })} />
      <ExerciseFormModal idPrefix="physio-edit-exercise" fields={editFields} onChange={setEditFields} options={catalog} legacy={editor.data?.legacy} errors={errors} busy={save.isPending} title="Edit exercise" subtitle="Update this exercise in your library." dialogId="physio-edit-exercise-library" open={editId !== null} onClose={() => setEditId(null)} submitLabel="Save changes" busyLabel="Saving…" onSubmit={() => save.mutate({ id: editId, fields: editFields, files: [] })} />
    </div>
  );
}
