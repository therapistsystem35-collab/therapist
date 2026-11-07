import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import type { PhoneCountryOption } from '../../phone';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, Deleted, NamedOption, NumberedPageMeta } from '../types';

/**
 * Admin therapist directory and therapist page: /api/admin/therapists/* (AdminTherapistController,
 * AdminTherapistSubscriptionController, AdminTherapistQuotaController, AdminTherapistActivityController;
 * Resources in app/Http/Resources/Admin/Therapists). Every write refreshes the whole area.
 */

export type TherapistRow = {
  id: string;
  name: string;
  initials: string;
  type: string;
  phone_display: string;
  email: string;
  subscription: { label: string; variant: 'success' | 'danger' | 'neutral' };
  is_active: boolean;
};

export type TherapistList = {
  data: TherapistRow[];
  meta: NumberedPageMeta;
  stats: { total: number; active: number; expiring_soon: number };
  plans: NamedOption[];
  phone_countries: PhoneCountryOption[];
};

export type TherapistFilters = { search: string; status: string; planId: string; ending: string; page: number };

/** An active plan in the create and assign-plan pickers. */
export type PlanOption = {
  id: string;
  name: string;
  price: number;
  durations: number[];
  duration_days: number | null;
  allows_custom: boolean;
  discount: { type: 'percentage' | 'fixed'; value: number; label: string; desc: string; durations: number[] } | null;
};

export type TherapistFormOptions = { plans: PlanOption[]; phone_countries: PhoneCountryOption[] };

export type ExportStatus = {
  status: string | null;
  progress_percent: number | null;
  current_step: string | null;
  patients_processed: number | null;
  total_patients: number | null;
  eta_seconds: number | null;
};

export type TherapistEdit = {
  first_name: string;
  middle_name: string;
  last_name: string;
  email: string;
  phone: string;
  date_of_birth: string;
  type: string;
  license_nb: string;
  clinic_address: string;
};

export type TherapistDetail = {
  id: string;
  name: string;
  email: string;
  initials: string;
  is_active: boolean;
  can_resend_activation: boolean;
  has_known_password: boolean;
  account_status: string;
  subscription_plan: string;
  subscription_status: string;
  total_patients: number;
  patient_limit_breakdown: string;
  extra_patients: number;
  plan_max_patients: number | null;
  plan_max_patients_unlimited: boolean;
  max_patients: number | null;
  specialty: string;
  registration_date: string;
  last_login_at: string;
  phone: string;
  phone_display: string;
  reminder_mode: string;
  reminder_mode_label: string;
  reminder_time_label: string;
  renewal_date: string;
  subscription_ends_at: string;
  subscription_ends_at_human: string;
  subscription_days_remaining: number | null;
  subscription_ends_state: string;
  edit: TherapistEdit;
  export: ExportStatus;
  storage: { used_label: string; status: string; used_percent: number; file_count: number; remaining_label: string };
};

/** SubscriptionTableRowFormatter::formatHistoryRow; `plan_name` may be `{text}`. */
export type SubscriptionHistoryRow = { id: string; plan_name: unknown; duration: unknown; total_price: unknown; status_label: unknown; created_at: unknown };

export type TherapistSubscriptions = {
  plan: string;
  status: string;
  renewal_date: string;
  ends_at: string;
  ends_at_human: string;
  days_remaining: number | null;
  ends_state: string;
  history: { data: SubscriptionHistoryRow[]; meta: NumberedPageMeta };
  validity_days: { data: Array<Record<string, string>>; meta: NumberedPageMeta };
};

export type QuotaRow = { id: string; type_label: string; amount: string; created_at: string };

export type TherapistQuota = {
  total_patients: number;
  max_patients: number | null;
  plan_max_patients: number | null;
  plan_max_patients_unlimited: boolean;
  extra_patients: number;
  patient_limit_breakdown: string;
  limits: { data: QuotaRow[]; meta: NumberedPageMeta };
};

export type TherapistActivity = { activation: number; reminders: number; total: number; period_label: string };

export type CreateTherapistFields = TherapistEdit & {
  password: string;
  password_confirmation: string;
  plan_id: string;
  duration_months: string;
  custom_discount_percent: string | null;
  include_discount: string;
};

export type UpdateTherapistFields = TherapistEdit & { password: string; password_confirmation: string };

const BASE = '/admin/therapists';
const therapistUrl = (id: string) => apiUrl(BASE, id);
const refreshArea = [queryKeys.admin.therapistsRoot] as const;

export function useTherapists(filters: TherapistFilters) {
  return useQuery({
    queryKey: queryKeys.admin.therapists(filters),
    queryFn: async () => (await api.get<TherapistList>(BASE, {
      params: {
        page: filters.page,
        search: filters.search,
        status: filters.status,
        plan_id: filters.planId || undefined,
        ending_within: filters.ending,
      },
    })).data,
    placeholderData: keepPreviousData,
  });
}

export function useTherapistFormOptions(enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.admin.therapistOptions,
    enabled,
    queryFn: async () => (await api.get<{ data: TherapistFormOptions }>(`${BASE}/options`)).data.data,
  });
}

/** Polls every 3 s while an export is queued or running. */
export function useTherapist(id: string) {
  return useQuery({
    queryKey: queryKeys.admin.therapist(id),
    enabled: id !== '',
    queryFn: async () => (await api.get<{ data: TherapistDetail }>(therapistUrl(id))).data.data,
    refetchInterval: (query) => {
      const status = query.state.data?.export.status;
      return status === 'pending' || status === 'generating' ? 3000 : false;
    },
  });
}

export function useTherapistSubscriptions(id: string, filters: { page: number; search: string; status: string }) {
  return useQuery({
    queryKey: queryKeys.admin.therapistSubscriptions(id, filters.page, filters.search, filters.status),
    queryFn: async () => (await api.get<{ data: TherapistSubscriptions }>(`${therapistUrl(id)}/subscriptions`, { params: filters })).data.data,
    placeholderData: (previous, previousQuery) => (previousQuery?.queryKey.includes(id) ? previous : undefined),
  });
}

export function useTherapistQuota(id: string, page: number) {
  return useQuery({
    queryKey: queryKeys.admin.therapistQuota(id, page),
    queryFn: async () => (await api.get<{ data: TherapistQuota }>(`${therapistUrl(id)}/quota`, { params: { page } })).data.data,
    placeholderData: (previous, previousQuery) => (previousQuery?.queryKey.includes(id) ? previous : undefined),
  });
}

export function useTherapistActivity(id: string, period: string, range: { from: string; to: string }) {
  return useQuery({
    queryKey: queryKeys.admin.therapistActivity(id, period, range.from, range.to),
    queryFn: async () => (await api.get<{ data: TherapistActivity }>(`${therapistUrl(id)}/activity`, {
      params: { period, from: range.from || undefined, to: range.to || undefined },
    })).data.data,
  });
}

export function useCreateTherapist() {
  return useApiMutation({
    mutationFn: async (fields: CreateTherapistFields) => (await api.post<Created>(BASE, fields)).data,
    invalidates: refreshArea,
    success: (fields) => (fields.password.trim() === ''
      ? t('admin.therapist_create_modal.an_activation_link_will_be_sent_by_whats')
      : t('admin.therapist_create_modal.therapist_created_successfully')),
    failure: t('admin.therapist_create_modal.could_not_create_therapist'),
    form: true,
  });
}

export function useUpdateTherapist(id: string) {
  return useApiMutation({
    mutationFn: async (fields: UpdateTherapistFields) => (await api.put<{ data: TherapistDetail }>(therapistUrl(id), fields)).data,
    invalidates: refreshArea,
    success: t('admin.therapist_details.therapist_updated_successfully'),
    failure: t('admin.therapist_details.could_not_save_the_therapist'),
    form: true,
  });
}

/** Turns one therapist account on (`active: true`) or off. */
export function useSetTherapistActive() {
  return useApiMutation({
    mutationFn: async ({ id, active }: { id: string; active: boolean }) =>
      (await api.patch<{ data: { is_active: boolean } }>(`${therapistUrl(id)}/active`, { is_active: active })).data,
    invalidates: refreshArea,
    success: ({ active }) => (active ? t('admin.therapists.therapist_activated') : t('admin.therapists.therapist_deactivated')),
    failure: t('admin.therapists.could_not_update_the_account'),
  });
}

export function useDeleteTherapist() {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(therapistUrl(id))).data,
    invalidates: refreshArea,
    success: t('admin.therapists.therapist_deleted'),
    failure: t('admin.therapists.cannot_delete_therapist'),
  });
}

export function useResendTherapistActivation(id: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ data: { queued: true } }>(`${therapistUrl(id)}/activation`)).data,
    success: t('admin.therapist_details.activation_whats_app_queued_the_therapist_will_receive'),
    failure: t('admin.therapist_details.could_not_resend'),
  });
}

/** Queues the full data export; a 409 means one is already running (the detail query shows it). */
export function useStartTherapistExport(id: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ data: ExportStatus }>(`${therapistUrl(id)}/export`)).data,
    invalidates: refreshArea,
    success: t('admin.therapist_details.export_started_you_ll_be_notified_when_it'),
    failure: t('admin.therapist_details.could_not_start_the_export'),
  });
}

export function useAssignTherapistPlan(id: string) {
  return useApiMutation({
    mutationFn: async (fields: { plan_id: string; duration_months: string; extra_days: string }) =>
      (await api.post<{ data: { assigned: true; extra_days_failed: boolean } }>(`${therapistUrl(id)}/subscriptions`, { ...fields, include_discount: '0' })).data,
    invalidates: refreshArea,
    success: (_fields, result) => (result.data.extra_days_failed
      ? { title: t('admin.therapist_details.subscription_assigned_but_extra_days_failed'), status: 'warning' }
      : t('admin.therapist_details.subscription_assigned_successfully')),
    failure: t('admin.therapist_details.could_not_assign_the_subscription'),
    form: true,
  });
}

export function useAddTherapistDays(id: string) {
  return useApiMutation({
    mutationFn: async (fields: { days: string; notes: string }) => (await api.post(`${therapistUrl(id)}/subscription-days`, fields)).data,
    invalidates: refreshArea,
    success: t('admin.therapist_details.subscription_days_added_successfully'),
    failure: t('admin.therapist_details.could_not_add_subscription_days'),
    form: true,
  });
}

export function useSendReferralGift(id: string) {
  return useApiMutation({
    mutationFn: async (fields: { notes: string }) => (await api.post(`${therapistUrl(id)}/referral-gift`, fields)).data,
    invalidates: refreshArea,
    success: t('admin.therapist_details.referral_gift_sent_successfully'),
    failure: t('admin.therapist_details.could_not_send_the_referral_gift'),
    form: true,
  });
}

export function useAddQuotaIncrease(id: string) {
  return useApiMutation({
    mutationFn: async (fields: { nb: string; note: string }) => (await api.post(`${therapistUrl(id)}/quota`, { type: 'patients', ...fields })).data,
    invalidates: refreshArea,
    success: t('admin.therapist_details.quota_increase_recorded'),
    failure: t('admin.therapist_details.could_not_add_the_quota_increase'),
    form: true,
  });
}

export function useRemoveQuotaIncrease(id: string) {
  return useApiMutation({
    mutationFn: async (limitId: string) => (await api.delete(apiUrl(therapistUrl(id), 'quota', limitId))).data,
    invalidates: refreshArea,
    success: t('admin.therapist_details.quota_increase_removed'),
    failure: t('admin.therapist_details.could_not_remove_the_quota_increase'),
  });
}
