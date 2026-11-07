import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { axiosFieldErrors } from '../errors';
import { mutationFailure, useApiMutation, type FieldErrors } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, LabeledOption, NamedOption, NumberedPageMeta, Updated } from '../types';
import type {
  ExerciseAttachment,
  ExerciseCardBase,
  ExerciseChoiceOptions,
  ExerciseDetailValues,
  ExerciseOption,
  ExerciseUsagePagination,
} from '../shared/exercises';

/**
 * Admin exercise library and form (/api/admin/exercises; AdminExerciseController) and the library import
 * page (/api/admin/exercise-library-import; AdminExerciseLibraryImportController). One exercise, its usage
 * and delete are in lib/api/shared/exercises.ts. Resources in app/Http/Resources/Admin/Exercises and
 * app/Http/Resources/Exercises. Every write refreshes the whole area.
 */

export type AdminExerciseCard = ExerciseCardBase & {
  images_count: number;
  documents_count: number;
  can_delete: boolean;
  creater_owner_label: string | null;
};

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
  meta: NumberedPageMeta & { has_more: boolean };
  stats?: AdminExerciseStats;
  filterOptions?: ExerciseChoiceOptions;
};

type AdminExerciseListAnswer = Omit<AdminExerciseList, 'filterOptions'> & {
  filterOptions?: { body_areas: string[]; difficulties: string[]; target_muscles: string[] };
};

export type AdminExerciseFilters = { search: string; bodyArea: string; difficulty: string; activeStatus: string; defaultFilter: string; page: number };

/** AdminExerciseOptionsResource: the pickers of the exercise form. */
export type AdminExerciseOptions = ExerciseChoiceOptions & {
  therapists: LabeledOption[];
  not_specified: string;
};

/** The admin exercise form; the field names are the 422 keys (`creater_therapist_user_id` for the therapist). */
export type AdminExerciseFields = ExerciseDetailValues & {
  creater_type: string;
  creater_therapist_id: string;
  creater_other_label: string;
  is_active: boolean;
  is_default: boolean;
};

export type AdminExerciseDetail = AdminExerciseCard & {
  desc: string;
  instructions: string;
  instruction_steps: string[];
  created_at: string | null;
  updated_at: string | null;
  owner_label: string | null;
  documents: ExerciseAttachment[];
  edit: AdminExerciseFields;
  options: AdminExerciseOptions;
};

export type AdminExerciseUsageRow = { therapist_name: string; date: string | null };

export type AdminExerciseUsage = {
  rows: AdminExerciseUsageRow[];
  pagination: ExerciseUsagePagination;
  stats: { total: number; unique_sessions: number; unique_patients: number };
  therapist_filter_options: LabeledOption[];
};

export type AdminExerciseUsageFilters = { page: number; search: string; therapist: string };

export type LibraryImportProgress = { active: boolean; percent: number; processed: number; total: number; label: string; kind: string };

/** ExerciseLibraryImportResource. */
export type LibraryImportPage = {
  progress: LibraryImportProgress;
  body_areas: string[];
  target_muscles: string[];
  exercises: NamedOption[];
};

export type LibraryWipeFilters = { active_status: string; body_area: string; target_muscle: string };

type LibraryJob = { kind: 'import' | 'backfill' | 'wipe'; queued: number; jobs: number };

const EXERCISES = '/admin/exercises';
const IMPORT = '/admin/exercise-library-import';
const exerciseUrl = (id: string) => apiUrl(EXERCISES, id);
const refreshArea = [queryKeys.admin.exercisesRoot] as const;

/** The list filters come as the stored values (ListExerciseLibraryAction), which are also their labels. */
const valueOptions = (values: string[]): ExerciseOption[] => values.map((value) => ({ value, label: value }));

export function useAdminExercises(filters: AdminExerciseFilters, enabled = true) {
  return useQuery({
    queryKey: queryKeys.admin.exercises(filters),
    enabled,
    queryFn: async (): Promise<AdminExerciseList> => {
      const { filterOptions, ...list } = (await api.get<AdminExerciseListAnswer>(EXERCISES, {
        params: {
          page: filters.page,
          search: filters.search,
          body_area: filters.bodyArea,
          difficulty: filters.difficulty,
          active_status: filters.activeStatus,
          default_filter: filters.defaultFilter,
        },
      })).data;
      return filterOptions === undefined ? list : {
        ...list,
        filterOptions: {
          body_areas: valueOptions(filterOptions.body_areas),
          difficulties: valueOptions(filterOptions.difficulties),
          target_muscles: valueOptions(filterOptions.target_muscles),
        },
      };
    },
  });
}

export function useAdminExerciseOptions(enabled = true) {
  return useQuery({
    queryKey: queryKeys.admin.exerciseOptions,
    enabled,
    queryFn: async () => (await api.get<{ data: AdminExerciseOptions }>(`${EXERCISES}/options`)).data.data,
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

/** Polls every 5 s while a batch runs. */
export function useExerciseLibraryImport(search: string) {
  return useQuery({
    queryKey: queryKeys.admin.exerciseImport(search),
    queryFn: async () => (await api.get<{ data: LibraryImportPage }>(IMPORT, { params: { q: search } })).data.data,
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
 * Queues an import, cover backfill or wipe. The toast says how much was queued, so this is not a
 * `useApiMutation` (its toast cannot read the answer). A running batch fails with 409, a second job
 * within a minute with 429.
 */
function useLibraryJob<TVariables>(mutationFn: (variables: TVariables) => Promise<LibraryJob>, form = false) {
  const queryClient = useQueryClient();
  const mutation = useMutation({
    mutationFn,
    onSuccess: (job) => {
      toast({ title: libraryJobToast(job), status: 'success' });
      for (const queryKey of refreshArea) void queryClient.invalidateQueries({ queryKey });
    },
    onError: (error) => {
      const shown = mutationFailure(error, t('admin.exercise_library_import.library_job_failed'), form);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
  });

  return { ...mutation, fieldErrors: form ? axiosFieldErrors(mutation.error) : ({} as FieldErrors) };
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
  return useMutation({
    mutationFn: async ({ wipeAll, filters }: { wipeAll: boolean; filters: LibraryWipeFilters }) =>
      (await api.get<{ data: { count: number } }>(`${IMPORT}/wipe-preview`, { params: { wipe_all: wipeAll ? 1 : 0, ...filters } })).data.data.count,
    onError: (error) => {
      const shown = mutationFailure(error, t('admin.exercise_library_import.library_job_failed'), false);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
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
