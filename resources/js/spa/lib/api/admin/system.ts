import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api, LONG_REQUEST_TIMEOUT_MS } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { CursorPageMeta, Deleted, Option, PageMeta, RangePageMeta } from '../types';
import type { ActivityChangeData, ActivityDetailData, ActivityRowData, CatalogSeederData, StorageOverviewData, StorageRowData, SystemErrorRowData } from '../generated/api';

/**
 * Admin system pages: /api/admin/system-errors, /system-activity, /seeds and /storage (AdminSystemErrorController,
 * AdminSystemActivityController, AdminSeedsController, AdminStorageController; Resources in
 * app/Http/Resources/Admin/System). Every write refreshes the whole area.
 */

export type SystemErrorRow = SystemErrorRowData;

export type SystemErrorList = { data: SystemErrorRow[]; meta: RangePageMeta };

export type SystemErrorFilters = { search: string; page: number };

export type ActivityDetail = ActivityDetailData;
export type ActivityChange = ActivityChangeData;

/** `time_*` are null when the event time was not recorded. */
export type ActivityRow = ActivityRowData;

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

export type CatalogSeeder = CatalogSeederData;

export type StorageRow = Omit<StorageRowData, 'status'> & { status: 'normal' | 'warning' | 'full' };

export type StorageOverview = { data: Omit<StorageOverviewData, 'therapists'> & { therapists: StorageRow[] }; meta: PageMeta };

const refreshArea = [queryKeys.admin.systemRoot] as const;

/** A page past the end answers the first page; `meta.current_page` says which one came back. */
export function useSystemErrors(filters: SystemErrorFilters) {
  return useQuery({
    queryKey: queryKeys.admin.systemErrors(filters),
    queryFn: async ({ signal }) => (await api.get<SystemErrorList>('/admin/system-errors', {
      params: { search: filters.search || undefined, page: filters.page },
      signal,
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
    queryFn: async ({ signal }) => (await api.get<ActivityList>('/admin/system-activity', {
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
      signal,
    })).data,
    placeholderData: keepPreviousData,
  });
}

export function useCatalogSeeders() {
  return useQuery({
    queryKey: queryKeys.admin.seeds,
    queryFn: async ({ signal }) => (await api.get<{ data: CatalogSeeder[] }>('/admin/seeds', { signal })).data.data,
  });
}

/** Runs one catalog seeder. Too many runs answer 429 and a failed seeder 500; the failure toast shows the server message. */
export function useRunCatalogSeeder() {
  return useApiMutation({
    mutationFn: async (seeder: CatalogSeeder) =>
      (await api.post<{ data: { seeded: string } }>('/admin/seeds', { key: seeder.key }, { timeout: LONG_REQUEST_TIMEOUT_MS })).data,
    invalidates: refreshArea,
    success: (seeder) => t('admin.seeds.label_seeded_successfully', { label: seeder.label }),
    failure: t('admin.seeds.seed_run_failed'),
  });
}

export function useStorageOverview(search: string, page: number) {
  return useQuery({
    queryKey: queryKeys.admin.storage(search, page),
    queryFn: async ({ signal }) => (await api.get<StorageOverview>('/admin/storage', {
      params: { search: search || undefined, page },
      signal,
    })).data,
    placeholderData: keepPreviousData,
  });
}
