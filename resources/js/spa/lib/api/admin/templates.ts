import { useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { FormMutation } from '../../hooks/useFormModal';
import type { TemplateFieldRow } from '../physio/templates';
import type { LabeledOption, Option } from '../types';

/**
 * Admin form templates: /api/admin/templates. Every write refreshes the list and its options.
 */

/** The create and edit form. */
export type TemplateFields = {
  owner_type: string;
  therapist_id: string;
  name: string;
  desc: string;
  type: string;
  applies_to_case: boolean;
  applies_to_session: boolean;
  /** The builder rows of a new template (optional: none makes a metadata-only template). Never sent on edit. */
  fields?: TemplateFieldRow[];
};

export type TemplateCard = {
  id: string;
  name: string;
  desc: string;
  is_default: boolean;
  type_label: string;
  applies_to: string;
  fields_count: number;
  owner_label: string;
  edit: TemplateFields;
};

/** The setup of the field builder, as the physio template editor gets it. */
export type TemplateFieldBuilder = {
  empty_field: TemplateFieldRow;
  type_options: Option[];
  option_types: string[];
  scale_type: string;
  section_type: string;
  scale_min: number;
  scale_max: number;
};

export type TemplateOptions = {
  types: Option[];
  therapists: LabeledOption[];
  field_builder: TemplateFieldBuilder;
};

const BASE = '/admin/templates';
const refreshArea = [queryKeys.admin.templates] as const;

export function useTemplates() {
  return useQuery({
    queryKey: queryKeys.admin.templates,
    queryFn: async () => (await api.get<{ data: TemplateCard[] }>(BASE)).data.data,
  });
}

export function useTemplateOptions() {
  return useQuery({
    queryKey: queryKeys.admin.templateOptions,
    queryFn: async () => (await api.get<{ data: TemplateOptions }>(`${BASE}/options`)).data.data,
  });
}

type SaveVariables = TemplateFields & { id?: string };

/** Creates a template, or updates the template `id` when there is one (for `useFormModal`). */
export function useSaveTemplate(): FormMutation<SaveVariables, unknown> {
  const create = useApiMutation({
    mutationFn: async (fields: TemplateFields) => (await api.post(BASE, fields)).data,
    invalidates: refreshArea,
    success: t('admin.templates.toasts.created'),
    failure: t('admin.templates.toasts.create_failed'),
    form: true,
  });
  const update = useApiMutation({
    mutationFn: async ({ id, fields: _rows, ...fields }: SaveVariables & { id: string }) => (await api.put(apiUrl(BASE, id), fields)).data,
    invalidates: refreshArea,
    success: t('admin.templates.toasts.updated'),
    failure: t('admin.templates.toasts.update_failed'),
    form: true,
  });

  return {
    mutate: ({ id, ...fields }, options) => (id ? update.mutate({ ...fields, id }, options) : create.mutate(fields, options)),
    reset: () => {
      create.reset();
      update.reset();
    },
    isPending: create.isPending || update.isPending,
    fieldErrors: { ...create.fieldErrors, ...update.fieldErrors },
  };
}
