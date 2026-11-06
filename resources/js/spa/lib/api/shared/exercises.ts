import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import type { Deleted, Option } from '../types';

/**
 * What the admin and physio exercise areas share (lib/api/admin/exercises.ts, lib/api/physio/exercises.ts):
 * the card and form shapes, and the attachments of one exercise (/api/{panel}/exercises/{exercise}/documents;
 * ExerciseDocumentResource). Attachment writes refresh the panel's whole exercise area.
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

/** The session usage table of one exercise (ListExerciseSessionUsageAction). */
export type ExerciseUsagePagination = {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number;
  to: number;
  has_more_pages: boolean;
  capped: boolean;
  full_total: number;
};

export const exercisesRoot = (panel: ExercisePanel) => (panel === 'admin' ? queryKeys.admin.exercisesRoot : queryKeys.physio.exercisesRoot);

const documentsUrl = (panel: ExercisePanel, exerciseId: string) => `/${panel}/exercises/${encodeURIComponent(exerciseId)}/documents`;

/** A refused file (type, size, storage quota, upload rate) fails with the reason. */
export function useUploadExerciseAttachment(panel: ExercisePanel, exerciseId: string) {
  return useApiMutation({
    mutationFn: async (file: File) => {
      const body = new FormData();
      body.append('file', file);
      return (await api.post<{ data: { uploaded: true } }>(documentsUrl(panel, exerciseId), body)).data;
    },
    invalidates: [exercisesRoot(panel)],
    success: t('portal.pages_shared_exercises_exercise_attachments.uploaded'),
    failure: t('portal.pages_shared_exercises_exercise_attachments.upload_failed'),
  });
}

export function useRemoveExerciseAttachment(panel: ExercisePanel, exerciseId: string) {
  return useApiMutation({
    mutationFn: async (documentId: string) =>
      (await api.delete<Deleted>(`${documentsUrl(panel, exerciseId)}/${encodeURIComponent(documentId)}`)).data,
    invalidates: [exercisesRoot(panel)],
    success: t('portal.pages_shared_exercises_exercise_attachments.removed'),
    failure: t('portal.pages_shared_exercises_exercise_attachments.remove_failed'),
  });
}
