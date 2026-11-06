import type { QueryKey } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';

/**
 * Exercise attachments, admin and physio alike: /api/{panel}/exercises/{exercise}/documents
 * (AdminExerciseController, PhysioExerciseController). Writes refresh `invalidates`, the
 * panel's exercise detail key.
 */

export type ExercisePanel = 'admin' | 'physio';

export type ExerciseAttachment = { id: string; url: string | null; file_name: string; file_size: string; category: string };

const documentsUrl = (panel: ExercisePanel, exerciseId: string) => `/${panel}/exercises/${encodeURIComponent(exerciseId)}/documents`;

export function useUploadExerciseAttachment(panel: ExercisePanel, exerciseId: string, invalidates: QueryKey) {
  return useApiMutation({
    mutationFn: async (file: File) => {
      const body = new FormData();
      body.append('file', file);
      return (await api.post(documentsUrl(panel, exerciseId), body)).data;
    },
    invalidates: [invalidates],
    success: t('portal.pages_shared_exercises_exercise_attachments.uploaded'),
    failure: t('portal.pages_shared_exercises_exercise_attachments.upload_failed'),
  });
}

export function useRemoveExerciseAttachment(panel: ExercisePanel, exerciseId: string, invalidates: QueryKey) {
  return useApiMutation({
    mutationFn: async (documentId: string) =>
      (await api.delete(`${documentsUrl(panel, exerciseId)}/${encodeURIComponent(documentId)}`)).data,
    invalidates: [invalidates],
    success: t('portal.pages_shared_exercises_exercise_attachments.removed'),
    failure: t('portal.pages_shared_exercises_exercise_attachments.remove_failed'),
  });
}
