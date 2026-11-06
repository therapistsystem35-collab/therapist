import { useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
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

export type TemplateOptions = {
  types: Option[];
  therapists: LabeledOption[];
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

/** Creates a template, or updates the template `id` when there is one. */
export function useSaveTemplate() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: TemplateFields & { id?: string }) => (id
      ? (await api.put(apiUrl(BASE, id), fields)).data
      : (await api.post(BASE, fields)).data),
    invalidates: refreshArea,
    success: ({ id }) => (id ? t('admin.templates.toasts.updated') : t('admin.templates.toasts.created')),
    failure: t('admin.templates.toasts.save_failed'),
    form: true,
  });
}
