import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { t } from '../../i18n/t';
import { isSessionError } from '../errorPolicy';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, Deleted, NumberedPageMeta, Updated } from '../types';

/**
 * Admin company expenses and their categories: /api/admin/company-expenses/* (AdminCompanyExpenseController;
 * Resources in app/Http/Resources/Admin/CompanyExpenses). Every write refreshes the whole area.
 */

export type ExpenseCategory = { id: string; name: string; is_active: boolean };

export type Expense = {
  id: string;
  category_id: string;
  category_name: string;
  payee: string;
  description: string | null;
  description_short: string | null;
  amount: string;
  amount_label: string;
  paid_at: string;
  paid_at_label: string;
};

export type ExpenseList = {
  data: {
    expenses: Expense[];
    categories: ExpenseCategory[];
    filters: { category: string; preset: string; date_from: string; date_to: string; has_active_filters: boolean };
  };
  meta: NumberedPageMeta;
};

export type ExpenseFilters = { category: string; preset: string; dateFrom: string; dateTo: string; page: number };

export type ExpenseFields = { expense_category_id: string; payee: string; description: string; amount: string; paid_at: string };

const BASE = '/admin/company-expenses';
const expenseUrl = (id: string) => apiUrl(BASE, id);
const categoryUrl = (id: string) => apiUrl(`${BASE}/categories`, id);
const refreshArea = [queryKeys.admin.companyExpensesRoot] as const;

export function useCompanyExpenses(filters: ExpenseFilters) {
  return useQuery({
    queryKey: queryKeys.admin.companyExpenses(filters),
    queryFn: async () => (await api.get<ExpenseList>(BASE, {
      params: {
        category: filters.category,
        preset: filters.preset,
        date_from: filters.dateFrom,
        date_to: filters.dateTo,
        page: filters.page,
      },
    })).data,
    placeholderData: keepPreviousData,
  });
}

export function useCreateExpense() {
  return useApiMutation({
    mutationFn: async (fields: ExpenseFields) => (await api.post<Created>(BASE, fields)).data,
    invalidates: refreshArea,
    success: t('admin.company_expenses.expense_recorded'),
    failure: t('admin.company_expenses.could_not_record_expense'),
    form: true,
  });
}

export function useUpdateExpense() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: ExpenseFields & { id: string }) => (await api.put<Updated>(expenseUrl(id), fields)).data,
    invalidates: refreshArea,
    success: t('admin.company_expenses.expense_updated'),
    failure: t('admin.company_expenses.could_not_update_expense'),
    form: true,
  });
}

export function useDeleteExpense() {
  return useApiMutation({
    mutationFn: async (id: string) => {
      try {
        return (await api.delete<Deleted>(expenseUrl(id))).data;
      } catch (error) {
        // Main toasts one fixed body for any delete failure, not the server's message.
        if (isAxiosError(error) && error.response && !isSessionError(error)) error.response.data = { message: t('admin.company_expenses.an_unexpected_error_occurred_please_try_again') };
        throw error;
      }
    },
    invalidates: refreshArea,
    success: t('admin.company_expenses.expense_deleted'),
    failure: t('admin.company_expenses.could_not_delete_expense'),
  });
}

export function useCreateExpenseCategory() {
  return useApiMutation({
    mutationFn: async (name: string) => (await api.post<Created>(`${BASE}/categories`, { name })).data,
    invalidates: refreshArea,
    success: t('admin.company_expenses.category_created'),
    failure: t('admin.company_expenses.could_not_create_category'),
    form: true,
  });
}

export function useUpdateExpenseCategory() {
  return useApiMutation({
    mutationFn: async ({ id, name, is_active }: ExpenseCategory) => (await api.put<Updated>(categoryUrl(id), { name, is_active })).data,
    invalidates: refreshArea,
    success: t('admin.company_expenses.category_updated'),
    failure: t('admin.company_expenses.could_not_update_category'),
    form: true,
  });
}

export function useDeactivateExpenseCategory() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.post<{ data: { is_active: false } }>(`${categoryUrl(id)}/deactivate`)).data,
    invalidates: refreshArea,
    success: t('admin.company_expenses.category_deactivated'),
    failure: t('admin.company_expenses.could_not_update_category'),
  });
}
