import { useQuery, useQueryClient, type QueryKey } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { toFormData } from '../formData';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Deleted, Option, RangePageMeta } from '../types';
import type { AdminExerciseDetail, AdminExerciseUsage, AdminExerciseUsageFilters } from '../admin/exercises';
import type { PhysioExerciseDetail, PhysioExerciseUsage, PhysioExerciseUsageFilters } from '../physio/exercises';

/**
 * What the admin and physio exercise areas share (lib/api/admin/exercises.ts, lib/api/physio/exercises.ts):
 * the card and form shapes, one exercise with its session usage and delete (/api/{panel}/exercises/{exercise}),
 * and its attachments (/api/{panel}/exercises/{exercise}/documents; ExerciseDocumentResource). Every write
 * refreshes the panel's whole exercise area.
 */

export type ExercisePanel = 'admin' | 'physio';

export type ExerciseOption = Option;

export type ExerciseChoiceOptions = { body_areas: ExerciseOption[]; target_muscles: ExerciseOption[]; difficulties: ExerciseOption[] };

export type ExerciseChoiceKey = 'target_munscle' | 'body_area' | 'difficulety_klevel';

/** A stored choice that is not in its catalog, kept selectable when the exercise is edited. */
export type ExerciseLegacyChoices = Partial<Record<ExerciseChoiceKey, string>>;

/** The exercise fields admin and physio edit alike; the names are the API's (and its 422 keys). */
export type ExerciseDetailValues = {
  name: string;
  desc: string;
  instructions: string;
  video_url: string;
  target_munscle: string;
  body_area: string;
  difficulety_klevel: string;
  equipment_needed: string;
};

/** ExerciseCardResource: the card fields both panels get. */
export type ExerciseCardBase = {
  id: string;
  name: string;
  is_active: boolean;
  is_default: boolean;
  body_area: string;
  target_munscle: string;
  difficulety_klevel: string;
  equipment_needed: string;
  video_url: string;
  cover_url: string | null;
};

export type ExerciseAttachment = {
  id: string;
  url: string | null;
  file_name: string;
  file_type: string;
  file_size: string;
  category: string;
  is_image: boolean;
  is_pdf: boolean;
};

/** The session usage table of one exercise; `capped` is set when `full_total` matching rows exceed the page cap. */
export type ExerciseUsagePagination = RangePageMeta & { capped: boolean; full_total: number };

type PanelShapes = {
  admin: { detail: AdminExerciseDetail; usage: AdminExerciseUsage; usageFilters: AdminExerciseUsageFilters };
  physio: { detail: PhysioExerciseDetail; usage: PhysioExerciseUsage; usageFilters: PhysioExerciseUsageFilters };
};

/** One exercise as the panel's details page and edit form get it; with a union panel, either shape. */
export type ExerciseDetail<P extends ExercisePanel = ExercisePanel> = PanelShapes[P]['detail'];
export type ExerciseUsage<P extends ExercisePanel = ExercisePanel> = PanelShapes[P]['usage'];
export type ExerciseUsageFilters<P extends ExercisePanel = ExercisePanel> = PanelShapes[P]['usageFilters'];

/** The admin detail carries the form `options`; the physio one its `catalog`. */
export const isAdminExercise = (detail: ExerciseDetail): detail is AdminExerciseDetail => 'options' in detail;

export const exercisesRoot = (panel: ExercisePanel) => (panel === 'admin' ? queryKeys.admin.exercisesRoot : queryKeys.physio.exercisesRoot);

const exerciseUrl = (panel: ExercisePanel, id: string) => apiUrl(`/${panel}/exercises`, id);

const exerciseKey = (panel: ExercisePanel, id: string) => (panel === 'admin' ? queryKeys.admin.exercise(id) : queryKeys.physio.exercise(id));

const usageRequest: { [P in ExercisePanel]: (id: string, filters: ExerciseUsageFilters<P>) => { queryKey: QueryKey; params: Record<string, string | number> } } = {
  admin: (id, filters) => ({
    queryKey: queryKeys.admin.exerciseUsage(id, filters),
    params: { page: filters.page, search: filters.search, therapist_id: filters.therapist },
  }),
  physio: (id, filters) => ({
    queryKey: queryKeys.physio.exerciseUsage(id, filters),
    params: {
      page: filters.page,
      search: filters.search,
      patient_id: filters.patientId,
      injury_id: filters.injuryId,
      date_preset: filters.preset,
      date_from: filters.from,
      date_to: filters.to,
    },
  }),
};

const exerciseQuery = <P extends ExercisePanel>(panel: P, id: string) => ({
  queryKey: exerciseKey(panel, id),
  queryFn: async ({ signal }: { signal: AbortSignal }) => (await api.get<{ data: ExerciseDetail<P> }>(exerciseUrl(panel, id), { signal })).data.data,
});

/** A physio asking for another therapist's own exercise gets a 404. */
export function useExercise<P extends ExercisePanel>(panel: P, id: string) {
  return useQuery({ ...exerciseQuery(panel, id), enabled: id !== '' });
}

/** Loads one exercise for the edit form of a list row (cached like `useExercise`). */
export function useFetchExercise<P extends ExercisePanel>(panel: P) {
  const queryClient = useQueryClient();
  return (id: string) => queryClient.fetchQuery(exerciseQuery(panel, id));
}

/** Admin filters by therapist; physio by patient, case and date. */
export function useExerciseUsage<P extends ExercisePanel>(panel: P, id: string, filters: ExerciseUsageFilters<P>) {
  const { queryKey, params } = usageRequest[panel](id, filters);
  return useQuery({
    queryKey,
    enabled: id !== '',
    queryFn: async ({ signal }) => (await api.get<{ data: ExerciseUsage<P> }>(`${exerciseUrl(panel, id)}/usage`, { params, signal })).data.data,
    // Keep the rows while a filter or page loads, but never another exercise's.
    placeholderData: (previous, previousQuery) => (previousQuery?.queryKey.includes(id) ? previous : undefined),
  });
}

/** `name` is only for the physio toast. An exercise used in a workout session cannot be deleted (422 on `exercise`). */
export function useDeleteExercise(panel: ExercisePanel) {
  return useApiMutation({
    mutationFn: async ({ id }: { id: string; name: string }) => (await api.delete<Deleted>(exerciseUrl(panel, id))).data,
    invalidates: [exercisesRoot(panel)],
    success: ({ name }) => (panel === 'admin' ? t('admin.exercise_details.exercise_deleted') : t('physio.exercise_details.name_removed_from_library', { name })),
    failure: panel === 'admin' ? t('admin.exercise_details.cannot_delete_exercise') : t('physio.exercise_details.could_not_delete_exercise'),
  });
}

const documentsUrl = (panel: ExercisePanel, exerciseId: string) => apiUrl(exerciseUrl(panel, exerciseId), 'documents');

/** A missing or refused file (type, size, storage quota, upload rate) is a 422 on `file`. */
export function useUploadExerciseAttachment(panel: ExercisePanel, exerciseId: string) {
  return useApiMutation({
    mutationFn: async ({ file }: { file: File | null }) =>
      (await api.post<{ data: { uploaded: true } }>(documentsUrl(panel, exerciseId), toFormData({ file }))).data,
    invalidates: [exercisesRoot(panel)],
    success: t('portal.pages_shared_exercises_exercise_attachments.uploaded'),
    failure: t('portal.pages_shared_exercises_exercise_attachments.upload_failed'),
    form: true,
  });
}

export function useRemoveExerciseAttachment(panel: ExercisePanel, exerciseId: string) {
  return useApiMutation({
    mutationFn: async (documentId: string) =>
      (await api.delete<Deleted>(apiUrl(documentsUrl(panel, exerciseId), documentId))).data,
    invalidates: [exercisesRoot(panel)],
    success: t('portal.pages_shared_exercises_exercise_attachments.removed'),
    failure: t('portal.pages_shared_exercises_exercise_attachments.remove_failed'),
  });
}
