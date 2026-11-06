import { useQuery, useQueryClient } from '@tanstack/react-query';
import type { SurveySchema } from '@/components/common/canvas/survey/SurveyForm';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';

/**
 * Physio form templates: the library and its one menu action (/api/physio/templates*;
 * PhysioTemplateController), the editor (PhysioTemplateEditorController) and the editor's responses
 * tab (PhysioTemplateResponsesController). Resources in app/Http/Resources/Physio/Templates. Every
 * write refreshes the whole area.
 *
 * Editor field names are the 422 keys (`newTemplate_*`, `status`). A refused action or save fails
 * with the reason.
 */

export type PhysioTemplateCard = {
  id: string;
  name: string;
  description: string;
  is_system: boolean;
  is_active: boolean;
  publication: string | null;
  publication_label: string | null;
  icon: 'chart-bar' | 'document-text';
  action: 'Activate' | 'Deactivate' | 'Delete';
  can_edit: boolean;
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

/** TemplateEditorResource. */
export type TemplateEditor = {
  id: string | null;
  read_only: boolean;
  can_save_draft: boolean;
  status: string;
  status_label: string;
  newTemplate_name: string;
  newTemplate_desc: string | null;
  newTemplate_appliesToCase: boolean;
  newTemplate_appliesToSession: boolean;
  newTemplate_allowsRepeat: boolean;
  newTemplate_fields: TemplateFieldRow[];
  locked_field_ids: number[];
  empty_field: TemplateFieldRow;
  type_options: { value: string; label: string }[];
  option_types: string[];
  scale_type: string;
  preview: SurveySchema;
  links: { library: string };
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

export type TemplateQuestionSummary = {
  number: number;
  label: string;
  type_label: string;
  response_count: number;
  deactivated: boolean;
  kind: string;
  buckets: { label: string; count: number; percent: number }[];
  average: string | null;
  minimum: string | null;
  maximum: string | null;
  samples: { patient: string; value: string }[];
  sample_total: number;
};

/** TemplateResponsesResource, overview. */
export type TemplateResponsesOverview = { collecting: boolean; total: number; filled: number; first_entry_id: string | null; questions: TemplateQuestionSummary[] };

/** TemplateResponsesResource, one submission. */
export type TemplateSubmission = {
  id: string;
  patient: string;
  context: string;
  filled_at: string | null;
  index: number | null;
  total: number | null;
  previous_id: string | null;
  next_id: string | null;
  lines: { kind: string; label: string; value: string; deactivated: boolean }[];
};

const BASE = '/physio/templates';
const responsesUrl = (templateId: string) => `${BASE}/${encodeURIComponent(templateId)}/responses`;
const refreshArea = [queryKeys.physio.templatesRoot] as const;

export function usePhysioTemplates() {
  return useQuery({
    queryKey: queryKeys.physio.templates,
    queryFn: async () => (await api.get<{ data: PhysioTemplateCard[] }>(BASE)).data.data,
  });
}

/** Runs the card's menu action (activate, deactivate or delete). */
export function useTemplateLibraryAction() {
  return useApiMutation({
    mutationFn: async (template: PhysioTemplateCard) =>
      (await api.post<{ data: { message: string } }>(`${BASE}/${encodeURIComponent(template.id)}/action`)).data,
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
    queryFn: async () => (await api.get<{ data: TemplateEditor }>(`${BASE}/editor`, {
      params: { template_id: templateId !== '' ? templateId : undefined },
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
      const saved = (await api.post<{ data: { message: string; template: TemplateEditor } }>(`${BASE}/editor`, {
        template_id: source.id,
        publication,
        ...fields,
      })).data.data.template;
      queryClient.setQueryData(queryKeys.physio.templateEditor(saved.id ?? ''), saved);
      return saved;
    },
    invalidates: refreshArea,
    success: ({ source, publication }) => savedToast(publication, source.status),
    failure: t('physio.practice_toasts.template_could_not_be_saved'),
    form: true,
  });
}

export function useTemplateResponses(templateId: string) {
  return useQuery({
    queryKey: queryKeys.physio.templateResponses(templateId),
    queryFn: async () => (await api.get<{ data: TemplateResponsesOverview }>(responsesUrl(templateId))).data.data,
  });
}

/** One submission; a 404 means it is gone (deleted, or the template is no longer collecting). */
export function useTemplateSubmission(templateId: string, entryId: string | null) {
  return useQuery({
    queryKey: queryKeys.physio.templateResponse(templateId, entryId ?? ''),
    enabled: entryId !== null,
    retry: false,
    queryFn: async () => (await api.get<{ data: TemplateSubmission }>(`${responsesUrl(templateId)}/${encodeURIComponent(entryId ?? '')}`)).data.data,
  });
}
