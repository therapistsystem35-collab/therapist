import { useMemo, useState } from 'react';
import { Text } from '@/components/common/Text';
import { Badge } from '@/components/common/Badge';
import { Button, ButtonLink } from '@/components/common/Button';
import { DropdownMenu, DropdownMenuLinkItem } from '@/components/common/DropdownMenu';
import { EmptyState } from '@/components/common/EmptyState';
import { ErrorState } from '@/components/common/ErrorState';
import { FilterSelect } from '@/components/common/FilterSelect';
import { EllipsisVerticalIcon, EyeIcon, Icon, ListIcon, PlusIcon, SquarePenIcon } from '@/components/common/icons';
import { Page } from '@/components/common/layout/Page';
import { PageHeader } from '@/components/common/layout/PageHeader';
import { FilterBar } from '@/components/common/FilterBar';
import { PageSkeleton } from '@/components/common/PageSkeleton';
import { SummaryStrip } from '@/components/common/SummaryStrip';
import { MediaCard } from '@/components/common/MediaCard';
import { FormModal } from '@/components/common/modal/FormModal';
import { Tooltip } from '@/components/common/Tooltip';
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
import { ExerciseCoverPlaceholder } from '@/components/common/ExerciseCoverPlaceholder';
import { HoverPlayCover } from '@/components/common/HoverPlayCover';
import { formatCount } from '../../admin/analyticsFormat';

const NO_CHOICES = { body_areas: [], target_muscles: [], difficulties: [], legacy: {}, not_specified: 'Not specified' };
const NO_OPTIONS = { therapists: [], body_areas: [], difficulties: [], target_muscles: [], not_specified: 'Not specified' };

/** A stat label with its one-line caption (Filament's stat meta) as the hover title. */
const captioned = (label: string, caption: string) => <span title={caption}>{label}</span>;

/**
 * The exercise library of the admin: every exercise, stats, library type and owner, with filters and load more.
 * (The physio library is pages/physio/exercises/PhysioExercisesPage.)
 */
export function ExercisesPage({ panel }: { panel: Extract<ExercisePanel, 'admin'> }) {
  usePageMeta({
    title: t('admin.exercises.exercises'),
    breadcrumbs: [{ url: null, label: t('admin.exercises.exercises') }],
  });

  const [search, setSearch] = useState('');
  const [debounced] = useDebouncedValue(search);
  const [library, setLibrary] = useState('all');
  const [bodyArea, setBodyArea] = useState('');
  const [difficulty, setDifficulty] = useState('');
  const [status, setStatus] = useState('all');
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
        <Tooltip label={viewLabel}>
          <ButtonLink to={detailsUrl(row.id)} variant="ghost" size="sm" iconOnly icon={<Icon icon={EyeIcon} />}>
            {`${viewLabel} ${row.name}`}
          </ButtonLink>
        </Tooltip>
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
      </>
    );
  }

  /** The three classification chips in Filament's order: body area, difficulty, target muscle. */
  const tags = (row: AdminExerciseCard) => [
    { key: 'area', label: row.body_area_label, tone: 'neutral' as const },
    { key: 'difficulty', label: row.difficulty_label, tone: 'primary' as const },
    { key: 'muscle', label: row.target_muscle_label, tone: 'outline' as const },
  ].filter((tag) => tag.label);

  const statusOptions = [
    { value: 'all', label: t('admin.exercises.active_inactive') },
    { value: 'active', label: t('admin.exercises.active_only') },
    { value: 'inactive', label: t('admin.exercises.inactive_only') },
  ];

  return (
    <Page>
      <PageHeader
        title={t('admin.exercises.exercises')}
        subtitle={t('admin.exercises.platform_wide_exercise_library_filters_and_load_more')}
        actions={(
          <div className="flex flex-wrap items-center gap-2">
            <Button variant="primary" type="button" icon={<Icon icon={PlusIcon} />} onClick={openCreate}>
              {t('admin.exercises.add_exercise')}
            </Button>
            <DropdownMenu
              align="end"
              trigger={(
                <Button variant="ghost" size="sm" iconOnly type="button" aria-label={t('admin.exercises.exercise_actions')} icon={<EllipsisVerticalIcon aria-hidden="true" />}>{t('admin.exercises.exercise_actions')}</Button>
              )}
            >
              <DropdownMenuLinkItem>
                <PanelLink to="/admin-dashboard/exercise-library-import">{t('admin.exercise_library_import.library_import')}</PanelLink>
              </DropdownMenuLinkItem>
            </DropdownMenu>
          </div>
        )}
      />

      <SummaryStrip
        label={t('admin.exercises.exercises')}
        loading={list.isPending}
        items={[
          { label: captioned(t('admin.exercises.total_exercises'), t('admin.exercises.caption_total')), value: formatCount(stats?.total ?? 0) },
          { label: captioned(t('admin.exercises.active'), t('admin.exercises.caption_active')), value: formatCount(stats?.active ?? 0) },
          { label: captioned(t('admin.exercises.inactive'), t('admin.exercises.caption_inactive')), value: formatCount(stats?.inactive ?? 0) },
          { label: captioned(t('admin.exercises.default_library'), t('admin.exercises.caption_default')), value: formatCount(stats?.default_library ?? 0) },
          { label: captioned(t('admin.exercises.with_images'), t('admin.exercises.caption_with_images')), value: formatCount(stats?.with_images ?? 0) },
          { label: captioned(t('admin.exercises.without_images'), t('admin.exercises.caption_without_images')), value: formatCount(stats?.without_images ?? 0) },
        ]}
      />

      <FilterBar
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
                title={row.name}
                image={row.cover_url ? <HoverPlayCover key={row.cover_url} src={row.cover_url} /> : <ExerciseCoverPlaceholder />}
                badges={(
                  <>
                    <Badge tone={row.is_active ? 'success' : 'neutral'}>{row.is_active ? t('admin.exercises.active') : t('admin.exercises.inactive')}</Badge>
                    <Badge tone="neutral">{row.is_default ? t('admin.exercises.default') : t('admin.exercises.custom')}</Badge>
                  </>
                )}
                meta={(
                  <span className="flex flex-col gap-1">
                    {tags(row).length > 0 ? (
                      <span className="flex flex-wrap gap-1">
                        {tags(row).map((tag) => <Badge key={tag.key} tone={tag.tone}>{tag.label}</Badge>)}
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
