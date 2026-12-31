import type { AdminExerciseCardData, AdminExerciseDetailData, AdminExerciseOptionsData, AdminExerciseUsageData, AdminExerciseUsageRowData, ExerciseImportProgressData, ExerciseLibraryImportData } from '../generated/api';
import { keepPreviousData, useInfiniteQuery, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, PageMeta, Updated } from '../types';
import type {
  ExerciseChoiceOptions,
  ExerciseDetailValues,
} from '../shared/exercises';

/**
 * Admin exercise library and form (/api/admin/exercises; AdminExerciseController) and the library import
 * page (/api/admin/exercise-library-import; AdminExerciseLibraryImportController). One exercise, its usage
 * and delete are in lib/api/shared/exercises.ts. Shapes in app/Http/Data/Admin/Exercises and
 * app/Http/Data/Shared/Exercises (types generated). Every write refreshes the whole area.
 */

/** The catalog labels of the stored values (null when unset); the raw values stay the filter keys. */
export type AdminExerciseCard = AdminExerciseCardData;

export type AdminExerciseStats = {
  total: number;
  active: number;
  inactive: number;
  default_library: number;
  with_images: number;
  without_images: number;
};

export type AdminExerciseList = {
  data: AdminExerciseCard[];
  meta: PageMeta;
  stats?: AdminExerciseStats;
  filterOptions?: ExerciseChoiceOptions;
};

export type AdminExerciseFilters = { search: string; bodyArea: string; difficulty: string; activeStatus: string; defaultFilter: string };

/** The pickers of the exercise form. */
export type AdminExerciseOptions = AdminExerciseOptionsData;

/** The admin exercise form; the field names are the 422 keys (`creater_therapist_user_id` for the therapist). */
export type AdminExerciseFields = ExerciseDetailValues & {
  creater_type: string;
  creater_therapist_id: string;
  creater_other_label: string;
  is_active: boolean;
  is_default: boolean;
};

/** `created_at_label` is "M j, Y · H:i"; `exercise_number` is shown as "#N". */
export type AdminExerciseDetail = AdminExerciseDetailData;

export type AdminExerciseUsageRow = AdminExerciseUsageRowData;

export type AdminExerciseUsage = AdminExerciseUsageData;

export type AdminExerciseUsageFilters = { page: number; search: string; therapist: string };

export type LibraryImportProgress = ExerciseImportProgressData;

export type LibraryImportPage = ExerciseLibraryImportData;

export type LibraryWipeFilters = { active_status: string; body_area: string; target_muscle: string };

type LibraryJob = { kind: 'import' | 'backfill' | 'wipe'; queued: number; jobs: number };

const EXERCISES = '/admin/exercises';
const IMPORT = '/admin/exercise-library-import';
const exerciseUrl = (id: string) => apiUrl(EXERCISES, id);
const refreshArea = [queryKeys.admin.exercisesRoot] as const;

/** One page per fetch; `fetchNextPage` adds the next, and a refresh reloads every loaded page. */
export function useAdminExercises(filters: AdminExerciseFilters, enabled = true) {
  return useInfiniteQuery({
    queryKey: queryKeys.admin.exercises(filters),
    enabled,
    initialPageParam: 1,
    getNextPageParam: (last: AdminExerciseList) => (last.meta.has_more ? last.meta.current_page + 1 : undefined),
    queryFn: async ({ pageParam, signal }): Promise<AdminExerciseList> => (await api.get<AdminExerciseList>(EXERCISES, {
      params: {
        page: pageParam,
        search: filters.search,
        body_area: filters.bodyArea,
        difficulty: filters.difficulty,
        active_status: filters.activeStatus,
        default_filter: filters.defaultFilter,
      },
      signal,
    })).data,
  });
}

export function useAdminExerciseOptions(enabled = true) {
  return useQuery({
    queryKey: queryKeys.admin.exerciseOptions,
    enabled,
    queryFn: async ({ signal }) => (await api.get<{ data: AdminExerciseOptions }>(`${EXERCISES}/options`, { signal })).data.data,
  });
}

export function useCreateAdminExercise() {
  return useApiMutation({
    mutationFn: async (fields: AdminExerciseFields) => (await api.post<Created>(EXERCISES, fields)).data,
    invalidates: refreshArea,
    success: t('admin.exercises.exercise_created_successfully'),
    failure: t('admin.exercises.something_went_wrong_please_try_again'),
    form: true,
  });
}

export function useUpdateAdminExercise() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: AdminExerciseFields & { id: string }) => (await api.put<Updated>(exerciseUrl(id), fields)).data,
    invalidates: refreshArea,
    success: t('admin.exercises.exercise_updated_successfully'),
    failure: t('admin.exercises.something_went_wrong_please_try_again'),
    form: true,
  });
}

/** Polls every 5 s while a batch runs. The delete-by-name search narrows `exercises` only, so the rest stays while it loads. */
export function useExerciseLibraryImport(search: string) {
  return useQuery({
    queryKey: queryKeys.admin.exerciseImport(search),
    queryFn: async ({ signal }) => (await api.get<{ data: LibraryImportPage }>(IMPORT, { params: { q: search }, signal })).data.data,
    placeholderData: keepPreviousData,
    refetchInterval: (query) => (query.state.data?.progress.active ? 5000 : false),
  });
}

function libraryJobToast(job: LibraryJob): string {
  const replace = { count: job.queued, jobs: job.jobs };
  return job.queued === 0
    ? t(`admin.exercise_library_import.queued_${job.kind}_none`)
    : t(`admin.exercise_library_import.queued_${job.kind}`, replace);
}

/**
 * Queues an import, cover backfill or wipe; the toast says how much was queued. A running batch fails
 * with 409, a second job within a minute with 429.
 */
function useLibraryJob<TVariables>(mutationFn: (variables: TVariables) => Promise<LibraryJob>, form = false) {
  return useApiMutation({
    mutationFn,
    invalidates: refreshArea,
    success: (_variables, job) => libraryJobToast(job),
    failure: t('admin.exercise_library_import.library_job_failed'),
    form,
  });
}

/** Without a range every row of the Excel library is queued; a range that runs backwards is a 422 on `to_source_id`. */
export function useQueueLibraryImport() {
  return useLibraryJob(async (range: { from_source_id: number; to_source_id: number } | null) =>
    (await api.post<{ data: LibraryJob }>(IMPORT, range ?? {})).data.data, true);
}

export function useQueueCoverBackfill() {
  return useLibraryJob(async () => (await api.post<{ data: LibraryJob }>(`${IMPORT}/backfill`)).data.data);
}

/** Session-linked exercises are always kept. */
export function useWipeExercises() {
  return useLibraryJob(async (body: { wipe_all: true } | ({ wipe_all: false } & LibraryWipeFilters)) =>
    (await api.post<{ data: LibraryJob }>(`${IMPORT}/wipe`, body)).data.data);
}

/** How many exercises a wipe would delete; a read, so no success toast and nothing to refresh. */
export function useExerciseWipePreview() {
  return useApiMutation({
    mutationFn: async ({ wipeAll, filters }: { wipeAll: boolean; filters: LibraryWipeFilters }) =>
      (await api.get<{ data: { count: number } }>(`${IMPORT}/wipe-preview`, { params: { wipe_all: wipeAll ? 1 : 0, ...filters } })).data.data.count,
    success: null,
    failure: t('admin.exercise_library_import.library_job_failed'),
  });
}

/** `name` is only for the toast. An exercise used in a session is a 422 on `exercise_id`. */
export function useDeleteExerciseByName() {
  return useApiMutation({
    mutationFn: async ({ id }: { id: string; name: string }) =>
      (await api.delete<{ data: { deleted: true; name: string } }>(`${IMPORT}/exercises`, { data: { exercise_id: id } })).data,
    invalidates: refreshArea,
    success: ({ name }) => t('admin.exercise_library_import.name_and_attachments_removed', { name }),
    failure: t('admin.exercise_library_import.cannot_delete_exercise'),
    form: true,
  });
}
