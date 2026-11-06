import { ErrorState } from '@/components/common/ErrorState';
import { useEffect, useState } from 'react';
import { Icon, ListIcon, PlusIcon, SquarePenIcon } from '@/components/common/icons';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { FilterSelect } from '@/components/common/FilterSelect';
import { SearchInput } from '@/components/common/SearchInput';
import { FormModal } from '@/components/common/modal/FormModal';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { EmptyState } from '@/components/common/EmptyState';
import { MediaCard } from '@/components/common/MediaCard';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { StatCard, StatGrid } from '@/components/common/StatCard';
import { Toolbar } from '@/components/common/layout/Toolbar';
import { api } from '../../lib/api/client';
import { axiosFieldErrors } from '../../lib/api/errors';
import { queryKeys } from '../../lib/api/queryKeys';
import type { NumberedPageMeta } from '../../lib/api/types';
import { PanelLink } from '../../lib/navigation/PanelLink';
import { usePageMeta } from '../../lib/shell/pageMeta';
import { toast } from '../../lib/toast/toast';
import { ExerciseForm, blankExerciseFields, type ExerciseFields, type ExerciseOptions } from './ExerciseForm';
import { t } from '@/lib/i18n/t';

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
  meta: NumberedPageMeta & { has_more: boolean };
  stats?: { total: number; active: number; inactive: number; default_library: number; with_images: number; without_images: number };
  filterOptions?: { body_areas: string[]; difficulties: string[]; target_muscles: string[] };
};

const EMPTY_OPTIONS: ExerciseOptions = { therapists: [], body_areas: [], difficulties: [], target_muscles: [], not_specified: 'Not specified' };

export function ExercisesPage() {
  usePageMeta({ title: t('admin.exercises.exercises'), breadcrumbs: [{ url: null, label: t('admin.exercises.exercises') }] });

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

  const filterKey = JSON.stringify([debounced, bodyArea, difficulty, activeStatus, defaultFilter]);
  const [pageFilterKey, setPageFilterKey] = useState(filterKey);
  if (filterKey !== pageFilterKey) {
    setPageFilterKey(filterKey);
    setPage(1);
  }

  const filters = { search: debounced, bodyArea, difficulty, activeStatus, defaultFilter, page };
  const list = useQuery({
    queryKey: queryKeys.admin.exercises(filters),
    queryFn: async () => (await api.get<List>('/admin/exercises', {
      params: { page, search: debounced, body_area: bodyArea, difficulty, active_status: activeStatus, default_filter: defaultFilter },
    })).data,
  });

  const [mergedData, setMergedData] = useState<List | undefined>(undefined);
  if (list.data && list.data !== mergedData) {
    const next = list.data;
    setMergedData(next);
    setRows((current) => (next.meta.current_page === 1 ? next.data : [...current, ...next.data.filter((row) => !current.some((item) => item.id === row.id))]));
  }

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
        title={t('admin.exercises.exercises')}
        subtitle={t('admin.exercises.platform_wide_exercise_library_filters_and_load_more')}
        actions={<Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={() => setCreateOpen(true)}>{t('admin.exercises.add_exercise')}</Button>}
      />

      <StatGrid>
        <StatCard loading={list.isPending} label={t('admin.exercises.total_exercises')} value={(stats?.total ?? 0).toLocaleString()} delta={t('admin.exercises.all_records_in_the_library')} />
        <StatCard loading={list.isPending} label={t('admin.exercises.active')} value={(stats?.active ?? 0).toLocaleString()} delta={t('admin.exercises.available_for_assignment')} tone="success" />
        <StatCard loading={list.isPending} label={t('admin.exercises.inactive')} value={(stats?.inactive ?? 0).toLocaleString()} delta={t('admin.exercises.hidden_from_active_use')} />
        <StatCard loading={list.isPending} label={t('admin.exercises.default_library')} value={(stats?.default_library ?? 0).toLocaleString()} delta={t('admin.exercises.marked_as_default_stock')} />
        <StatCard loading={list.isPending} label={t('admin.exercises.with_images')} value={(stats?.with_images ?? 0).toLocaleString()} delta={t('admin.exercises.at_least_one_image_attachment')} />
        <StatCard loading={list.isPending} label={t('admin.exercises.without_images')} value={(stats?.without_images ?? 0).toLocaleString()} delta={t('admin.exercises.no_cover_image_yet')} />
      </StatGrid>

      <Toolbar
        search={<SearchInput value={search} placeholder={t('admin.exercises.search_name_area_muscle_equipment')} onChange={setSearch} />}
        filters={
          <>
            <FilterSelect label={t('admin.exercises.body_area')} value={bodyArea} options={[{ value: '', label: t('admin.exercises.all_areas') }, ...(filterOptions?.body_areas ?? []).map((value) => ({ value, label: value }))]} onChange={setBodyArea} />
            <FilterSelect label={t('admin.exercises.difficulty')} value={difficulty} options={[{ value: '', label: t('admin.exercises.all_levels') }, ...(filterOptions?.difficulties ?? []).map((value) => ({ value, label: value }))]} onChange={setDifficulty} />
            <FilterSelect
              label={t('admin.exercises.status')}
              value={activeStatus}
              options={[
                { value: 'all', label: t('admin.exercises.active_inactive') },
                { value: 'active', label: t('admin.exercises.active_only') },
                { value: 'inactive', label: t('admin.exercises.inactive_only') },
              ]}
              onChange={setActiveStatus}
            />
            <FilterSelect
              label={t('admin.exercises.library_type')}
              value={defaultFilter}
              options={[
                { value: 'all', label: t('admin.exercises.all_types') },
                { value: 'default', label: t('admin.exercises.default_library') },
                { value: 'custom', label: t('admin.exercises.non_default') },
              ]}
              onChange={setDefaultFilter}
            />
            {filtered ? (
              <Button variant="secondary" type="button" onClick={() => { setSearch(''); setBodyArea(''); setDifficulty(''); setActiveStatus('all'); setDefaultFilter('all'); }}>{t('admin.exercises.clear_filters')}</Button>
            ) : null}
          </>
        }
      />

      <p>{t('admin.exercises.showing')}<strong>{rows.length}</strong>{t('admin.exercises.displayed')}<strong>{(list.data?.meta.total ?? 0).toLocaleString()}</strong>{t('admin.exercises.match_filters')}<strong>{(stats?.total ?? 0).toLocaleString()}</strong>{t('admin.exercises.total_in_library')}</p>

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
                      <Badge tone={row.is_active ? 'success' : 'neutral'}>{row.is_active ? t('admin.exercises.active') : t('admin.exercises.inactive')}</Badge>
                      <Badge tone="neutral">{row.is_default ? t('admin.exercises.default') : t('admin.exercises.custom')}</Badge>
                    </>
                  )}
                  meta={(
                    <span className="flex flex-col gap-1">
                      <span>{[row.body_area, row.difficulety_klevel, row.target_munscle].filter(Boolean).join(' · ')}</span>
                      {row.equipment_needed ? <span>{t('admin.exercises.equipment')}{row.equipment_needed}</span> : null}
                      <span>{t('admin.exercises.images')}{row.images_count}</span>
                    </span>
                  )}
                />
                <span className="flex items-center gap-2">
                  <PanelLink to={`/admin-dashboard/exercise-details?exercise=${encodeURIComponent(row.id)}`}>{t('admin.exercises.view')}</PanelLink>
                  <Button variant="secondary" type="button" size="sm" icon={<Icon icon={SquarePenIcon} />} onClick={() => setEditId(row.id)}>{t('admin.exercises.edit')}</Button>
                </span>
              </div>
            ))}
          </div>
          {list.data?.meta.has_more ? (
            <Button variant="secondary" type="button" disabled={list.isFetching} onClick={() => setPage((current) => current + 1)}>{t('admin.exercises.load_more')}</Button>
          ) : null}
        </div>
      ) : null}

      {list.isError && rows.length === 0 ? (
        <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
      ) : !list.isLoading && rows.length === 0 ? (
        <EmptyState icon={ListIcon} title={filtered || (stats?.total ?? 0) > 0 ? t('admin.exercises.no_exercises_match') : t('admin.exercises.no_exercises_yet')} description={filtered || (stats?.total ?? 0) > 0 ? t('admin.exercises.try_clearing_filters_or_changing_your_search') : t('admin.exercises.there_are_no_exercises_in_the_database_yet')} />
      ) : null}

      <ExerciseModal open={createOpen} title={t('admin.exercises.add_exercise')} options={options.data ?? EMPTY_OPTIONS} onClose={() => setCreateOpen(false)} onSaved={refresh} />
      <ExerciseModal open={editId !== null} title={t('admin.exercises.edit_exercise')} exerciseId={editId} options={options.data ?? EMPTY_OPTIONS} onClose={() => setEditId(null)} onSaved={refresh} />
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
  const [synced, setSynced] = useState<{ open: boolean; data: typeof detail.data; notSpecified: string } | null>(null);
  if (synced === null || synced.open !== open || synced.data !== detail.data || synced.notSpecified !== options.not_specified) {
    setSynced({ open, data: detail.data, notSpecified: options.not_specified });
    if (open) {
      setErrors({});
      setFields(detail.data?.edit ?? blankExerciseFields(options.not_specified));
    }
  }

  const save = useMutation({
    mutationFn: async () => exerciseId
      ? api.put(`/admin/exercises/${encodeURIComponent(exerciseId)}`, fields)
      : api.post('/admin/exercises', fields),
    onSuccess: () => { toast({ title: exerciseId ? t('admin.exercises.exercise_updated_successfully') : t('admin.exercises.exercise_created_successfully'), status: 'success' }); onClose(); onSaved(); },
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
      busyLabel={t('admin.exercises.saving')}
      submitLabel={t('admin.exercises.save_changes')}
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
    toast({ title: t('admin.exercises.something_went_wrong_please_try_again'), status: 'danger' });
    return {};
  }
  toast({ title: t('admin.exercises.please_fix_the_highlighted_fields'), body: Object.values(out).slice(0, 4).join('\n'), status: 'danger' });
  return out;
}
