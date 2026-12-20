import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { t } from '../../i18n/t';
import { toast } from '../../toast/toast';
import type { PhoneCountryOption } from '../../phone';
import { api } from '../client';
import { axiosMessage } from '../errors';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { unlinkBlockedReasons } from '../physio/patientProfile';
import { useQueuePanelExport } from '../queuePanelExport';
import { apiUrl } from '../url';
import type { Created, Deleted, NumberedPageMeta, Updated } from '../types';

/**
 * Admin patients: /api/admin/patients/* (AdminPatientController; Resources in app/Http/Resources/Admin/Patients).
 * Every write refreshes the whole area: the directory and every patient detail.
 */

export type AdminPatientRow = {
  /** Encrypted patient record id; null when the person has no therapist relationship left. */
  id: string | null;
  name: string;
  initials: string;
  file_no: string;
  email: string;
  phone_display: string;
  phone_kind: string | null;
  case_status: string;
  case_variant: 'warning' | 'neutral';
  is_active: boolean;
  relationship_count: number;
  therapist: { id: string | null; name: string; type: string | null } | null;
};

export type AdminPatientList = {
  data: AdminPatientRow[];
  meta: NumberedPageMeta;
  stats: { total: number; active: number; disabled: number; open: number; closed: number };
  phone_countries: PhoneCountryOption[];
};

export type AdminPatientFilters = { search: string; therapist: string; caseStatus: string; accountStatus: string; page: number };

/** One active therapist of the add-patient combobox; the browser filters the list on name, email, phone and type. */
export type AdminPatientTherapistOption = { id: string; name: string; type: string | null; email: string | null; phone: string | null };

export type AdminPatientSearchCriteria = { phone: string; first_name: string; last_name: string; date_of_birth: string; email: string };

export type AdminPatientSearchResult = {
  state: 'results' | 'notfound';
  results: Array<{ id: string; name: string; initials: string; phone: string | null; email: string | null; dob: string | null }>;
};

export type CreateAdminPatientFields = {
  first_name: string;
  middle_name: string;
  last_name: string;
  date_of_birth: string;
  gender: string;
  email: string;
  phone: string;
  therapist_id: string;
  /** Links this existing person instead of creating a new account. */
  existing_user_id: string | null;
  is_clinic_patient: boolean;
  is_private_patient: boolean;
  /** Blank sends an activation link instead. */
  password: string;
  guardian_first_name: string;
  guardian_last_name: string;
  guardian_phone: string;
  guardian_relationship: string;
  guardian_confirmed?: boolean;
  /** The "+ Create patient" path that skips the search: the server then checks the phone against the chosen therapist. */
  direct_create: boolean;
};

export type AdminPatientDeletion = {
  lines: string[];
  requires_guardian_ack: boolean;
  summary: { relationship_count: number; guardian_of_others_count: number; sole_guardian_of_others_count: number };
};

/** The unlink answer: done, or refused with the reasons the blocked dialog lists. */
export type AdminUnlinkResult = { unlinked: true } | { unlinked: false; reasons: string[] };

export type AdminGuardianFields = { first_name: string; last_name: string; phone: string; relationship: string };

/** The only `relationship` values the server accepts (StorePhysioPatientRules::GUARDIAN_RELATIONSHIPS, compared trimmed and lowercased). */
export const GUARDIAN_RELATIONSHIPS: readonly string[] = ['mother', 'father', 'son', 'daughter', 'legal guardian', 'grandparent', 'sibling', 'other'];

export type AdminGuardian = {
  id: string;
  name: string;
  phone_display: string | null;
  email: string | null;
  relationship: string;
  /** Other active patients this guardian also looks after, and whether they have logged in: the edit modal's notes. */
  active_patient_count: number;
  has_claimed_account: boolean;
  edit: AdminGuardianFields;
};

export type AdminPatientTherapist = {
  id: string | null;
  name: string;
  type: string | null;
  plan: string | null;
  file_no: string;
  first_visit: string | null;
};

/** The account's booking code (one for every therapist). Admin and the patient only. */
export type AdminPatientBookingCode = {
  value: string | null;
  /** False until the patient has activated the account. */
  can_regenerate: boolean;
};

export type AdminPatientPortal = {
  badge: 'active' | 'awaiting_first_login' | 'activation_pending' | 'not_activated';
  can_send: boolean;
  phone: string;
  recipient_label: string;
  uses_guardian_phone: boolean;
  has_prior_send: boolean;
  /** "2 hours ago" (server-formatted), null before the first send. */
  last_sent: string | null;
  guardian: { name: string; relationship: string | null; phone_display: string | null } | null;
};

export type AdminPatientIdentityFields = {
  first_name: string;
  last_name: string;
  middle_name: string;
  date_of_birth: string;
  gender: string;
  email: string;
  phone: string;
  nationality: string;
  blood_type: string;
  address: string;
};

export type AdminPatientDetail = {
  id: string;
  /** First and last name: the header title. */
  name: string;
  /** First, middle and last name. */
  full_name: string;
  initials: string;
  file_no: string;
  is_active: boolean;
  has_password: boolean;
  date_of_birth: string | null;
  /** "36 years". */
  age: string | null;
  gender: string | null;
  phone_display: string;
  email: string | null;
  nationality: string;
  blood_type: string;
  address: string;
  created_on: string | null;
  last_login_at: string;
  discipline: string | null;
  /** The therapist of this record: "View in therapist panel". */
  therapist: { id: string | null; name: string } | null;
  account: { account_type: string; created_by: string | null };
  /** Every therapist relationship of the person. */
  therapists: AdminPatientTherapist[];
  booking_code: AdminPatientBookingCode;
  portal: AdminPatientPortal;
  edit: AdminPatientIdentityFields;
  guardians: AdminGuardian[];
  guardians_need_phone: boolean;
  phone_countries: PhoneCountryOption[];
  nationalities: PhoneCountryOption[];
  blood_types: string[];
};

const PATIENTS = '/admin/patients';
const patientUrl = (id: string) => apiUrl(PATIENTS, id);
const refreshArea = [queryKeys.admin.patientsRoot] as const;

/** Queues the Excel export of the filtered list; the file arrives as a Download notification. */
export function useExportAdminPatients() {
  return useQueuePanelExport('/admin-dashboard/exports/patients', (filters: Omit<AdminPatientFilters, 'page'>) => ({
    search: filters.search || undefined,
    therapist_search: filters.therapist || undefined,
    case_status: filters.caseStatus !== 'all' ? filters.caseStatus : undefined,
    account_status: filters.accountStatus !== 'all' ? filters.accountStatus : undefined,
  }));
}

export function useAdminPatients(filters: AdminPatientFilters, enabled = true) {
  return useQuery({
    enabled,
    queryKey: queryKeys.admin.patients(filters),
    queryFn: async () => {
      try {
        return (await api.get<AdminPatientList>(PATIENTS, {
          params: {
            page: filters.page,
            search: filters.search,
            therapist_search: filters.therapist,
            case_status: filters.caseStatus,
            account_status: filters.accountStatus,
          },
        })).data;
      } catch (error) {
        // Searches are rate limited per admin; the list keeps its rows, so say why nothing changed.
        if (isAxiosError(error) && error.response?.status === 429) {
          toast({ id: 'admin-patients-throttled', title: t('admin.patients.too_many_searches'), body: axiosMessage(error), status: 'warning' });
        }
        throw error;
      }
    },
    placeholderData: keepPreviousData,
  });
}

/** The active therapists of the add-patient form: the whole list, as the Filament combobox. */
export function useAdminPatientTherapists(enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.admin.patientTherapists(''),
    enabled,
    queryFn: async () => (await api.get<{ data: AdminPatientTherapistOption[] }>(`${PATIENTS}/therapists`)).data.data,
  });
}

/** What a permanent delete removes; loads while `id` is set. */
export function useAdminPatientDeletion(id: string | null) {
  return useQuery({
    queryKey: queryKeys.admin.patientDeletion(id ?? ''),
    enabled: id !== null && id !== '',
    queryFn: async () => (await api.get<{ data: AdminPatientDeletion }>(`${patientUrl(id ?? '')}/deletion`)).data.data,
  });
}

export function useAdminPatient(id: string) {
  return useQuery({
    queryKey: queryKeys.admin.patient(id),
    enabled: id !== '',
    queryFn: async () => (await api.get<{ data: AdminPatientDetail }>(patientUrl(id))).data.data,
  });
}

/** The add-patient lookup: nothing is saved, so only a failure toasts. Too little to search on answers 422 on `phone`. */
export function useSearchPatientsForCreate() {
  return useApiMutation({
    mutationFn: async (criteria: AdminPatientSearchCriteria) =>
      (await api.post<{ data: AdminPatientSearchResult }>(`${PATIENTS}/search`, criteria)).data.data,
    success: null,
    failure: t('admin.patients.search_failed'),
    form: true,
  });
}

export function useCreateAdminPatient() {
  return useApiMutation({
    mutationFn: async (fields: CreateAdminPatientFields) => (await api.post<Created>(PATIENTS, fields)).data,
    invalidates: refreshArea,
    success: t('admin.patients.patient_created'),
    failure: t('admin.patients.could_not_create_patient'),
    form: true,
  });
}

/** A refused unlink is an answer, not an error: the page lists its reasons in the blocked dialog. */
export function useUnlinkAdminPatient() {
  return useApiMutation({
    mutationFn: async (id: string): Promise<AdminUnlinkResult> => {
      try {
        await api.post(`${patientUrl(id)}/unlink`, { confirm: 'DELETE' });
        return { unlinked: true };
      } catch (error) {
        const reasons = unlinkBlockedReasons(error);
        if (reasons.length > 0) return { unlinked: false, reasons };
        throw error;
      }
    },
    invalidates: refreshArea,
    success: (_id, result) => (result.unlinked
      ? { title: t('admin.patients.patient_unlinked'), body: t('admin.patients.patient_unlinked_body'), status: 'success' }
      : null),
    failure: t('admin.patients.cannot_unlink_patient'),
  });
}

export function useDeleteAdminPatient() {
  return useApiMutation({
    mutationFn: async ({ id, guardianAck }: { id: string; guardianAck: boolean }) =>
      (await api.delete<Deleted>(patientUrl(id), { data: { confirm: 'DELETE', guardian_ack: guardianAck } })).data,
    invalidates: refreshArea,
    success: () => ({ title: t('admin.patients.patient_deleted'), body: t('admin.patients.patient_deleted_body'), status: 'success' }),
    failure: t('admin.patients.cannot_delete_patient'),
  });
}

export function useSetAdminPatientActive(id: string) {
  return useApiMutation({
    mutationFn: async (active: boolean) =>
      (await api.patch<{ data: { is_active: boolean } }>(`${patientUrl(id)}/active`, { is_active: active })).data,
    invalidates: refreshArea,
    success: (active) => (active ? t('admin.patient_detail.patient_account_enabled') : t('admin.patient_detail.patient_account_disabled')),
    failure: t('admin.patient_detail.could_not_update_the_account'),
  });
}

/** A new booking code: the old one stops at once. The code comes back on the refreshed detail, so the answer is not read. 429 after five in an hour. */
export function useRegenerateAdminPatientBookingCode(id: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ data: { booking_code: string } }>(`${patientUrl(id)}/booking-code`)).data,
    invalidates: refreshArea,
    success: () => ({ title: t('admin.patient_detail.booking_code_regenerated'), status: 'success' }),
    failure: t('admin.patient_detail.could_not_regenerate_booking_code'),
  });
}

/** A rejected number or a send limit answers 422 on `phone`: the page shows it under the field. */
export function useSendAdminPatientActivation(id: string) {
  return useApiMutation({
    mutationFn: async (phone: string) => (await api.post<{ data: { sent: true } }>(`${patientUrl(id)}/activation`, { phone })).data,
    invalidates: refreshArea,
    success: () => ({ title: t('admin.patient_detail.activation_link_sent'), body: t('admin.patient_detail.activation_link_sent_body'), status: 'success' }),
    failure: t('admin.patient_detail.could_not_send_the_activation_link'),
    form: true,
  });
}

export type UpdateAdminPatientVariables = AdminPatientIdentityFields & { password: string; password_confirmation: string };

/** `password` set resets the login password too; the toast then reminds to share it. */
export function useUpdateAdminPatient(id: string) {
  return useApiMutation({
    mutationFn: async (fields: UpdateAdminPatientVariables) =>
      (await api.put<{ data: { updated: true; password_reset: boolean } }>(patientUrl(id), fields)).data,
    invalidates: refreshArea,
    success: (fields) => (fields.password.trim() !== ''
      ? t('admin.patient_detail.patient_updated_share_the_new_password_with_the')
      : t('admin.patient_detail.patient_identity_updated')),
    failure: t('admin.patient_detail.could_not_update_the_patient'),
    form: true,
  });
}

export function useUpdateAdminGuardian(patientId: string) {
  return useApiMutation({
    mutationFn: async ({ guardianId, ...fields }: AdminGuardianFields & { guardianId: string }) =>
      (await api.put<Updated>(apiUrl(patientUrl(patientId), 'guardians', guardianId), fields)).data,
    invalidates: refreshArea,
    success: t('admin.patient_detail.guardian_contact_updated'),
    failure: t('admin.patient_detail.could_not_update_the_guardian'),
    form: true,
  });
}

export function useRemoveAdminGuardian(patientId: string) {
  return useApiMutation({
    mutationFn: async (guardianId: string) =>
      (await api.delete<{ data: { removed: true } }>(apiUrl(patientUrl(patientId), 'guardians', guardianId))).data,
    invalidates: refreshArea,
    success: t('admin.patient_detail.guardian_relationship_removed'),
    failure: t('admin.patient_detail.could_not_remove_the_guardian'),
  });
}
