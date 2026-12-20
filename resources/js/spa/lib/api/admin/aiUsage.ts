import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';
import type { NumberedPageMeta } from '../types';

/**
 * Admin AI usage: /api/admin/ai-usage (AdminAiUsageController; Resource in app/Http/Resources/Admin/AiUsage).
 * Read only. An incomplete custom range answers 422 on `date_from`.
 */

export type AiUsageSummary = {
  request_count: number;
  success_count: number;
  failed_count: number;
  prompt_tokens: number;
  completion_tokens: number;
  total_tokens: number;
  therapist_count: number;
  request_trend: string;
  request_trend_up: boolean;
  token_trend: string;
  token_trend_up: boolean;
};

export type AiUsageDaily = { has_data: boolean; labels: string[]; prompt: number[]; completion: number[]; requests: number[] };

export type AiUsageSplit = { has_data: boolean; donut_data: Array<{ label: string; value: number; color: string }> };

export type AiUsageRequestRow = {
  id: string;
  created_at: string;
  created_at_full: string;
  therapist_name: string;
  label_display: string;
  status: string;
  status_display: string;
  model: string;
  prompt_tokens: number;
  completion_tokens: number;
  total_tokens: number;
  duration_label: string;
};

export type AiUsage = {
  data: {
    summary: AiUsageSummary;
    charts: { daily_tokens: AiUsageDaily; label_split: AiUsageSplit };
    requests: AiUsageRequestRow[];
    has_any_requests: boolean;
    cache: { seconds: number; label: string };
    filters: { period: string; date_from: string; date_to: string; label: string; status: string; has_active_filters: boolean };
    period_label: string;
  };
  meta: NumberedPageMeta;
};

/** `dateFrom` / `dateTo` are the applied custom range (both or neither); they win over `period`. */
export type AiUsageFilters = { period: string; dateFrom: string; dateTo: string; label: string; status: string; page: number };

export function useAiUsage(filters: AiUsageFilters) {
  return useQuery({
    queryKey: queryKeys.admin.aiUsage(filters),
    queryFn: async () => (await api.get<AiUsage>('/admin/ai-usage', {
      params: {
        period: filters.period,
        date_from: filters.dateFrom,
        date_to: filters.dateTo,
        label: filters.label,
        status: filters.status,
        page: filters.page,
      },
    })).data,
    placeholderData: keepPreviousData,
  });
}
