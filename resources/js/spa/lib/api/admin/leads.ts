import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import type { PhoneCountryOption } from '../../phone';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, Deleted, NumberedPageMeta, Option, Updated } from '../types';

/**
 * Admin therapist leads: /api/admin/leads/* (AdminLeadController; Resources in app/Http/Resources/Admin/Leads).
 * Every write refreshes the whole area.
 */

export type Lead = {
  id: string;
  name: string;
  phone: string;
  phone_display: string;
  status: string;
  status_label: string;
  badge: string;
  source: string;
  source_label: string | null;
  follow_up_date: string;
  follow_up_label: string | null;
  overdue: boolean;
  notes: string;
  notes_preview: string | null;
};

export type LeadList = {
  data: {
    rows: Lead[];
    status_options: Option[];
    source_options: Option[];
    phone_countries: PhoneCountryOption[];
    filters: { search: string; status: string; source: string; overdue_only: boolean; has_active_filters: boolean };
  };
  meta: NumberedPageMeta;
};

export type LeadFilters = { search: string; status: string; source: string; overdue: boolean; page: number };

export type LeadFields = { name: string; phone: string; status: string; source: string; follow_up_date: string; notes: string };

const LEADS = '/admin/leads';
const leadUrl = (id: string) => apiUrl(LEADS, id);
const refreshArea = [queryKeys.admin.leadsRoot] as const;

/** Empty optional fields go as null. */
function body(fields: LeadFields) {
  return {
    name: fields.name,
    phone: fields.phone,
    status: fields.status,
    source: fields.source || null,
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
      params: { search: filters.search, status: filters.status, source: filters.source, overdue: filters.overdue ? 1 : 0, page: filters.page },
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
