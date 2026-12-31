import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';
import type { NumberedPageMeta } from '../types';
import type { AiUsageDailyData, AiUsageData, AiUsageRequestData, AiUsageSplitData, AiUsageSummaryData } from '../generated/api';

/**
 * Admin AI usage: /api/admin/ai-usage (AdminAiUsageController; Resource in app/Http/Resources/Admin/AiUsage).
 * Read only. An incomplete custom range answers 422 on `date_from`.
 */

export type AiUsageSummary = AiUsageSummaryData;

export type AiUsageDaily = AiUsageDailyData;

export type AiUsageSplit = AiUsageSplitData;

export type AiUsageRequestRow = AiUsageRequestData;

export type AiUsage = { data: AiUsageData; meta: NumberedPageMeta };

/** `dateFrom` / `dateTo` are the applied custom range (both or neither); they win over `period`. */
export type AiUsageFilters = { period: string; dateFrom: string; dateTo: string; label: string; status: string; page: number };

export function useAiUsage(filters: AiUsageFilters) {
  return useQuery({
    queryKey: queryKeys.admin.aiUsage(filters),
    queryFn: async ({ signal }) => (await api.get<AiUsage>('/admin/ai-usage', {
      params: {
        period: filters.period,
        date_from: filters.dateFrom,
        date_to: filters.dateTo,
        label: filters.label,
        status: filters.status,
        page: filters.page,
      },
      signal,
    })).data,
    placeholderData: keepPreviousData,
  });
}
