import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import type { CursorPageMeta } from '../types';

/**
 * Physio income statement (/api/physio/income-statement*; PhysioIncomeStatementController) and the
 * remembered period pill shared with the analysis page (/api/physio/ui-prefs/period). Resource in
 * app/Http/Resources/Physio/Income. The currency switch refreshes the statement.
 *
 * A custom range is `dateFrom` + `dateTo` (`yyyy-MM-dd`); a half range fails on `dateFrom`.
 */

export type StatementPeriod = { period: string; dateFrom: string; dateTo: string };

export type IncomeTransaction = { id: string; type: string; description: string; category: string | null; date: string; amount: string };

/** IncomeStatementResource. */
export type IncomeStatement = {
  period: string;
  date_from: string;
  date_to: string;
  period_label: string;
  currency: string;
  symbol: string;
  lbp_rate: number;
  statement: {
    totalRevenue: number;
    totalExpenses: number;
    netProfit: number;
    marginPercent: number;
    expenseBreakdown: { category: string; total: number }[];
    series: { label: string; income: number; expense: number }[];
    revenue: string;
    expenses: string;
    profit: string;
  };
  transactions: { total: number; meta: CursorPageMeta; rows: IncomeTransaction[] };
};

/** Empty values are left out, so the server falls back to the remembered period. */
export const periodParams = ({ period, dateFrom, dateTo }: StatementPeriod) => ({
  period: period || undefined,
  dateFrom: dateFrom || undefined,
  dateTo: dateTo || undefined,
});

export function useIncomeStatement(filters: StatementPeriod, cursor: string | null) {
  return useQuery({
    queryKey: queryKeys.physio.income({ ...filters, cursor: cursor ?? '' }),
    queryFn: async () => (await api.get<{ data: IncomeStatement }>('/physio/income-statement', {
      params: { ...periodParams(filters), cursor: cursor || undefined },
    })).data.data,
    placeholderData: keepPreviousData,
  });
}

export function useUpdateIncomeCurrency() {
  return useApiMutation({
    mutationFn: async (currency: 'USD' | 'LBP') =>
      (await api.put<{ data: { currency: string; symbol: string } }>('/physio/income-statement/currency', { currency })).data,
    invalidates: [queryKeys.physio.incomeRoot],
    success: t('physio.practice_toasts.currency_updated'),
    failure: t('physio.practice_toasts.could_not_update_currency'),
  });
}

/**
 * Remembers the period pill for the next visit (income statement and analysis). A preference, not an
 * edit: no toast either way, and nothing to refresh.
 */
export function useRememberPeriod() {
  return useMutation({
    mutationFn: async (period: string) => (await api.post<{ data: { period: string } }>('/physio/ui-prefs/period', { period })).data,
    onError: () => undefined,
  });
}
