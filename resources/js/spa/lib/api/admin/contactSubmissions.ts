import axios, { isAxiosError } from 'axios';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { clientToast, toast } from '../../toast/toast';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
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
const submissionUrl = (id: string) => `${SUBMISSIONS}/${encodeURIComponent(id)}`;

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
  return useMutation({
    mutationFn: async (filters: Omit<ContactSubmissionFilters, 'page'>) => {
      const fields: Record<string, string> = {};
      if (filters.search !== '') fields.search = filters.search;
      if (filters.datePreset !== 'all') fields.date_preset = filters.datePreset;
      if (filters.datePreset === 'custom' && filters.dateFrom !== '') fields.date_from = filters.dateFrom;
      if (filters.datePreset === 'custom' && filters.dateTo !== '') fields.date_to = filters.dateTo;
      if (filters.enquiry !== 'all') fields.enquiry_type = filters.enquiry;

      clientToast(t('admin.contact_submissions.export_csv_queued'), t('admin.contact_submissions.we_ll_add_a_download_notification_to_your'), 'pending');
      const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
      const response = await axios.post<{ status?: string; title?: string; body?: string }>('/admin-dashboard/exports/contact-submissions', fields, {
        withCredentials: true,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
      });

      return response.data;
    },
    onSuccess: (data) => {
      if (data.status === 'already_in_progress') {
        clientToast(data.title || t('admin.contact_submissions.export_already_in_progress'), data.body || '', 'pending');
      }
    },
    onError: (error) => {
      const data = isAxiosError(error) ? error.response?.data as { title?: string; body?: string } | undefined : undefined;
      clientToast(data?.title || t('admin.contact_submissions.export_failed'), data?.body || t('admin.contact_submissions.please_try_again'));
    },
  });
}

export function useDeleteContactSubmission() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(submissionUrl(id))).data,
    invalidates: [queryKeys.admin.contactSubmissionsRoot],
    success: t('admin.contact_submissions.contact_submission_deleted'),
    failure: t('admin.contact_submissions.could_not_delete_this_submission'),
  });
}
