import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, Deleted, Updated } from '../types';
import type { IncomeStatementViewData, IncomeTransactionData } from '../generated/api';

/**
 * Physio income statement (/api/physio/income-statement*; PhysioIncomeStatementController) and the
 * remembered period pill shared with the analysis page (/api/physio/ui-prefs/period). Shapes in
 * app/Http/Data/Physio/Income (generated types). The currency switch refreshes the statement. Accounting Quick
 * Entry posts under /income-statement/transactions.
 *
 * A custom range is `dateFrom` + `dateTo` (`yyyy-MM-dd`); a half range fails on `dateFrom`.
 */

export type StatementPeriod = { period: string; dateFrom: string; dateTo: string };

export type IncomeTransaction = IncomeTransactionData;

export type TransactionFields = {
  type: 'income' | 'expense';
  transaction_category_id: string;
  description: string;
  amount: string;
  transaction_date: string;
};

export type IncomeStatement = IncomeStatementViewData;

const BASE = '/physio/income-statement';
const transactionUrl = (id: string) => apiUrl(`${BASE}/transactions`, id);
const refreshArea = [queryKeys.physio.incomeRoot] as const;

/** Empty values are left out, so the server falls back to the remembered period. */
export const periodParams = ({ period, dateFrom, dateTo }: StatementPeriod) => ({
  period: period || undefined,
  dateFrom: dateFrom || undefined,
  dateTo: dateTo || undefined,
});

export function useIncomeStatement(filters: StatementPeriod, cursor: string | null) {
  return useQuery({
    queryKey: queryKeys.physio.income({ ...filters, cursor: cursor ?? '' }),
    queryFn: async ({ signal }) => (await api.get<{ data: IncomeStatement }>(BASE, {
      params: { ...periodParams(filters), cursor: cursor || undefined },
      signal,
    })).data.data,
    placeholderData: keepPreviousData,
  });
}

export function useUpdateIncomeCurrency() {
  return useApiMutation({
    mutationFn: async (currency: 'USD' | 'LBP') =>
      (await api.put<{ data: { currency: string; symbol: string } }>(`${BASE}/currency`, { currency })).data,
    invalidates: refreshArea,
    success: (currency) => ({
      title: t('physio.income_statement_page.currency_updated_title'),
      body: currency === 'LBP' ? t('physio.income_statement_page.currency_updated_lbp') : t('physio.income_statement_page.currency_updated_usd'),
      status: 'success',
    }),
    failure: t('physio.practice_toasts.could_not_update_currency'),
  });
}

export function useCreateTransaction() {
  return useApiMutation({
    mutationFn: async (fields: TransactionFields) => (await api.post<Created>(`${BASE}/transactions`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.income_statement_page.transaction_added'),
    failure: t('physio.practice_toasts.could_not_save_transaction'),
    form: true,
  });
}

export function useUpdateTransaction() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: TransactionFields & { id: string }) =>
      (await api.put<Updated>(transactionUrl(id), fields)).data,
    invalidates: refreshArea,
    success: t('physio.income_statement_page.transaction_updated'),
    failure: t('physio.practice_toasts.could_not_save_transaction'),
    form: true,
  });
}

export function useDeleteTransaction() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(transactionUrl(id))).data,
    invalidates: refreshArea,
    success: t('physio.income_statement_page.transaction_deleted'),
    failure: t('physio.practice_toasts.could_not_delete_transaction'),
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
