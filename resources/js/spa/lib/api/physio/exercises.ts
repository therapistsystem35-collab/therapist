import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { t, tChoice } from '../../i18n/t';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { mutationFailure, useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import type { NumberedPageMeta } from '../types';
import type {
  ExerciseAttachment,
  ExerciseCardBase,
  ExerciseChoiceOptions,
  ExerciseDetailValues,
  ExerciseLegacyChoices,
  ExerciseUsagePagination,
} from '../shared/exercises';

/**
 * Physio exercise library, details, session usage, pins and visibility (/api/physio/exercises;
 * PhysioExerciseController). Resources in app/Http/Resources/Physio/Exercises and app/Http/Resources/Exercises.
 * Every write refreshes the whole area. A refused pin or visibility change fails with the reason as `message`.
 */

export type PhysioExerciseCard = ExerciseCardBase & {
  is_own: boolean;
  can_toggle_active: boolean;
  can_edit: boolean;
  can_pin: boolean;
  can_delete: boolean;
  is_pinned: boolean;
  library_label: string | null;
  library_label_text: string | null;
};

/** PhysioExerciseDetailResource::catalog(). */
export type PhysioExerciseCatalog = ExerciseChoiceOptions & { legacy: ExerciseLegacyChoices; not_specified: string };

export type PhysioExerciseList = {
  data: PhysioExerciseCard[];
  meta: NumberedPageMeta & { has_more: boolean };
  /** Sent on an unfiltered first page, or with `with_stats`. */
  stats?: { total: number; myCustom: number; defaultLibrary: number };
  pinned_count: number;
  catalog: PhysioExerciseCatalog;
  filterOptions?: { target_muscles_by_body_area?: Record<string, string[]> };
};

export type PhysioExerciseFilters = {
  page: number;
  q: string;
  library_source: string;
  body_area: string;
  target_muscle: string;
  difficulty: string;
  active_status: string;
  sort: string;
};

/** The list filters a "matching filters" visibility change applies to. */
export type PhysioExerciseMatch = Omit<PhysioExerciseFilters, 'page' | 'sort'>;

/** The physio exercise form; the field names are the 422 keys. */
export type PhysioExerciseFields = ExerciseDetailValues & { is_active: boolean };

export type PhysioExerciseDetail = PhysioExerciseCard & {
  desc: string;
  instructions: string;
  body_area_label: string | null;
  difficulty_label: string | null;
  target_muscle_label: string | null;
  instruction_steps: string[];
  documents: ExerciseAttachment[];
  legacy: ExerciseLegacyChoices;
  catalog: PhysioExerciseCatalog;
  edit: PhysioExerciseFields;
};

export type PhysioExerciseUsageRow = {
  id: string;
  patient_name: string;
  date: string | null;
  date_iso: string | null;
  injury_title: string | null;
  injury_body_area: string | null;
  sets: number | null;
  reps: number | null;
  weight: number | null;
  weight_label: string;
  duration_seconds: number | null;
  duration_label: string;
  notes: string | null;
};

export type PhysioExerciseUsage = {
  rows: PhysioExerciseUsageRow[];
  pagination: ExerciseUsagePagination;
  stats: { total: number; unique_patients: number; unique_sessions: number; date_from: string | null; date_to: string | null };
  patient_filter_options: Array<{ id: string; label: string }>;
  injury_filter_options: Array<{ id: string; label: string }>;
};

export type PhysioExerciseUsageFilters = { page: number; search: string; patientId: string; injuryId: string; preset: string; from: string; to: string };

/** Rows a visibility change touches (or would touch, for a preview). */
export type ExerciseVisibilityChange = { default_count: number; custom_count: number; total: number; library_mode_changed: boolean };

const EXERCISES = '/physio/exercises';
const exerciseUrl = (id: string) => `${EXERCISES}/${encodeURIComponent(id)}`;
const refreshArea = [queryKeys.physio.exercisesRoot] as const;

const exerciseQuery = (id: string) => ({
  queryKey: queryKeys.physio.exercise(id),
  queryFn: async () => (await api.get<{ data: PhysioExerciseDetail }>(exerciseUrl(id))).data.data,
});

export function usePhysioExercises(filters: PhysioExerciseFilters, enabled = true) {
  return useQuery({
    queryKey: queryKeys.physio.exercises(filters),
    enabled,
    queryFn: async () => (await api.get<PhysioExerciseList>(EXERCISES, { params: filters })).data,
  });
}

/** Another therapist's own exercise is a 404. */
export function usePhysioExercise(id: string, enabled = true) {
  return useQuery({ ...exerciseQuery(id), enabled: enabled && id !== '' });
}

/** Loads one exercise for the edit form of a list row (cached like `usePhysioExercise`). */
export function useFetchPhysioExercise() {
  const queryClient = useQueryClient();
  return (id: string) => queryClient.fetchQuery(exerciseQuery(id));
}

export function usePhysioExerciseUsage(id: string, filters: PhysioExerciseUsageFilters, enabled = true) {
  return useQuery({
    queryKey: queryKeys.physio.exerciseUsage(id, filters),
    enabled: enabled && id !== '',
    queryFn: async () => (await api.get<{ data: PhysioExerciseUsage }>(`${exerciseUrl(id)}/usage`, {
      params: {
        page: filters.page,
        search: filters.search,
        patient_id: filters.patientId,
        injury_id: filters.injuryId,
        date_preset: filters.preset,
        date_from: filters.from,
        date_to: filters.to,
      },
    })).data.data,
  });
}

/**
 * Creates the exercise, then stores `files`. An attachment the server refuses after the save comes back
 * as `warning` and gets its own toast; the exercise stays saved.
 */
export function useCreatePhysioExercise() {
  return useApiMutation({
    mutationFn: async ({ files, ...fields }: PhysioExerciseFields & { files: File[] }) => {
      const body = new FormData();
      Object.entries(fields).forEach(([key, value]) => body.append(key, typeof value === 'boolean' ? (value ? '1' : '0') : value));
      files.forEach((file) => body.append('documents[]', file));
      const result = (await api.post<{ data: { id: string; name: string; warning: string | null } }>(EXERCISES, body)).data;
      if (result.data.warning) {
        toast({ title: t('physio.exercises.name_was_saved_but_an_attachment_failed', { name: result.data.name }), body: result.data.warning, status: 'danger' });
      }
      return result;
    },
    invalidates: refreshArea,
    success: ({ name }) => t('physio.exercises.name_was_saved', { name: name.trim() }),
    failure: t('physio.exercises.unable_to_save_exercise'),
    form: true,
  });
}

export function useUpdatePhysioExercise() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: PhysioExerciseFields & { id: string }) =>
      (await api.put<{ data: { name: string } }>(exerciseUrl(id), fields)).data,
    invalidates: refreshArea,
    success: ({ name }) => t('physio.exercises.name_was_saved', { name: name.trim() }),
    failure: t('physio.exercises.unable_to_save_exercise'),
    form: true,
  });
}

/** `name` is only for the toast. An exercise used in a session cannot be deleted (422 on `exercise`). */
export function useDeletePhysioExercise() {
  return useApiMutation({
    mutationFn: async ({ id }: { id: string; name: string }) =>
      (await api.delete<{ data: { deleted: true; name: string } }>(exerciseUrl(id))).data,
    invalidates: refreshArea,
    success: ({ name }) => t('physio.exercise_details.name_removed_from_library', { name }),
    failure: t('physio.exercise_details.could_not_delete_exercise'),
  });
}

/** Pins or unpins one of the therapist's own exercises (at most 15 pinned). `pinned` is the state before. */
export function useTogglePhysioExercisePin() {
  return useApiMutation({
    mutationFn: async ({ id }: { id: string; pinned: boolean }) =>
      (await api.post<{ data: { is_pinned: boolean; pinned_count: number } }>(`${exerciseUrl(id)}/pin`)).data.data,
    invalidates: refreshArea,
    success: ({ pinned }) => (pinned ? t('physio.exercises.exercise_unpinned') : t('physio.exercises.exercise_pinned')),
    failure: t('physio.exercises.could_not_update_pin'),
  });
}

/** One exercise, or the selected ones. A default exercise changes only this therapist's view of it. */
export function useSetPhysioExercisesActive() {
  return useApiMutation({
    mutationFn: async ({ ids, isActive }: { ids: string[]; isActive: boolean }) => {
      const answer = ids.length === 1
        ? await api.post<{ data: ExerciseVisibilityChange }>(`${exerciseUrl(ids[0])}/active`, { is_active: isActive })
        : await api.post<{ data: ExerciseVisibilityChange }>(`${EXERCISES}/active`, { ids, is_active: isActive });
      return answer.data.data;
    },
    invalidates: refreshArea,
    success: ({ ids, isActive }) => tChoice(isActive ? 'physio.exercise_visibility.done_activated' : 'physio.exercise_visibility.done_deactivated', ids.length, { count: ids.length }),
    failure: t('physio.exercise_visibility.update_failed'),
  });
}

/** Counts what activating or deactivating every match would change; a read, so no success toast. */
export function usePreviewPhysioExercisesActive() {
  return useMutation({
    mutationFn: async ({ match, isActive }: { match: PhysioExerciseMatch; isActive: boolean }) =>
      (await api.post<{ data: ExerciseVisibilityChange }>(`${EXERCISES}/active/preview`, { ...match, is_active: isActive })).data.data,
    onError: (error) => {
      const shown = mutationFailure(error, t('physio.exercise_visibility.preview_failed'), false);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
  });
}

/** `expected` is the previewed count the therapist confirmed; the toast reports it. */
export function useSetMatchingPhysioExercisesActive() {
  return useApiMutation({
    mutationFn: async ({ match, isActive }: { match: PhysioExerciseMatch; isActive: boolean; expected: number }) =>
      (await api.post<{ data: ExerciseVisibilityChange }>(`${EXERCISES}/active/filter`, { ...match, is_active: isActive })).data.data,
    invalidates: refreshArea,
    success: ({ isActive, expected }) => tChoice(isActive ? 'physio.exercise_visibility.done_activated' : 'physio.exercise_visibility.done_deactivated', expected, { count: expected }),
    failure: t('physio.exercise_visibility.update_failed'),
  });
}
