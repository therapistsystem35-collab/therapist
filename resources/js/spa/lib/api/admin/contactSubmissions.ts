import { useMutation, useQuery, keepPreviousData, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { useQueuePanelExport } from '../queuePanelExport';
import { apiUrl } from '../url';
import type { Deleted, Option, RangePageMeta } from '../types';

/**
 * Admin contact submissions: /api/admin/contact-submissions/* (AdminContactSubmissionController; Resources in
 * app/Http/Resources/Admin/ContactSubmissions). Every write refreshes the whole area, the sidebar's unviewed count included.
 */

export type ContactSubmissionRow = {
  id: string;
  name: string;
  enquiry_type: string;
  enquiry_type_badge_variant: string;
  subject: string;
};

export type ContactSubmissionDetail = ContactSubmissionRow & {
  email: string;
  phone: string;
  message: string;
  ip_address: string;
  user_agent: string;
  submitted_at: string;
};

export type ContactSubmissionList = { data: ContactSubmissionRow[]; meta: RangePageMeta; enquiry_types: Option[] };

export type ContactSubmissionFilters = { search: string; enquiry: string; datePreset: string; dateFrom: string; dateTo: string; page: number };

const SUBMISSIONS = '/admin/contact-submissions';
const submissionUrl = (id: string) => apiUrl(SUBMISSIONS, id);

export function useContactSubmissions(filters: ContactSubmissionFilters) {
  const custom = filters.datePreset === 'custom';

  return useQuery({
    queryKey: queryKeys.admin.contactSubmissions(filters),
    queryFn: async () => (await api.get<ContactSubmissionList>(SUBMISSIONS, {
      params: {
        page: filters.page,
        search: filters.search || undefined,
        enquiry_type: filters.enquiry,
        date_preset: filters.datePreset,
        date_from: custom ? filters.dateFrom || undefined : undefined,
        date_to: custom ? filters.dateTo || undefined : undefined,
      },
    })).data,
    placeholderData: keepPreviousData,
  });
}

/** Loads one submission in full. The server marks it viewed, so the sidebar's unviewed count refreshes. */
export function useOpenContactSubmission() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (id: string) => (await api.get<{ data: ContactSubmissionDetail }>(submissionUrl(id))).data.data,
    onSuccess: () => void queryClient.invalidateQueries({ queryKey: queryKeys.admin.contactSubmissionsUnviewed }),
    onError: () => toast({ title: t('admin.contact_submissions.contact_submission_not_found'), status: 'danger' }),
  });
}

/**
 * Queues the CSV export of the filtered list (the web route, not /api); a notification brings the download.
 * Toasts as it goes: queued, already running, or failed.
 */
export function useExportContactSubmissions() {
  return useQueuePanelExport('/admin-dashboard/exports/contact-submissions', (filters: Omit<ContactSubmissionFilters, 'page'>) => ({
    search: filters.search || undefined,
    date_preset: filters.datePreset !== 'all' ? filters.datePreset : undefined,
    date_from: filters.datePreset === 'custom' && filters.dateFrom !== '' ? filters.dateFrom : undefined,
    date_to: filters.datePreset === 'custom' && filters.dateTo !== '' ? filters.dateTo : undefined,
    enquiry_type: filters.enquiry !== 'all' ? filters.enquiry : undefined,
  }));
}

export function useDeleteContactSubmission() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(submissionUrl(id))).data,
    invalidates: [queryKeys.admin.contactSubmissionsRoot],
    success: t('admin.contact_submissions.contact_submission_deleted'),
    failure: t('admin.contact_submissions.could_not_delete_this_submission'),
  });
}
