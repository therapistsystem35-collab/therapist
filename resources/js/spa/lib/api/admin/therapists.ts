import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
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
  /** `days`: time left, grace days left, or days since the end when read only. */
  plan_state?: { state: 'active' | 'expiring' | 'grace' | 'read_only' | 'cancelled' | 'none'; days: number | null };
};

export type TherapistList = {
  data: TherapistRow[];
  meta: NumberedPageMeta;
  stats: { total: number; active: number; expiring_soon: number; states?: Record<string, number> };
  plans: NamedOption[];
  phone_countries: PhoneCountryOption[];
};

export type TherapistFilters = { search: string; status: string; planId: string; ending: string; page: number; planState?: string };

/** An active plan in the create and assign-plan pickers. */
export type PlanOption = {
  id: string;
  name: string;
  price: number;
  durations: number[];
  duration_days: number | null;
  allows_custom: boolean;
  discount: { type: 'percentage' | 'fixed'; value: number; label: string; desc: string; durations: number[]; durations_label: string } | null;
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
  /** Admin switch: the therapist may change filled identity fields of patients only they follow. */
  can_edit_patient_identity: boolean;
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
  storage: { used_label: string; quota_label: string; status: string; used_percent: number; file_count: number; remaining_label: string };
};

/** SubscriptionTableRowFormatter::formatHistoryRow; `plan_name`, `discount` and `notes` may be `{text, title}`. */
export type SubscriptionHistoryRow = {
  id: string;
  plan_name: unknown;
  duration: unknown;
  total_price: unknown;
  discount: unknown;
  notes: unknown;
  status_label: unknown;
  status_variant: unknown;
  created_at: unknown;
};

/** ValidityDayRowFormatter::formatRow; `notes` is `{text, title}`. */
export type ValidityDayRow = { id: string; days: string; notes: { text: string; title: string }; created_at: string };

export type EndDateChangeRow = { changed_at: string | null; old_ends_at: string | null; new_ends_at: string | null; reason: string; by: string | null; reference: string | null };

export type TherapistSubscriptions = {
  plan: string;
  status: string;
  renewal_date: string;
  ends_at: string;
  ends_at_human: string;
  days_remaining: number | null;
  ends_state: string;
  end_date_changes?: EndDateChangeRow[];
  history: { data: SubscriptionHistoryRow[]; meta: NumberedPageMeta };
  validity_days: { data: ValidityDayRow[]; meta: NumberedPageMeta };
};

export type QuotaRow = { id: string; type_label: string; amount: string; note: { text: string; title: string }; created_at: string };

export type TherapistQuota = {
  total_patients: number;
  max_patients: number | null;
  plan_max_patients: number | null;
  plan_max_patients_unlimited: boolean;
  extra_patients: number;
  patient_limit_breakdown: string;
  remaining_patients_label: string;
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

export function useTherapists(filters: TherapistFilters, enabled = true) {
  return useQuery({
    enabled,
    queryKey: queryKeys.admin.therapists(filters),
    queryFn: async () => (await api.get<TherapistList>(BASE, {
      params: {
        page: filters.page,
        search: filters.search,
        status: filters.status,
        plan_id: filters.planId || undefined,
        ending_within: filters.ending,
        plan_state: filters.planState && filters.planState !== 'all' ? filters.planState : undefined,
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

/** `validityPage` pages the added-days table that comes with the history. */
export function useTherapistSubscriptions(id: string, filters: { page: number; search: string; status: string; validityPage: number }) {
  return useQuery({
    queryKey: queryKeys.admin.therapistSubscriptions(id, filters.page, filters.search, filters.status, filters.validityPage),
    queryFn: async () => (await api.get<{ data: TherapistSubscriptions }>(`${therapistUrl(id)}/subscriptions`, {
      params: { page: filters.page, search: filters.search, status: filters.status, validity_page: filters.validityPage },
    })).data.data,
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
      ? { title: t('admin.therapist_create_modal.therapist_created_successfully'), body: t('admin.therapist_create_modal.an_activation_link_will_be_sent_by_whats'), status: 'success' }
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
    failure: t('admin.therapist_details.could_not_update_therapist'),
    form: true,
  });
}

/** Turns one therapist account on (`active: true`) or off. */
export function useSetTherapistActive() {
  return useApiMutation({
    mutationFn: async ({ id, active }: { id: string; active: boolean }) =>
      (await api.patch<{ data: { is_active: boolean } }>(`${therapistUrl(id)}/active`, { is_active: active })).data,
    invalidates: refreshArea,
    success: ({ active }) => (active
      ? t('admin.therapists.therapist_activated')
      : { title: t('admin.therapists.therapist_deactivated'), status: 'warning' }),
    failure: t('admin.therapists.could_not_update_the_account'),
  });
}

/** Turns the "Can edit patient identity" switch on or off for one therapist. */
export function useSetPatientIdentityPermission() {
  return useApiMutation({
    mutationFn: async ({ id, enabled }: { id: string; enabled: boolean }) =>
      (await api.patch<{ data: { can_edit_patient_identity: boolean } }>(`${therapistUrl(id)}/patient-identity-permission`, { can_edit_patient_identity: enabled })).data,
    invalidates: refreshArea,
    success: ({ enabled }) => (enabled ? t('admin.therapist_details.patient_identity_allowed') : t('admin.therapist_details.patient_identity_locked')),
    failure: t('admin.therapist_details.could_not_update_patient_identity'),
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
    success: t('admin.therapist_details.activation_link_sent_the_therapist_will_receive_a'),
    failure: t('admin.therapist_details.could_not_resend'),
  });
}

/** Queues the full data export; a 409 means one is already running, which is a warning, not a failure. */
export function useStartTherapistExport(id: string) {
  return useApiMutation({
    mutationFn: async () => {
      try {
        return { running: null, ...(await api.post<{ data: ExportStatus }>(`${therapistUrl(id)}/export`)).data };
      } catch (error) {
        if (isAxiosError(error) && error.response?.status === 409) {
          return { running: String(error.response.data?.message ?? '') };
        }
        throw error;
      }
    },
    invalidates: refreshArea,
    success: (_variables, result) => (result.running === null
      ? t('admin.therapist_details.export_started_you_ll_be_notified_when_it')
      : { title: result.running || t('admin.therapist_details.an_export_is_already_in_progress_for_this'), status: 'warning' }),
    failure: t('admin.therapist_details.could_not_start_the_export'),
  });
}

/** The assign-plan form: `custom_discount_percent` goes with a custom duration only, `include_discount` with a catalog discount. */
export type AssignPlanFields = {
  plan_id: string;
  duration_months: string;
  custom_discount_percent: string | null;
  include_discount: string;
  extra_days: string;
  extra_days_notes: string;
  keep_remaining_days?: string;
};

export function useAssignTherapistPlan(id: string) {
  return useApiMutation({
    mutationFn: async (fields: AssignPlanFields) =>
      (await api.post<{ data: { assigned: true; extra_days_failed: boolean } }>(`${therapistUrl(id)}/subscriptions`, fields)).data,
    invalidates: refreshArea,
    success: (_fields, result) => (result.data.extra_days_failed
      ? { title: t('admin.therapist_details.subscription_assigned_but_extra_days_failed'), body: t('admin.therapist_details.the_plan_was_assigned_successfully_but_the_optional'), status: 'warning' }
      : t('admin.therapist_details.subscription_assigned_successfully')),
    failure: t('admin.therapist_details.could_not_update_subscription'),
    form: true,
  });
}

export function useAddTherapistDays(id: string) {
  return useApiMutation({
    mutationFn: async (fields: { days: string; notes: string }) => (await api.post(`${therapistUrl(id)}/subscription-days`, fields)).data,
    invalidates: refreshArea,
    success: t('admin.therapist_details.subscription_days_added_successfully'),
    failure: t('admin.therapist_details.could_not_update_subscription'),
    form: true,
  });
}

export function useSendReferralGift(id: string) {
  return useApiMutation({
    mutationFn: async (fields: { notes: string }) => (await api.post(`${therapistUrl(id)}/referral-gift`, fields)).data,
    invalidates: refreshArea,
    success: t('admin.therapist_details.referral_gift_sent_successfully'),
    failure: t('admin.therapist_details.could_not_update_subscription'),
    form: true,
  });
}

export function useAddQuotaIncrease(id: string) {
  return useApiMutation({
    mutationFn: async (fields: { nb: string; note: string }) => (await api.post(`${therapistUrl(id)}/quota`, { type: 'patients', ...fields })).data,
    invalidates: refreshArea,
    success: t('admin.therapist_details.quota_increase_recorded'),
    failure: t('admin.therapist_details.could_not_add_quota_increase'),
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
