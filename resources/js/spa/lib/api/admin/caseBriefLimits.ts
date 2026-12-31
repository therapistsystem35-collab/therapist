import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, NumberedPageMeta, Updated } from '../types';
import type { CaseBriefLimitListData, CaseBriefLimitRowData } from '../generated/api';

/**
 * Admin AI case brief limits: /api/admin/ai-brief-limits/* (AdminCaseBriefLimitController; Resources in
 * app/Http/Resources/Admin/CaseBriefLimits). Every write refreshes the whole area.
 */

export type CaseBriefLimit = CaseBriefLimitRowData;

export type CaseBriefLimitList = { data: CaseBriefLimitListData; meta: NumberedPageMeta };

export type CaseBriefLimitFilters = { search: string; status: string; page: number };

const LIMITS = '/admin/ai-brief-limits';
const limitUrl = (id: string) => apiUrl(LIMITS, id);
const refreshArea = [queryKeys.admin.aiBriefLimitsRoot] as const;

export function useCaseBriefLimits(filters: CaseBriefLimitFilters) {
  return useQuery({
    queryKey: queryKeys.admin.aiBriefLimits(filters),
    queryFn: async ({ signal }) => (await api.get<CaseBriefLimitList>(LIMITS, { params: filters, signal })).data,
    placeholderData: keepPreviousData,
  });
}

export function useCreateCaseBriefLimit() {
  return useApiMutation({
    mutationFn: async (fields: { therapist_id: string; request_limit: string }) =>
      (await api.post<Created>(LIMITS, { therapist_id: fields.therapist_id, request_limit: Number(fields.request_limit) })).data,
    invalidates: refreshArea,
    success: t('admin.case_brief_limits.case_brief_access_added'),
    failure: t('admin.case_brief_limits.could_not_add_access'),
    form: true,
  });
}

export function useUpdateCaseBriefLimit() {
  return useApiMutation({
    mutationFn: async ({ id, request_limit }: { id: string; request_limit: string }) =>
      (await api.put<Updated>(limitUrl(id), { request_limit: Number(request_limit) })).data,
    invalidates: refreshArea,
    success: t('admin.case_brief_limits.request_limit_updated'),
    failure: t('admin.case_brief_limits.could_not_update_the_limit'),
    form: true,
  });
}

/** Switches the limit `row` on or off; the toast names the new state. */
export function useToggleCaseBriefLimit() {
  return useApiMutation({
    mutationFn: async (row: CaseBriefLimit) =>
      (await api.post<{ data: { id: string; status: string } }>(`${limitUrl(row.id)}/toggle`)).data,
    invalidates: refreshArea,
    success: (row) => (row.status === 'active'
      ? t('admin.case_brief_limits.case_brief_access_is_inactive')
      : t('admin.case_brief_limits.case_brief_access_is_active')),
    failure: t('admin.case_brief_limits.could_not_change_access'),
  });
}
