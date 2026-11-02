import { useEffect, useState } from 'react';
import { PencilSquareIcon, PlusIcon, QueueListIcon } from '../../components/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { FilterSelect } from '../../components/form/FilterSelect';
import { SearchInput } from '../../components/form/SearchInput';
import { FormModal } from '../../components/modal/FormModal';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { EmptyState } from '../../components/ui/EmptyState';
import { MediaCard } from '../../components/ui/MediaCard';
import { Page } from '../../components/ui/Page';
import { PageHeader } from '../../components/ui/PageHeader';
import { StatCard, StatGrid } from '../../components/ui/StatCard';
import { Toolbar } from '../../components/ui/Toolbar';
import { api } from '../../lib/api/client';
import { axiosFieldErrors } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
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
  const refresh = () => { setPage(1); void queryClient.invalidateQueries({ queryKey: queryKeys.admin.exercises({ search: '', bodyArea: '', difficulty: '', activeStatus: 'all', defaultFilter: 'all', page: 1 }).slice(0, 2) }); };

  return (
    <Page>
      <PageHeader
        title="Exercises"
        subtitle="Platform-wide exercise library. Filters and load-more fetch pages from the server."
        actions={<Button variant="primary" type="button" icon={<PlusIcon className="size-4 shrink-0" />} onClick={() => setCreateOpen(true)}>Add exercise</Button>}
      />

      <StatGrid>
        <StatCard label="Total exercises" value={(stats?.total ?? 0).toLocaleString()} delta="All records in the library" />
        <StatCard label="Active" value={(stats?.active ?? 0).toLocaleString()} delta="Available for assignment" tone="success" />
        <StatCard label="Inactive" value={(stats?.inactive ?? 0).toLocaleString()} delta="Hidden from active use" />
        <StatCard label="Default library" value={(stats?.default_library ?? 0).toLocaleString()} delta="Marked as default stock" />
        <StatCard label="With images" value={(stats?.with_images ?? 0).toLocaleString()} delta="At least one image attachment" />
        <StatCard label="Without images" value={(stats?.without_images ?? 0).toLocaleString()} delta="No cover image yet" />
      </StatGrid>

      <Toolbar
        search={<SearchInput value={search} placeholder="Search name, area, muscle, equipment…" onChange={setSearch} />}
        filters={
          <>
            <FilterSelect label="Body area" value={bodyArea} options={[{ value: '', label: 'All areas' }, ...(filterOptions?.body_areas ?? []).map((value) => ({ value, label: value }))]} onChange={setBodyArea} />
            <FilterSelect label="Difficulty" value={difficulty} options={[{ value: '', label: 'All levels' }, ...(filterOptions?.difficulties ?? []).map((value) => ({ value, label: value }))]} onChange={setDifficulty} />
            <FilterSelect
              label="Status"
              value={activeStatus}
              options={[
                { value: 'all', label: 'Active + inactive' },
                { value: 'active', label: 'Active only' },
                { value: 'inactive', label: 'Inactive only' },
              ]}
              onChange={setActiveStatus}
            />
            <FilterSelect
              label="Library type"
              value={defaultFilter}
              options={[
                { value: 'all', label: 'All types' },
                { value: 'default', label: 'Default library' },
                { value: 'custom', label: 'Non-default' },
              ]}
              onChange={setDefaultFilter}
            />
            {filtered ? (
              <Button variant="secondary" type="button" onClick={() => { setSearch(''); setBodyArea(''); setDifficulty(''); setActiveStatus('all'); setDefaultFilter('all'); }}>Clear filters</Button>
            ) : null}
          </>
        }
      />

      <p>
        Showing <strong>{rows.length}</strong> displayed · <strong>{(list.data?.meta.total ?? 0).toLocaleString()}</strong> match filters · <strong>{(stats?.total ?? 0).toLocaleString()}</strong> total in library
      </p>

      {rows.length > 0 ? (
        <div className="flex flex-col gap-4">
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            {rows.map((row) => (
              <div key={row.id} className="flex flex-col gap-2">
                <MediaCard
                  title={row.name}
                  image={row.cover_url ?? undefined}
                  badges={(
                    <>
                      <Badge tone={row.is_active ? 'success' : 'neutral'}>{row.is_active ? 'Active' : 'Inactive'}</Badge>
                      <Badge tone="neutral">{row.is_default ? 'Default' : 'Custom'}</Badge>
                    </>
                  )}
                  meta={(
                    <span className="flex flex-col gap-1">
                      <span>{[row.body_area, row.difficulety_klevel, row.target_munscle].filter(Boolean).join(' · ')}</span>
                      {row.equipment_needed ? <span>Equipment: {row.equipment_needed}</span> : null}
                      <span>Images: {row.images_count}</span>
                    </span>
                  )}
                />
                <span className="flex items-center gap-2">
                  <PanelLink to={`/admin-dashboard/exercise-details?exercise=${encodeURIComponent(row.id)}`}>View</PanelLink>
                  <Button variant="secondary" type="button" size="sm" icon={<PencilSquareIcon className="size-4 shrink-0" />} onClick={() => setEditId(row.id)}>Edit</Button>
                </span>
              </div>
            ))}
          </div>
          {list.data?.meta.has_more ? (
            <Button variant="secondary" type="button" disabled={list.isFetching} onClick={() => setPage((current) => current + 1)}>Load more</Button>
          ) : null}
        </div>
      ) : null}

      {!list.isLoading && rows.length === 0 ? (
        <EmptyState icon={QueueListIcon} title={filtered || (stats?.total ?? 0) > 0 ? 'No exercises match' : 'No exercises yet'} description={filtered || (stats?.total ?? 0) > 0 ? 'Try clearing filters or changing your search.' : 'There are no exercises in the database yet.'} />
      ) : null}

      <ExerciseModal open={createOpen} title="Add exercise" options={options.data ?? EMPTY_OPTIONS} onClose={() => setCreateOpen(false)} onSaved={refresh} />
      <ExerciseModal open={editId !== null} title="Edit exercise" exerciseId={editId} options={options.data ?? EMPTY_OPTIONS} onClose={() => setEditId(null)} onSaved={refresh} />
    </Page>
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
    <FormModal
      title={title}
      dialogId={exerciseId ? 'edit-movement' : 'add-movement'}
      open={open}
      locked={save.isPending}
      busy={save.isPending}
      busyLabel="Saving…"
      submitLabel="Save changes"
      onClose={onClose}
      onSubmit={() => save.mutate()}
    >
      <ExerciseForm idPrefix={exerciseId ? 'edit' : 'create'} fields={fields} options={formOptions} errors={errors} mode={exerciseId ? 'edit' : 'create'} onChange={setFields} />
    </FormModal>
  );
}

function fieldErrors(error: unknown): Record<string, string> {
  const out = axiosFieldErrors(error);
  if (!isAxiosError(error) || error.response?.status !== 422) {
    toast({ title: 'Something went wrong. Please try again.', status: 'danger' });
    return {};
  }
  toast({ title: 'Please fix the highlighted fields', body: Object.values(out).slice(0, 4).join('\n'), status: 'danger' });
  return out;
}
