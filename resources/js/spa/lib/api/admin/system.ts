import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { CursorPageMeta, Deleted, Option, PageMeta, RangePageMeta } from '../types';

/**
 * Admin system pages: /api/admin/system-errors, /system-activity, /seeds and /storage (AdminSystemErrorController,
 * AdminSystemActivityController, AdminSeedsController, AdminStorageController; Resources in
 * app/Http/Resources/Admin/System). Every write refreshes the whole area.
 */

export type SystemErrorRow = {
  id: string;
  datetime_full: string;
  url: string;
  url_preview: string;
  user: string;
  message_stack_trace: string;
  preview: string;
};

export type SystemErrorList = { data: SystemErrorRow[]; meta: RangePageMeta };

export type SystemErrorFilters = { search: string; page: number };

export type ActivityDetail = { label: string; value: string };
export type ActivityChange = { label: string; before: string; after: string };

/** SystemActivityRowResource; `time_*` are null when the event time was not recorded. */
export type ActivityRow = {
  id: string;
  timestamp: string;
  time_ago: string | null;
  time_exact: string | null;
  time_iso: string | null;
  actor: string;
  actor_role: string;
  action: string;
  action_label: string;
  description: string;
  about: string;
  category: string;
  entity_type: string;
  entity_id: string;
  entity_url: string | null;
  details: ActivityDetail[];
  changes: ActivityChange[];
};

/** `fell_back` is set when the server dropped a stale cursor and answered the first page. */
export type ActivityList = {
  data: ActivityRow[];
  meta: CursorPageMeta;
  fell_back: boolean;
  timezone: string;
  options: { panels: Option[]; actions: Option[]; actors: Option[]; entities: Option[] };
};

/** Custom `dateFrom` / `dateTo` are only sent with the `custom` preset. */
export type ActivityFilters = {
  search: string;
  panel: string;
  action: string;
  actor: string;
  entity: string;
  datePreset: string;
  dateFrom: string;
  dateTo: string;
  perPage: number;
  cursor: string;
};

export type CatalogSeeder = {
  key: string;
  label: string;
  description: string;
  confirm_title: string;
  confirm_body: string;
  button_label: string;
};

export type StorageRow = {
  id: string;
  name: string;
  initial: string;
  email: string | null;
  file_count: number;
  used_label: string;
  quota_label: string;
  used_percent: number;
  used_percent_label: string;
  status: 'normal' | 'warning' | 'full';
};

export type StorageOverview = {
  data: {
    total_used_label: string;
    total_therapists: number;
    near_limit_count: number;
    at_limit_count: number;
    therapists: StorageRow[];
  };
  meta: PageMeta;
};

const refreshArea = [queryKeys.admin.systemRoot] as const;

/** A page past the end answers the first page; `meta.current_page` says which one came back. */
export function useSystemErrors(filters: SystemErrorFilters) {
  return useQuery({
    queryKey: queryKeys.admin.systemErrors(filters),
    queryFn: async () => (await api.get<SystemErrorList>('/admin/system-errors', {
      params: { search: filters.search || undefined, page: filters.page },
    })).data,
    placeholderData: keepPreviousData,
  });
}

export function useDeleteSystemError() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(apiUrl('/admin/system-errors', id))).data,
    invalidates: refreshArea,
    success: t('admin.system_errors.error_deleted'),
    failure: t('admin.system_errors.delete_failed'),
  });
}

/** Deletes every system error; answers `data.deleted` = how many went. */
export function useClearSystemErrors() {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ data: { deleted: number } }>('/admin/system-errors/clear')).data,
    invalidates: refreshArea,
    success: (_, result) => (result.data.deleted === 0 ? t('admin.system_errors.no_errors_to_clear') : t('admin.system_errors.cleared_count_errors', { count: result.data.deleted })),
    failure: t('admin.system_errors.clear_failed'),
  });
}

export function useSystemActivity(filters: ActivityFilters) {
  const custom = filters.datePreset === 'custom';
  return useQuery({
    queryKey: queryKeys.admin.systemActivity(filters),
    queryFn: async () => (await api.get<ActivityList>('/admin/system-activity', {
      params: {
        search: filters.search || undefined,
        panel: filters.panel,
        action: filters.action,
        actor: filters.actor,
        entity: filters.entity,
        date_preset: filters.datePreset,
        date_from: custom && filters.dateFrom ? filters.dateFrom : undefined,
        date_to: custom && filters.dateTo ? filters.dateTo : undefined,
        per_page: filters.perPage,
        cursor: filters.cursor || undefined,
      },
    })).data,
    placeholderData: keepPreviousData,
  });
}

export function useCatalogSeeders() {
  return useQuery({
    queryKey: queryKeys.admin.seeds,
    queryFn: async () => (await api.get<{ data: CatalogSeeder[] }>('/admin/seeds')).data.data,
  });
}

/** Runs one catalog seeder. Too many runs answer 429 and a failed seeder 500; the failure toast shows the server message. */
export function useRunCatalogSeeder() {
  return useApiMutation({
    mutationFn: async (seeder: CatalogSeeder) =>
      (await api.post<{ data: { seeded: string } }>('/admin/seeds', { key: seeder.key })).data,
    invalidates: refreshArea,
    success: (seeder) => t('admin.seeds.label_seeded_successfully', { label: seeder.label }),
    failure: t('admin.seeds.seed_run_failed'),
  });
}

export function useStorageOverview(search: string, page: number) {
  return useQuery({
    queryKey: queryKeys.admin.storage(search, page),
    queryFn: async () => (await api.get<StorageOverview>('/admin/storage', {
      params: { search: search || undefined, page },
    })).data,
    placeholderData: keepPreviousData,
  });
}
