import { useEffect, useState } from 'react';
import { QueueListIcon } from '@heroicons/react/24/outline';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { BusyButton } from '../../components/loading/BusyButton';
import { FormModal } from '../../components/modal/FormModal';
import { AdminPageHeader } from '../../components/ui/AdminPageHeader';
import { EmptyState } from '../../components/ui/EmptyState';
import { Icon } from '../../components/ui/Icon';
import { PageFrame } from '../../components/ui/PageFrame';
import { api } from '../../lib/api/client';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { adminBundleStyles } from '../../lib/styles/registry';
import { usePageStyles } from '../../lib/styles/usePageStyles';
import { toast } from '../../lib/toast/toast';
import { ExerciseForm, blankExerciseFields, type ExerciseFields, type ExerciseOptions } from './ExerciseForm';

type Card = {
  id: string;
  name: string;
  is_active: boolean;
  is_default: boolean;
  body_area: string;
  difficulety_klevel: string;
  target_munscle: string;
  equipment_needed: string;
  images_count: number;
  cover_url: string | null;
};

type List = {
  data: Card[];
  meta: { current_page: number; last_page: number; per_page: number; total: number; has_more: boolean };
  stats?: { total: number; active: number; inactive: number; default_library: number; with_images: number; without_images: number };
  filterOptions?: { body_areas: string[]; difficulties: string[]; target_muscles: string[] };
};

const EMPTY_OPTIONS: ExerciseOptions = { therapists: [], body_areas: [], difficulties: [], target_muscles: [], not_specified: 'Not specified' };

export function ExercisesPage() {
  usePageMeta({ title: 'Exercises', breadcrumbs: [{ url: null, label: 'Exercises' }] });
  usePageStyles({ page: ['css/filament/Admin/Pages/exercises.css'], bundles: adminBundleStyles('Exercises') });

  const queryClient = useQueryClient();
  const [search, setSearch] = useState('');
  const [debounced, setDebounced] = useState('');
  const [bodyArea, setBodyArea] = useState('');
  const [difficulty, setDifficulty] = useState('');
  const [activeStatus, setActiveStatus] = useState('all');
  const [defaultFilter, setDefaultFilter] = useState('all');
  const [page, setPage] = useState(1);
  const [rows, setRows] = useState<Card[]>([]);
  const [createOpen, setCreateOpen] = useState(false);
  const [editId, setEditId] = useState<string | null>(null);

  useEffect(() => {
    const timer = window.setTimeout(() => setDebounced(search), 300);
    return () => window.clearTimeout(timer);
  }, [search]);

  useEffect(() => { setPage(1); }, [debounced, bodyArea, difficulty, activeStatus, defaultFilter]);

  const filters = { search: debounced, bodyArea, difficulty, activeStatus, defaultFilter, page };
  const list = useQuery({
    queryKey: queryKeys.admin.exercises(filters),
    queryFn: async () => (await api.get<List>('/admin/exercises', {
      params: { page, search: debounced, body_area: bodyArea, difficulty, active_status: activeStatus, default_filter: defaultFilter },
    })).data,
  });

  useEffect(() => {
    if (!list.data) return;
    setRows((current) => (list.data.meta.current_page === 1 ? list.data.data : [...current, ...list.data.data.filter((row) => !current.some((item) => item.id === row.id))]));
  }, [list.data]);

  const options = useQuery({
    queryKey: queryKeys.admin.exerciseOptions,
    queryFn: async () => (await api.get<{ data: ExerciseOptions }>('/admin/exercises/options')).data.data,
  });

  const stats = list.data?.stats;
  const filterOptions = list.data?.filterOptions;
  const filtered = debounced !== '' || bodyArea !== '' || difficulty !== '' || activeStatus !== 'all' || defaultFilter !== 'all';
  const refresh = () => { setPage(1); void queryClient.invalidateQueries({ queryKey: ['admin', 'exercises'] }); };

  return (
    <PageFrame>
      <div className="exercises-page">
        <AdminPageHeader title="Exercises - react" subtitle="Platform-wide exercise library. Filters and load-more fetch pages from the server." actions={
          <button type="button" className="pcd-btn pcd-btn--primary pcd-btn--section-edit" onClick={() => setCreateOpen(true)}>
            <Icon name="plus" className="pcd-icon pcd-icon--sm" />
            <span className="pcd-btn__label">Add exercise</span>
          </button>
        } />

        <section className="exercises-page__stats" aria-label="Exercise library statistics">
          <Stat label="Total exercises" value={stats?.total ?? 0} meta="All records in the library" />
          <Stat label="Active" value={stats?.active ?? 0} meta="Available for assignment" />
          <Stat label="Inactive" value={stats?.inactive ?? 0} meta="Hidden from active use" />
          <Stat label="Default library" value={stats?.default_library ?? 0} meta="Marked as default stock" />
          <Stat label="With images" value={stats?.with_images ?? 0} meta="At least one image attachment" />
          <Stat label="Without images" value={stats?.without_images ?? 0} meta="No cover image yet" />
        </section>

        <div className="exercises-page__filters" aria-label="Filter exercises">
          <div className="exercises-page__filter-search">
            <input type="search" className="exercises-page__filter-input" placeholder="Search name, area, muscle, equipment…" value={search} onChange={(event) => setSearch(event.target.value)} />
          </div>
          <div className="exercises-page__filter-row">
            <Filter label="Body area" value={bodyArea} onChange={setBodyArea} empty="All areas" values={filterOptions?.body_areas ?? []} />
            <Filter label="Difficulty" value={difficulty} onChange={setDifficulty} empty="All levels" values={filterOptions?.difficulties ?? []} />
            <label className="exercises-page__filter-field"><span className="exercises-page__filter-label">Status</span>
              <select className="exercises-page__filter-select" value={activeStatus} onChange={(event) => setActiveStatus(event.target.value)}>
                <option value="all">Active + inactive</option><option value="active">Active only</option><option value="inactive">Inactive only</option>
              </select>
            </label>
            <label className="exercises-page__filter-field"><span className="exercises-page__filter-label">Library type</span>
              <select className="exercises-page__filter-select" value={defaultFilter} onChange={(event) => setDefaultFilter(event.target.value)}>
                <option value="all">All types</option><option value="default">Default library</option><option value="custom">Non-default</option>
              </select>
            </label>
            <div className="exercises-page__filter-actions">
              <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" onClick={() => { setSearch(''); setBodyArea(''); setDifficulty(''); setActiveStatus('all'); setDefaultFilter('all'); }}><span className="pcd-btn__label">Clear filters</span></button>
            </div>
          </div>
          <p className="exercises-page__filter-summary">Showing <strong>{rows.length}</strong> displayed · <strong>{(list.data?.meta.total ?? 0).toLocaleString()}</strong> match filters · <strong>{(stats?.total ?? 0).toLocaleString()}</strong> total in library</p>
        </div>

        {rows.length > 0 && (
          <div className="exercises-page__cards-wrap">
            <ul className="exercises-page__card-grid">
              {rows.map((row) => (
                <li key={row.id} className="exercises-page__card">
                  <div className={`exercises-page__card-cover${row.cover_url ? ' exercises-page__card-cover--has-image' : ''}`}>
                    {row.cover_url ? <img className="exercises-page__card-cover-wrap" src={row.cover_url} alt={row.name} /> : <div className="exercises-page__card-cover-placeholder" aria-hidden="true"><span>No cover</span></div>}
                  </div>
                  <div className="exercises-page__card-top">
                    <h2 className="exercises-page__card-title">{row.name}</h2>
                    <div className="exercises-page__card-badges">
                      <span className={`exercises-page__badge ${row.is_active ? 'exercises-page__badge--success' : 'exercises-page__badge--muted'}`}>{row.is_active ? 'Active' : 'Inactive'}</span>
                      <span className={`exercises-page__badge ${row.is_default ? 'exercises-page__badge--neutral' : 'exercises-page__badge--outline'}`}>{row.is_default ? 'Default' : 'Custom'}</span>
                    </div>
                  </div>
                  <ul className="exercises-page__card-tags">
                    {row.body_area && <li className="exercises-page__tag">{row.body_area}</li>}
                    {row.difficulety_klevel && <li className="exercises-page__tag exercises-page__tag--accent">{row.difficulety_klevel}</li>}
                    {row.target_munscle && <li className="exercises-page__tag exercises-page__tag--subtle">{row.target_munscle}</li>}
                  </ul>
                  <dl className="exercises-page__card-meta">
                    {row.equipment_needed && <div className="exercises-page__meta-row"><dt>Equipment</dt><dd>{row.equipment_needed}</dd></div>}
                    <div className="exercises-page__meta-row"><dt>Images</dt><dd>{row.images_count}</dd></div>
                  </dl>
                  <div className="exercises-page__card-actions">
                    <PanelLink to={`/admin-dashboard/exercise-details?exercise=${encodeURIComponent(row.id)}`} className="pcd-btn pcd-btn--secondary pcd-btn--section-edit pcd-btn--compact">
                      <Icon name="eye" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">View</span>
                    </PanelLink>
                    <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--secondary-blue pcd-btn--section-edit pcd-btn--compact" onClick={() => setEditId(row.id)}>
                      <Icon name="pencil" className="pcd-icon pcd-icon--sm" /><span className="pcd-btn__label">Edit</span>
                    </button>
                  </div>
                </li>
              ))}
            </ul>
            {list.data?.meta.has_more && (
              <div className="exercises-page__load-more">
                <button type="button" className="pcd-btn pcd-btn--secondary pcd-btn--section-edit" disabled={list.isFetching} onClick={() => setPage((current) => current + 1)}>
                  <span className="pcd-btn__label">{list.isFetching ? 'Loading…' : 'Load more'}</span>
                </button>
              </div>
            )}
          </div>
        )}

        {!list.isLoading && rows.length === 0 && (
          <EmptyState icon={QueueListIcon} title={filtered || (stats?.total ?? 0) > 0 ? 'No exercises match' : 'No exercises yet'} description={filtered || (stats?.total ?? 0) > 0 ? 'Try clearing filters or changing your search.' : 'There are no exercises in the database yet.'} />
        )}

        <ExerciseModal open={createOpen} title="Add exercise" options={options.data ?? EMPTY_OPTIONS} onClose={() => setCreateOpen(false)} onSaved={refresh} />
        <ExerciseModal open={editId !== null} title="Edit exercise" exerciseId={editId} options={options.data ?? EMPTY_OPTIONS} onClose={() => setEditId(null)} onSaved={refresh} />
      </div>
    </PageFrame>
  );
}

function ExerciseModal({ open, title, exerciseId, options, onClose, onSaved }: { open: boolean; title: string; exerciseId?: string | null; options: ExerciseOptions; onClose: () => void; onSaved: () => void }) {
  const [fields, setFields] = useState<ExerciseFields>(blankExerciseFields(options.not_specified));
  const [errors, setErrors] = useState<Record<string, string>>({});
  const detail = useQuery({
    queryKey: queryKeys.admin.exercise(exerciseId ?? ''),
    enabled: open && exerciseId != null && exerciseId !== '',
    queryFn: async () => (await api.get<{ data: { edit: ExerciseFields; options: ExerciseOptions } }>(`/admin/exercises/${encodeURIComponent(exerciseId!)}`)).data.data,
  });
  useEffect(() => {
    if (!open) return;
    setErrors({});
    setFields(detail.data?.edit ?? blankExerciseFields(options.not_specified));
  }, [open, detail.data, options.not_specified]);

  const save = useMutation({
    mutationFn: async () => exerciseId
      ? api.put(`/admin/exercises/${encodeURIComponent(exerciseId)}`, fields)
      : api.post('/admin/exercises', fields),
    onSuccess: () => { toast({ title: exerciseId ? 'Exercise updated successfully' : 'Exercise created successfully', status: 'success' }); onClose(); onSaved(); },
    onError: (error) => setErrors(fieldErrors(error)),
  });
  const formOptions = detail.data?.options ?? options;

  return (
    <FormModal title={title} dialogId={exerciseId ? 'edit-exercise' : 'add-exercise'} open={open} locked={save.isPending} onClose={onClose}>
      <form className="tm-form-body" onSubmit={(event) => { event.preventDefault(); if (!event.currentTarget.reportValidity()) return; save.mutate(); }}>
        <ExerciseForm idPrefix={exerciseId ? 'edit' : 'create'} fields={fields} options={formOptions} errors={errors} mode={exerciseId ? 'edit' : 'create'} onChange={setFields} />
        <div className="tm-footer">
          <button type="button" className="tm-btn tm-btn--cancel" onClick={onClose}>Cancel</button>
          <button type="submit" className="tm-btn tm-btn--primary" disabled={save.isPending}><BusyButton busy={save.isPending} idleLabel="Save changes" busyLabel="Saving…" /></button>
        </div>
      </form>
    </FormModal>
  );
}

function Stat({ label, value, meta }: { label: string; value: number; meta: string }) {
  return <article className="exercises-page__stat-card"><p className="exercises-page__stat-label">{label}</p><p className="exercises-page__stat-value">{value.toLocaleString()}</p><p className="exercises-page__stat-meta">{meta}</p></article>;
}

function Filter({ label, value, onChange, empty, values }: { label: string; value: string; onChange: (value: string) => void; empty: string; values: string[] }) {
  return (
    <label className="exercises-page__filter-field">
      <span className="exercises-page__filter-label">{label}</span>
      <select className="exercises-page__filter-select" value={value} onChange={(event) => onChange(event.target.value)}>
        <option value="">{empty}</option>
        {values.map((item) => <option key={item} value={item}>{item}</option>)}
      </select>
    </label>
  );
}

function fieldErrors(error: unknown): Record<string, string> {
  if (!isAxiosError(error) || error.response?.status !== 422) {
    toast({ title: 'Something went wrong. Please try again.', status: 'danger' });
    return {};
  }
  const bag = error.response.data?.errors;
  if (!bag || typeof bag !== 'object') return {};
  const out: Record<string, string> = {};
  for (const [key, messages] of Object.entries(bag as Record<string, string[]>)) {
    if (typeof messages[0] === 'string') out[key] = messages[0];
  }
  toast({ title: 'Please fix the highlighted fields', body: Object.values(out).slice(0, 4).join('\n'), status: 'danger' });
  return out;
}
