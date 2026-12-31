import type { ExerciseCatalogData, PhysioExerciseCardData, PhysioExerciseDetailData, PhysioExerciseUsageData, PhysioExerciseUsageRowData } from '../generated/api';
import { useInfiniteQuery, useMutation, useQueryClient, type InfiniteData, type QueryKey } from '@tanstack/react-query';
import { t, tChoice } from '../../i18n/t';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { mutationFailure, useApiMutation } from '../mutation';
import { toFormData } from '../formData';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { PageMeta } from '../types';
import type {
  ExerciseDetailValues,
  ExerciseLegacyChoices,
} from '../shared/exercises';

/**
 * Physio exercise library, form, pins and visibility (/api/physio/exercises; PhysioExerciseController). One
 * exercise, its usage and delete are in lib/api/shared/exercises.ts. Shapes in
 * app/Http/Data/Physio/Exercises and app/Http/Data/Shared/Exercises (types generated).
 * Every write refreshes the whole area. A refused pin or visibility change fails with the reason as `message`.
 */

export type PhysioExerciseCard = PhysioExerciseCardData;

export type PhysioExerciseCatalog = Omit<ExerciseCatalogData, 'legacy'> & { legacy: ExerciseLegacyChoices };

export type PhysioExerciseList = {
  data: PhysioExerciseCard[];
  meta: PageMeta;
  /** Sent on an unfiltered first page, or with `with_stats`. */
  stats?: { total: number; myCustom: number; defaultLibrary: number };
  pinned_count: number;
  catalog: PhysioExerciseCatalog;
  filterOptions?: { target_muscles_by_body_area?: Record<string, string[]> };
};

export type PhysioExerciseFilters = {
  q: string;
  library_source: string;
  body_area: string;
  target_muscle: string;
  difficulty: string;
  active_status: string;
  sort: string;
  /** Ask for the library-wide stats on the first page, whatever the filters (the source tabs' counts). */
  withStats?: boolean;
};

/** The list filters a "matching filters" visibility change applies to. */
export type PhysioExerciseMatch = Omit<PhysioExerciseFilters, 'sort' | 'withStats'>;

/** The physio exercise form; the field names are the 422 keys. */
export type PhysioExerciseFields = ExerciseDetailValues & { is_active: boolean };

export type PhysioExerciseDetail = Omit<PhysioExerciseDetailData, 'legacy' | 'catalog'> & { legacy: ExerciseLegacyChoices; catalog: PhysioExerciseCatalog };

export type PhysioExerciseUsageRow = PhysioExerciseUsageRowData;

export type PhysioExerciseUsage = PhysioExerciseUsageData;

export type PhysioExerciseUsageFilters = { page: number; search: string; patientId: string; injuryId: string; preset: string; from: string; to: string };

/** Rows a visibility change touches (or would touch, for a preview). */
export type ExerciseVisibilityChange = { default_count: number; custom_count: number; total: number; library_mode_changed: boolean };

const EXERCISES = '/physio/exercises';
const exerciseUrl = (id: string) => apiUrl(EXERCISES, id);
const refreshArea = [queryKeys.physio.exercisesRoot] as const;

/**
 * One page per fetch; `fetchNextPage` adds the next, and a refresh reloads every loaded page.
 * `keep` (the session picker) fetches once and keeps the list: no refetch on mount or focus until a library write invalidates it.
 */
export function usePhysioExercises(filters: PhysioExerciseFilters, enabled = true, keep = false) {
  return useInfiniteQuery({
    queryKey: queryKeys.physio.exercises(filters),
    enabled,
    ...(keep ? { staleTime: Infinity, refetchOnWindowFocus: false } : {}),
    initialPageParam: 1,
    getNextPageParam: (last: PhysioExerciseList) => (last.meta.has_more ? last.meta.current_page + 1 : undefined),
    queryFn: async ({ pageParam, signal }) => {
      const { withStats, ...params } = filters;
      return (await api.get<PhysioExerciseList>(EXERCISES, { params: { ...params, page: pageParam, ...(withStats && pageParam === 1 ? { with_stats: 1 } : {}) }, signal })).data;
    },
  });
}

/**
 * Creates the exercise, then stores `files`. An attachment the server refuses after the save comes back
 * as `warning` and gets its own toast; the exercise stays saved.
 */
export function useCreatePhysioExercise() {
  return useApiMutation({
    mutationFn: async ({ files, ...fields }: PhysioExerciseFields & { files: File[] }) => {
      const result = (await api.post<{ data: { id: string; name: string; warning: string | null } }>(EXERCISES, toFormData({ ...fields, documents: files }))).data;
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

type ExerciseListInfinite = InfiniteData<PhysioExerciseList>;

/**
 * Flip pin on a card and park it at the pinned/unpinned boundary (end of the pinned block).
 * Prepending to index 0 shifts every other pinned card and makes their pins flash; boundary
 * insert leaves earlier pins in place — same path for pin and unpin.
 */
function withOptimisticPin(pages: PhysioExerciseList[], id: string, nextPinned: boolean): PhysioExerciseList[] {
  let moved: PhysioExerciseCard | null = null;
  const without = pages.map((page) => {
    const index = page.data.findIndex((row) => row.id === id);
    if (index < 0) {
      return page;
    }
    moved = { ...page.data[index], is_pinned: nextPinned };
    return { ...page, data: page.data.filter((row) => row.id !== id) };
  });
  if (moved === null) {
    return pages;
  }
  const head = without[0];
  if (head === undefined) {
    return pages;
  }
  const firstUnpinned = head.data.findIndex((row) => !row.is_pinned);
  const insertAt = firstUnpinned < 0 ? head.data.length : firstUnpinned;
  without[0] = {
    ...head,
    data: [...head.data.slice(0, insertAt), moved, ...head.data.slice(insertAt)],
    pinned_count: Math.max(0, head.pinned_count + (nextPinned ? 1 : -1)),
  };
  return without;
}

/** Pins or unpins one of the therapist's own exercises (at most 15 pinned). `pinned` is the state before. Optimistic: flips and reorders the open library lists, then refreshes. */
export function useTogglePhysioExercisePin() {
  const queryClient = useQueryClient();
  const failure = t('physio.exercises.could_not_update_pin');
  return useMutation({
    mutationFn: async ({ id }: { id: string; pinned: boolean }) =>
      (await api.post<{ data: { is_pinned: boolean; pinned_count: number } }>(`${exerciseUrl(id)}/pin`)).data.data,
    onMutate: async ({ id, pinned }) => {
      await queryClient.cancelQueries({ queryKey: queryKeys.physio.exercisesRoot });
      const previous = queryClient.getQueriesData<ExerciseListInfinite>({ queryKey: queryKeys.physio.exercisesRoot });
      const nextPinned = !pinned;
      queryClient.setQueriesData({ queryKey: queryKeys.physio.exercisesRoot }, (current) => {
        if (current === undefined || current === null || typeof current !== 'object' || !('pages' in current)) {
          return current;
        }
        const list = current as ExerciseListInfinite;
        if (!Array.isArray(list.pages)) {
          return current;
        }
        return { ...list, pages: withOptimisticPin(list.pages, id, nextPinned) };
      });
      return { previous };
    },
    onError: (error, _variables, context) => {
      for (const [key, data] of context?.previous ?? []) {
        queryClient.setQueryData(key as QueryKey, data);
      }
      const shown = mutationFailure(error, failure, false);
      if (shown !== null) {
        toast({ ...shown, status: 'danger' });
      }
    },
    onSuccess: (data, { pinned }) => {
      toast({ title: pinned ? t('physio.exercises.exercise_unpinned') : t('physio.exercises.exercise_pinned'), status: 'success' });
      // Keep the optimistic order; only sync the server pin count. A full list refetch reorders
      // other pins (name sort) and flashes every card.
      queryClient.setQueriesData({ queryKey: queryKeys.physio.exercisesRoot }, (current) => {
        if (current === undefined || current === null || typeof current !== 'object' || !('pages' in current)) {
          return current;
        }
        const list = current as ExerciseListInfinite;
        if (!Array.isArray(list.pages) || list.pages.length === 0) {
          return current;
        }
        return {
          ...list,
          pages: list.pages.map((page, index) => (index === 0 ? { ...page, pinned_count: data.pinned_count } : page)),
        };
      });
    },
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
  return useApiMutation({
    mutationFn: async ({ match, isActive }: { match: PhysioExerciseMatch; isActive: boolean }) =>
      (await api.post<{ data: ExerciseVisibilityChange }>(`${EXERCISES}/active/preview`, { ...match, is_active: isActive })).data.data,
    success: null,
    failure: t('physio.exercise_visibility.preview_failed'),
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
