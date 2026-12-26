import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { t } from '../../i18n/t';
import type { PhoneCountryOption } from '../../phone';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { NumberedPageMeta } from '../types';

/**
 * Admin accounts: /api/admin/admins. Every write refreshes every page of the list.
 */

export type AdminRow = {
  id: string;
  first_name: string;
  middle_name: string;
  last_name: string;
  name: string;
  initials: string;
  email: string;
  phone: string;
  phone_display: string;
  created_at: string | null;
};

export type AdminList = { data: AdminRow[]; meta: NumberedPageMeta; phone_countries: PhoneCountryOption[] };

/** The create and edit form. On edit, an empty password keeps the current one. */
export type AdminFields = {
  first_name: string;
  middle_name: string;
  last_name: string;
  email: string;
  phone: string;
  password: string;
  password_confirmation: string;
};

const BASE = '/admin/admins';
const refreshArea = [queryKeys.admin.adminsRoot] as const;

export function useAdmins(page: number) {
  return useQuery({
    queryKey: queryKeys.admin.admins(page),
    queryFn: async () => (await api.get<AdminList>(BASE, { params: { page } })).data,
    placeholderData: keepPreviousData,
  });
}

export function useCreateAdmin() {
  return useApiMutation({
    mutationFn: async (fields: AdminFields) => (await api.post<{ data: AdminRow }>(BASE, fields)).data.data,
    invalidates: refreshArea,
    success: t('admin.admins.toasts.created'),
    failure: t('admin.admins.toasts.create_failed'),
    form: true,
  });
}

/** An admin removed meanwhile (404) is not a failed save: the list refreshes and the toast says so, as Filament did. */
export function useUpdateAdmin() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: AdminFields & { id: string }) => {
      try {
        return (await api.put<{ data: AdminRow }>(apiUrl(BASE, id), fields)).data.data;
      } catch (error) {
        if (isAxiosError(error) && error.response?.status === 404) return null;
        throw error;
      }
    },
    invalidates: refreshArea,
    success: (_fields, admin) => (admin === null
      ? { title: t('admin.admins.toasts.not_found'), body: t('admin.admins.toasts.not_found_body'), status: 'danger' }
      : t('admin.admins.toasts.updated')),
    failure: t('admin.admins.toasts.update_failed'),
    form: true,
  });
}
