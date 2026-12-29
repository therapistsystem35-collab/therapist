import { useListState } from '@/lib/admin/listState';
import { useMemo, useState } from 'react';
import { Text } from '@/components/common/Text';
import { Badge } from '@/components/common/Badge';
import { Button } from '@/components/common/Button';
import { AdminStatCard } from '@/components/common/admin/AdminStatCard';
import { StatusBadge } from '@/components/common/admin/StatusBadge';
import { IconButton, IconButtonLink } from '@/components/common/IconButton';
import { StatGrid } from '@/components/common/StatCard';
import { DropdownMenu, DropdownMenuLinkItem } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { FilterSelect } from '@/components/common/FilterSelect';
import { CircleCheckIcon, CircleMinusIcon, DumbbellIcon, EllipsisVerticalIcon, EyeIcon, EyeOffIcon, Icon, ImageIcon, LayersIcon, ListIcon, PlusIcon, SquarePenIcon } from '@/components/common/icons';
import { Cluster } from '@/components/common/layout/layout';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { FilterBar } from '@/components/common/FilterBar';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { MediaCard } from '@/components/common/MediaCard';
import { NoImageTile } from '@/components/common/ExerciseCoverPlaceholder';
import { FormModal } from '@/components/common/modal/FormModal';
import { useAdminExerciseOptions, useAdminExercises, type AdminExerciseCard } from '@/lib/api/admin/exercises';
import { useFetchExercise, type ExercisePanel } from '@/lib/api/shared/exercises';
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
  useCreateExercise,
  useUpdateExercise,
  type ExerciseFormTarget,
  type ExerciseFormValues,
} from './ExerciseFormFields';
import { HoverPlayCover } from '@/components/common/HoverPlayCover';
import { formatCount } from '@/lib/admin/format';

const NO_CHOICES = { body_areas: [], target_muscles: [], difficulties: [], legacy: {}, not_specified: 'Not specified' };
const NO_OPTIONS = { therapists: [], body_areas: [], difficulties: [], target_muscles: [], not_specified: 'Not specified' };

/**
 * The exercise library of the admin: every exercise, stats, library type and owner, with filters and load more.
 * (The physio library is pages/physio/exercises/PhysioExercisesPage.)
 */
export function ExercisesPage({ panel }: { panel: Extract<ExercisePanel, 'admin'> }) {
  usePageMeta({
    title: t('admin.exercises.exercises'),
    breadcrumbs: [{ url: null, label: t('admin.exercises.exercises') }],
  });

  const [search, setSearch] = useListState('search', '');
  const [debounced] = useDebouncedValue(search);
  const [library, setLibrary] = useListState('library', 'all');
  const [bodyArea, setBodyArea] = useListState('bodyArea', '');
  const [difficulty, setDifficulty] = useListState('difficulty', '');
  const [status, setStatus] = useListState('status', 'all');
  const [loadingEdit, setLoadingEdit] = useState<string | null>(null);

  const list = useAdminExercises({ search: debounced, bodyArea, difficulty, activeStatus: status, defaultFilter: library });
  const adminOptions = useAdminExerciseOptions();

  // The first page carries the stats and filter options; the last carries the running total.
  const pages = list.data?.pages;
  const tail = pages?.[pages.length - 1];
  const rows = useMemo<AdminExerciseCard[]>(() => {
    const seen = new Set<string>();
    return (pages ?? []).flatMap((loaded) => loaded.data).filter((row) => !seen.has(row.id) && seen.add(row.id));
  }, [pages]);

  const stats = list.data?.pages[0]?.stats;
  const choices = list.data?.pages[0]?.filterOptions ?? NO_CHOICES;
  const libraryTotal = stats?.total ?? 0;
  const activeCount = [debounced !== '', bodyArea !== '', difficulty !== '', status !== 'all', library !== 'all'].filter(Boolean).length;
  const filtered = debounced !== '' || bodyArea !== '' || difficulty !== '' || status !== 'all' || library !== 'all';

  const clearFilters = () => {
    setSearch('');
    setLibrary('all');
    setBodyArea('');
    setDifficulty('');
    setStatus('all');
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
    const target = adminFormTarget(null, adminOptions.data ?? NO_OPTIONS);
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

  const detailsUrl = (id: string) => `/admin-dashboard/exercise-details?exercise=${encodeURIComponent(id)}`;

  function rowActions(row: AdminExerciseCard) {
    const viewLabel = t('admin.exercises.view');
    const editLabel = t('admin.exercises.edit');
    const editName = `${editLabel} ${row.name}`;

    return (
      <>
        <IconButtonLink to={detailsUrl(row.id)} label={`${viewLabel} ${row.name}`} icon={<Icon icon={EyeIcon} />} />
        <IconButton type="button" label={editName} icon={<Icon icon={SquarePenIcon} />} busy={loadingEdit === row.id} onClick={() => openEdit(row.id)} />
      </>
    );
  }

  /** The three classification chips in Filament's order: body area, difficulty, target muscle. One chip style for all of them; state is the StatusBadge. */
  const tags = (row: AdminExerciseCard) => [
    { key: 'area', label: row.body_area_label },
    { key: 'difficulty', label: row.difficulty_label },
    { key: 'muscle', label: row.target_muscle_label },
  ].filter((tag) => tag.label);

  const statusOptions = [
    { value: 'all', label: t('admin.exercises.active_inactive') },
    { value: 'active', label: t('admin.exercises.active_only') },
    { value: 'inactive', label: t('admin.exercises.inactive_only') },
  ];

  return (
    <Page>
      <PageHeader
        layout="admin"
        title={t('admin.exercises.exercises')}
        subtitle={t('admin.exercises.exercise_library_subtitle')}
        actions={(
          <Cluster>
            <DropdownMenu
              align="end"
              trigger={(
                <Button variant="ghost" iconOnly type="button" hitArea="sm" aria-label={t('admin.exercises.exercise_actions')} icon={<EllipsisVerticalIcon aria-hidden="true" />}>{t('admin.exercises.exercise_actions')}</Button>
              )}
            >
              <DropdownMenuLinkItem>
                <PanelLink to="/admin-dashboard/exercise-library-import">{t('admin.exercise_library_import.library_import')}</PanelLink>
              </DropdownMenuLinkItem>
            </DropdownMenu>
            <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>
              {t('admin.exercises.add_exercise')}
            </Button>
          </Cluster>
        )}
      />

      <section aria-label={t('admin.exercises.exercises')}>
        <StatGrid columns="auto">
          <AdminStatCard tone="primary" icon={<Icon icon={DumbbellIcon} />} label={t('admin.exercises.total_exercises')} helper={t('admin.exercises.caption_total')} value={formatCount(stats?.total ?? 0)} loading={list.isPending} />
          <AdminStatCard tone="success" icon={<Icon icon={CircleCheckIcon} />} label={t('admin.exercises.active')} helper={t('admin.exercises.caption_active')} value={formatCount(stats?.active ?? 0)} loading={list.isPending} />
          <AdminStatCard icon={<Icon icon={CircleMinusIcon} />} label={t('admin.exercises.inactive')} helper={t('admin.exercises.caption_inactive')} value={formatCount(stats?.inactive ?? 0)} loading={list.isPending} />
          <AdminStatCard tone="primary" icon={<Icon icon={LayersIcon} />} label={t('admin.exercises.default_library')} helper={t('admin.exercises.caption_default')} value={formatCount(stats?.default_library ?? 0)} loading={list.isPending} />
          <AdminStatCard tone="primary" icon={<Icon icon={ImageIcon} />} label={t('admin.exercises.with_images')} helper={t('admin.exercises.caption_with_images')} value={formatCount(stats?.with_images ?? 0)} loading={list.isPending} />
          <AdminStatCard tone="warning" icon={<Icon icon={EyeOffIcon} />} label={t('admin.exercises.without_images')} helper={t('admin.exercises.caption_without_images')} value={formatCount(stats?.without_images ?? 0)} loading={list.isPending} />
        </StatGrid>
      </section>

      <FilterBar
        appearance="admin"
        activeCount={activeCount}
        search={{ value: search, onChange: setSearch, placeholder: t('admin.exercises.search_name_area_muscle_equipment') }}
        active={filtered}
        onClear={clearFilters}
        busy={list.isFetching}
        filters={(
          <>
            <FilterSelect
              label={t('admin.exercises.body_area')}
              value={bodyArea}
              onChange={setBodyArea}
              options={[{ value: '', label: t('admin.exercises.all_areas') }, ...choices.body_areas]}
            />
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
        )}
      />

      <Text>{t('admin.exercises.showing')}<strong>{rows.length}</strong>{t('admin.exercises.displayed')}<strong>{formatCount(tail?.meta.total ?? 0)}</strong>{t('admin.exercises.match_filters')}<strong>{formatCount(libraryTotal)}</strong>{t('admin.exercises.total_in_library')}</Text>

      <div className="flex flex-col gap-4 min-w-0 w-full">
        {list.isPending ? <PageSkeleton variant="list" /> : null}

        {rows.length > 0 ? (
          <div className="grid gap-3 grid-cols-2 md:grid-cols-4 lg:grid-cols-5">
            {rows.map((row) => (
              <MediaCard
                key={row.id}
                size="sm"
                clampTitle
                fill
                title={row.name}
                image={row.cover_url ? <HoverPlayCover key={row.cover_url} src={row.cover_url} /> : <NoImageTile label={t('admin.exercises.no_image')} />}
                badges={(
                  <>
                    <StatusBadge status={row.is_active ? 'active' : 'inactive'} />
                    <Badge tone="neutral">{row.is_default ? t('admin.exercises.default') : t('admin.exercises.custom')}</Badge>
                  </>
                )}
                meta={(
                  <span className="flex flex-col gap-1">
                    {tags(row).length > 0 ? (
                      <span className="flex flex-wrap gap-1">
                        {tags(row).map((tag) => <Badge key={tag.key} tone="neutral">{tag.label}</Badge>)}
                      </span>
                    ) : null}
                    {row.equipment_needed ? <Text as="span" tone="inherit">{t('admin.exercises.equipment')}{row.equipment_needed}</Text> : null}
                    <Text as="span" tone="inherit">{t('admin.exercises.images')}{row.images_count}</Text>
                  </span>
                )}
                actions={rowActions(row)}
              />
            ))}
          </div>
        ) : null}

        {list.hasNextPage ? (
          <div className="flex justify-center">
            <Button variant="secondary" type="button" disabled={list.isFetching} onClick={() => void list.fetchNextPage()}>
              {t('admin.exercises.load_more')}
            </Button>
          </div>
        ) : null}

        {list.isError && rows.length === 0 ? (
          <ErrorState onRetry={() => void list.refetch()} retrying={list.isFetching} />
        ) : !list.isLoading && rows.length === 0 ? (
          <EmptyState
            icon={ListIcon}
            title={filtered || libraryTotal > 0 ? t('admin.exercises.no_exercises_match') : t('admin.exercises.no_exercises_yet')}
            description={filtered || libraryTotal > 0 ? t('admin.exercises.try_clearing_filters_or_changing_your_search') : t('admin.exercises.there_are_no_exercises_in_the_database_yet')}
          />
        ) : null}
      </div>

      <FormModal
        title={t('admin.exercises.add_exercise')}
        subtitle={t('admin.exercises.add_exercise_subtitle')}
        dialogId="add-movement"
        size="lg"
        busyLabel={t('admin.exercises.saving')}
        submitLabel={t('admin.exercises.save_changes')}
        {...create.modal}
      >
        {create.target ? (
          <ExerciseFormFields panel={panel} idPrefix="create" mode="create" fields={create.fields} target={create.target} errors={create.errors} onChange={create.set} />
        ) : null}
      </FormModal>
      <FormModal
        title={t('admin.exercises.edit_exercise')}
        subtitle={t('admin.exercises.edit_exercise_subtitle')}
        dialogId="edit-movement"
        size="lg"
        busyLabel={t('admin.exercises.saving')}
        submitLabel={t('admin.exercises.save_changes')}
        {...edit.modal}
      >
        {edit.target ? (
          <ExerciseFormFields panel={panel} idPrefix="edit" mode="edit" fields={edit.fields} target={edit.target} errors={edit.errors} onChange={edit.set} />
        ) : null}
      </FormModal>
    </Page>
  );
}
