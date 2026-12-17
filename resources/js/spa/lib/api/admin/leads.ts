import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { t } from '../../i18n/t';
import type { PhoneCountryOption } from '../../phone';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { toFormData } from '../formData';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, Deleted, NumberedPageMeta, Option, Updated } from '../types';

/**
 * Admin therapist leads pipeline: /api/admin/leads/* (AdminLeadController; Resources in app/Http/Resources/Admin/Leads).
 * Every write refreshes the whole area.
 */

export type LeadContactLinks = {
  tel: string | null;
  whatsapp: string | null;
  instagram: string | null;
  email: string | null;
  website: string | null;
};

export type Lead = {
  id: string;
  name: string;
  phone: string;
  phone_display: string;
  instagram_handle: string;
  email: string;
  website: string;
  status: string;
  status_label: string;
  badge: string;
  source: string;
  source_label: string | null;
  type: string;
  type_label: string | null;
  city: string;
  region: string;
  followers: number | null;
  found_at: string;
  found_at_label: string | null;
  import_batch: string | null;
  follow_up_date: string;
  follow_up_label: string | null;
  last_contacted_label: string | null;
  created_label: string | null;
  overdue: boolean;
  notes: string;
  notes_preview: string | null;
  last_contacted_at_label: string | null;
  record_line: string;
  converted_user_id: number | null;
  contact_links: LeadContactLinks;
};

/** Counts over every lead; the list filters never change them. */
export type LeadStats = { total: number; new_this_week: number; contacted: number; interested: number; subscribed: number; overdue: number };

export type LeadList = {
  data: {
    rows: Lead[];
    stats: LeadStats;
    status_options: Option[];
    source_options: Option[];
    type_options: Option[];
    contact_options: Option[];
    region_options: Option[];
    batch_options: Option[];
    per_page_options: number[];
    new_this_week_days: number;
    import: { sheet: string; max_file_kb: number };
    phone_countries: PhoneCountryOption[];
    filters: {
      search: string;
      status: string;
      source: string;
      type: string;
      region: string;
      batch: string;
      contact: string;
      overdue_only: boolean;
      new_this_week: boolean;
      sort: string;
      direction: string;
      per_page: number;
      has_active_filters: boolean;
    };
  };
  meta: NumberedPageMeta;
};

export type LeadFilters = {
  search: string;
  status: string;
  source: string;
  type: string;
  region: string;
  batch: string;
  contact: string;
  overdue: boolean;
  newThisWeek: boolean;
  /** Empty keeps the server's default order. */
  sort: string;
  direction: string;
  perPage: number;
  page: number;
};

export type LeadFields = {
  name: string;
  phone: string;
  instagram_handle: string;
  email: string;
  status: string;
  source: string;
  type: string;
  city: string;
  region: string;
  website: string;
  followers: string;
  found_at: string;
  follow_up_date: string;
  notes: string;
};

export type LeadBulkChange = { ids: string[]; status?: string; change_follow_up?: boolean; follow_up_date?: string | null };

export type LeadImportRow = { row: number; name: string; phone: string; instagram_handle: string; email: string; city: string; warnings: string[] };

export type LeadImportCounts = { new: number; duplicate: number; already_therapist: number; invalid: number; total: number };

export type LeadImportPreview = {
  token: string;
  file_name: string;
  batch: string;
  counts: LeadImportCounts;
  list_limit: number;
  warning_count: number;
  warnings: LeadImportRow[];
  new: LeadImportRow[];
  duplicates: (LeadImportRow & { reason: string })[];
  already_therapist: LeadImportRow[];
  invalid: (LeadImportRow & { reason: string })[];
};

export type LeadImportResult = {
  file_name: string;
  batch: string;
  counts: { created: number; filled: number; skipped_duplicates: number; skipped_already_therapist: number; invalid: number };
};

const LEADS = '/admin/leads';
const leadUrl = (id: string) => apiUrl(LEADS, id);
const refreshArea = [queryKeys.admin.leadsRoot] as const;

/** Empty optional fields go as null. */
function body(fields: LeadFields) {
  return {
    name: fields.name,
    phone: fields.phone || null,
    instagram_handle: fields.instagram_handle || null,
    email: fields.email || null,
    status: fields.status,
    source: fields.source || null,
    type: fields.type || null,
    city: fields.city || null,
    region: fields.region || null,
    website: fields.website || null,
    followers: fields.followers.trim() === '' ? null : Number(fields.followers),
    found_at: fields.found_at || null,
    follow_up_date: fields.follow_up_date || null,
    notes: fields.notes || null,
  };
}

export function useLeads(filters: LeadFilters) {
  return useQuery({
    queryKey: queryKeys.admin.leads(filters),
    // A new filter or page keeps the rows on screen (dimmed) until its own answer arrives.
    placeholderData: keepPreviousData,
    queryFn: async () => (await api.get<LeadList>(LEADS, {
      params: {
        search: filters.search,
        status: filters.status,
        source: filters.source,
        type: filters.type,
        region: filters.region,
        batch: filters.batch,
        contact: filters.contact,
        overdue: filters.overdue ? 1 : 0,
        new_this_week: filters.newThisWeek ? 1 : 0,
        sort: filters.sort || undefined,
        direction: filters.direction,
        per_page: filters.perPage,
        page: filters.page,
      },
    })).data,
  });
}

export function useCreateLead() {
  return useApiMutation({
    mutationFn: async (fields: LeadFields) => (await api.post<Created>(LEADS, body(fields))).data,
    invalidates: refreshArea,
    success: t('admin.leads.lead_created'),
    failure: t('admin.leads.could_not_create_lead'),
    form: true,
  });
}

export function useUpdateLead() {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: LeadFields & { id: string }) => (await api.put<Updated>(leadUrl(id), body(fields))).data,
    invalidates: refreshArea,
    success: t('admin.leads.lead_updated'),
    failure: t('admin.leads.could_not_update_lead'),
    form: true,
  });
}

export function useDeleteLead() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(leadUrl(id))).data,
    invalidates: refreshArea,
    success: t('admin.leads.lead_deleted'),
    failure: t('admin.leads.could_not_delete_lead'),
  });
}

/** The inline status picker of a row. Choosing the lead's current status changes nothing. */
export function useUpdateLeadStatus() {
  return useApiMutation({
    mutationFn: async ({ id, status }: { id: string; status: string }) => (await api.patch<Updated>(`${leadUrl(id)}/status`, { status })).data,
    invalidates: refreshArea,
    success: t('admin.leads.status_updated'),
    failure: 'Could not update status',
  });
}

/** The inline follow-up date of a row; an empty date clears it. */
export function useUpdateLeadFollowUp() {
  return useApiMutation({
    mutationFn: async ({ id, date }: { id: string; date: string }) => (await api.patch<Updated>(`${leadUrl(id)}/follow-up`, { follow_up_date: date || null })).data,
    invalidates: refreshArea,
    success: t('admin.leads.follow_up_updated'),
    failure: 'Could not update follow-up date',
  });
}

const counted = (count: number) => `${count} ${count === 1 ? 'lead' : 'leads'}`;

type BulkAnswer = { data: { updated?: true; deleted?: true; count: number } };

export function useBulkUpdateLeads() {
  return useApiMutation({
    mutationFn: async (change: LeadBulkChange) => (await api.post<BulkAnswer>(`${LEADS}/bulk-update`, change)).data,
    invalidates: refreshArea,
    success: (_change, answer) => `${counted(answer.data.count)} updated`,
    failure: 'Could not update leads',
  });
}

export function useBulkDeleteLeads() {
  return useApiMutation({
    mutationFn: async (ids: string[]) => (await api.post<BulkAnswer>(`${LEADS}/bulk-delete`, { ids })).data,
    invalidates: refreshArea,
    success: (_ids, answer) => `${counted(answer.data.count)} deleted`,
    failure: 'Could not delete leads',
  });
}

/** Downloads the selected leads as an .xlsx file. A failure answers JSON inside the blob; its message becomes the toast body. */
export function useExportLeads() {
  return useMutation({
    mutationFn: async (ids: string[]) => {
      const response = await api.post<Blob>(`${LEADS}/export`, { ids }, { responseType: 'blob' });
      const header = response.headers['content-disposition'] as string | undefined;
      const match = header?.match(/filename="?([^"]+)"?/);
      const url = URL.createObjectURL(response.data);
      const link = document.createElement('a');
      link.href = url;
      link.download = match?.[1] ?? 'theralink-leads.xlsx';
      link.click();
      URL.revokeObjectURL(url);
    },
    onError: async (error) => {
      let message = t('admin.leads.something_went_wrong_while_exporting_the_leads');
      if (isAxiosError(error) && error.response?.data instanceof Blob) {
        try {
          const payload = JSON.parse(await error.response.data.text()) as { message?: string };
          message = payload.message || message;
        } catch {
          // Not JSON: keep the generic body.
        }
      }
      toast({ title: 'Could not export leads', body: message, status: 'danger' });
    },
  });
}

/** Import step one: uploads the .xlsx and answers what confirming would do. Nothing is saved; a refusal shows in the modal. */
export function usePreviewLeadImport() {
  return useMutation({
    mutationFn: async (file: File) => (await api.post<{ data: LeadImportPreview }>(`${LEADS}/import/preview`, toFormData({ file }))).data.data,
  });
}

/** Import step two: the server reads the file it kept (by `token`) again and saves. A refusal shows in the modal. */
export function useConfirmLeadImport() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (variables: { token: string; file_name: string }) => (await api.post<{ data: LeadImportResult }>(`${LEADS}/import/confirm`, variables)).data.data,
    onSuccess: (result) => {
      toast({ title: 'Leads imported', body: `${counted(result.counts.created)} added.`, status: 'success' });
      void queryClient.invalidateQueries({ queryKey: queryKeys.admin.leadsRoot });
    },
  });
}
