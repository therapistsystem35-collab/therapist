import { keepPreviousData, useQuery, useQueryClient } from '@tanstack/react-query';
import type { SurveySchema } from '@/components/common/canvas/survey/SurveyForm';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Updated } from '../types';
import type { PhysioTemplateCardData, TemplateEditorData, TemplateQuestionSummaryViewData, TemplateResponsesData, TemplateSubmissionData } from '../generated/api';

/**
 * Physio form templates: the library and its one menu action (/api/physio/templates*;
 * PhysioTemplateController), the editor and its live preview (PhysioTemplateEditorController) and the editor's responses
 * tab (PhysioTemplateResponsesController). Shapes in app/Http/Data/Physio/Templates (types generated). Every
 * write refreshes the whole area.
 *
 * Editor field names are the 422 keys (`newTemplate_*`, `status`). A refused action or save fails
 * with the reason.
 */

export type PhysioTemplateCard = Omit<PhysioTemplateCardData, 'icon' | 'action'> & {
  icon: 'chart-bar' | 'document-text';
  action: 'Activate' | 'Deactivate' | 'Delete';
};

export type TemplateFieldRow = {
  id: number | null;
  uid: string;
  label: string;
  type: string;
  required: boolean;
  options: string[];
  scale_min: number;
  scale_max: number;
  scale_step: number;
  grid_rows: { key: string; label: string }[];
  grid_columns: { key: string; label: string }[];
  grid_input: { type: string; min: number; max: number; suffix: string | null };
  archived?: boolean;
};

/** `preview` is the last saved version; the Preview tab asks for the unsaved rows (useTemplatePreview). */
export type TemplateEditor = Omit<TemplateEditorData, 'newTemplate_fields' | 'empty_field' | 'preview'> & {
  newTemplate_fields: TemplateFieldRow[];
  empty_field: TemplateFieldRow;
  preview: SurveySchema;
};

export type TemplateEditorFields = {
  newTemplate_name: string;
  newTemplate_desc: string;
  newTemplate_appliesToCase: boolean;
  newTemplate_appliesToSession: boolean;
  newTemplate_allowsRepeat: boolean;
  newTemplate_fields: TemplateFieldRow[];
};

export type TemplatePublication = 'draft' | 'published';

export type TemplateQuestionSummary = Omit<TemplateQuestionSummaryViewData, 'buckets' | 'samples'> & {
  buckets: { label: string; count: number; percent: number }[];
  samples: { patient: string; value: string }[];
};

export type TemplateResponsesOverview = Omit<TemplateResponsesData, 'questions'> & { questions: TemplateQuestionSummary[] };

export type TemplateSubmission = TemplateSubmissionData;

const BASE = '/physio/templates';
const responsesUrl = (templateId: string) => apiUrl(BASE, templateId, 'responses');
const refreshArea = [queryKeys.physio.templatesRoot] as const;

export function usePhysioTemplates() {
  return useQuery({
    queryKey: queryKeys.physio.templates,
    queryFn: async ({ signal }) => (await api.get<{ data: PhysioTemplateCard[] }>(BASE, { signal })).data.data,
  });
}

/** Runs the card's menu action (activate, deactivate or delete). */
export function useTemplateLibraryAction() {
  return useApiMutation({
    mutationFn: async (template: PhysioTemplateCard) =>
      (await api.post<Updated>(apiUrl(BASE, template.id, 'action'))).data,
    invalidates: refreshArea,
    success: (template) => (template.action === 'Delete'
      ? t('physio.practice_toasts.template_deleted')
      : template.action === 'Activate'
        ? t('physio.practice_toasts.template_activated')
        : t('physio.practice_toasts.template_deactivated')),
    failure: t('physio.templates.template_action_could_not_be_completed'),
  });
}

/** A new template when `templateId` is empty. */
export function useTemplateEditor(templateId: string) {
  return useQuery({
    queryKey: queryKeys.physio.templateEditor(templateId),
    queryFn: async ({ signal }) => (await api.get<{ data: TemplateEditor }>(`${BASE}/editor`, {
      params: { template_id: templateId !== '' ? templateId : undefined },
      signal,
    })).data.data,
  });
}

function savedToast(publication: TemplatePublication, previous: string): string {
  if (publication === 'published') {
    return previous === 'published' ? t('physio.practice_toasts.template_changes_saved') : t('physio.practice_toasts.template_published');
  }

  return previous === 'published' ? t('physio.practice_toasts.template_returned_to_draft') : t('physio.practice_toasts.template_draft_saved');
}

/**
 * Saves `source` (or creates it when it has no id) as a draft or published. Answers the saved
 * editor, which replaces the cached one at once.
 */
export function useSaveTemplateEditor() {
  const queryClient = useQueryClient();

  return useApiMutation({
    mutationFn: async ({ source, publication, fields }: { source: TemplateEditor; publication: TemplatePublication; fields: TemplateEditorFields }) => {
      const saved = (await api.post<{ data: TemplateEditor }>(`${BASE}/editor`, {
        template_id: source.id,
        publication,
        ...fields,
      })).data.data;
      queryClient.setQueryData(queryKeys.physio.templateEditor(saved.id ?? ''), saved);
      return saved;
    },
    invalidates: refreshArea,
    success: ({ source, publication }) => savedToast(publication, source.status),
    failure: t('physio.practice_toasts.template_could_not_be_saved'),
    form: true,
  });
}

/**
 * The form as a patient would fill it, from the unsaved rows (nothing is stored). Runs only while the
 * Preview tab is open; the same rows answer from cache, and the last schema stays up while the next loads.
 */
export function useTemplatePreview(name: string, fields: TemplateFieldRow[], enabled: boolean) {
  const body = { newTemplate_name: name, newTemplate_fields: fields };

  return useQuery({
    queryKey: queryKeys.physio.templatePreview(JSON.stringify(body)),
    enabled,
    staleTime: Infinity,
    placeholderData: keepPreviousData,
    queryFn: async ({ signal }) => (await api.post<{ data: SurveySchema }>(`${BASE}/editor/preview`, body, { signal })).data.data,
  });
}

export function useTemplateResponses(templateId: string) {
  return useQuery({
    queryKey: queryKeys.physio.templateResponses(templateId),
    queryFn: async ({ signal }) => (await api.get<{ data: TemplateResponsesOverview }>(responsesUrl(templateId), { signal })).data.data,
  });
}

/** One submission; a 404 means it is gone (deleted, or the template is no longer collecting). */
export function useTemplateSubmission(templateId: string, entryId: string | null) {
  return useQuery({
    queryKey: queryKeys.physio.templateResponse(templateId, entryId ?? ''),
    enabled: entryId !== null,
    retry: false,
    queryFn: async ({ signal }) => (await api.get<{ data: TemplateSubmission }>(apiUrl(responsesUrl(templateId), entryId ?? ''), { signal })).data.data,
  });
}
