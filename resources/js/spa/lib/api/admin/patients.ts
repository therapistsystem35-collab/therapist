import { useMutation, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import type { PhoneCountryOption } from '../../phone';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { axiosFieldErrors } from '../errors';
import { mutationFailure, useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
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

export type AdminPatientTherapistOption = { id: string; name: string; type: string | null };

export type AdminPatientSearchCriteria = { phone: string; first_name: string; last_name: string; date_of_birth: string; email: string };

export type AdminPatientSearchResult = {
  state: 'results' | 'notfound';
  results: Array<{ id: string; name: string; initials: string; phone: string | null; email: string | null; dob: string | null }>;
};

export type CreateAdminPatientFields = {
  first_name: string;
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
};

export type AdminPatientDeletion = { lines: string[]; requires_guardian_ack: boolean; summary: Record<string, unknown> };

export type AdminGuardianFields = { first_name: string; last_name: string; phone: string; relationship: string };

/** The only `relationship` values the server accepts (StorePhysioPatientRules::GUARDIAN_RELATIONSHIPS, compared trimmed and lowercased). */
export const GUARDIAN_RELATIONSHIPS: readonly string[] = ['mother', 'father', 'legal guardian', 'grandparent', 'sibling', 'other'];

export type AdminGuardian = { id: string; name: string; phone_display: string; relationship: string; edit: AdminGuardianFields };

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
  name: string;
  initials: string;
  file_no: string;
  is_active: boolean;
  date_of_birth: string | null;
  age: number | null;
  gender: string;
  phone_display: string;
  email: string | null;
  nationality: string;
  blood_type: string;
  address: string;
  created_on: string | null;
  last_login_at: string;
  discipline: string | null;
  therapist: { id: string | null; name: string } | null;
  portal: { badge: string; can_send: boolean; phone: string };
  edit: AdminPatientIdentityFields;
  guardians: AdminGuardian[];
  phone_countries: PhoneCountryOption[];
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

export function useAdminPatients(filters: AdminPatientFilters) {
  return useQuery({
    queryKey: queryKeys.admin.patients(filters),
    queryFn: async () => (await api.get<AdminPatientList>(PATIENTS, {
      params: {
        page: filters.page,
        search: filters.search,
        therapist_search: filters.therapist,
        case_status: filters.caseStatus,
        account_status: filters.accountStatus,
      },
    })).data,
  });
}

/** Therapist suggestions of the add-patient form; asks once the term has two characters. */
export function useAdminPatientTherapists(term: string, enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.admin.patientTherapists(term),
    enabled: enabled && term.trim().length > 1,
    queryFn: async () => (await api.get<{ data: AdminPatientTherapistOption[] }>(`${PATIENTS}/therapists`, { params: { q: term } })).data.data,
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
  const mutation = useMutation({
    mutationFn: async (criteria: AdminPatientSearchCriteria) =>
      (await api.post<{ data: AdminPatientSearchResult }>(`${PATIENTS}/search`, criteria)).data.data,
    onError: (error) => {
      const shown = mutationFailure(error, t('admin.patients.search_failed'), true);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
  });

  return { ...mutation, fieldErrors: axiosFieldErrors(mutation.error) };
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

export function useUnlinkAdminPatient() {
  return useApiMutation({
    mutationFn: async (id: string) =>
      (await api.post<{ data: { unlinked: true } }>(`${patientUrl(id)}/unlink`, { confirm: 'DELETE' })).data,
    invalidates: refreshArea,
    success: t('admin.patients.patient_unlinked'),
    failure: t('admin.patients.cannot_unlink_patient'),
  });
}

export function useDeleteAdminPatient() {
  return useApiMutation({
    mutationFn: async ({ id, guardianAck }: { id: string; guardianAck: boolean }) =>
      (await api.delete<Deleted>(patientUrl(id), { data: { confirm: 'DELETE', guardian_ack: guardianAck } })).data,
    invalidates: refreshArea,
    success: t('admin.patients.patient_deleted'),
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

export function useSendAdminPatientActivation(id: string) {
  return useApiMutation({
    mutationFn: async (phone: string) => (await api.post<{ data: { sent: true } }>(`${patientUrl(id)}/activation`, { phone })).data,
    invalidates: refreshArea,
    success: t('admin.patient_detail.activation_link_sent'),
    failure: t('admin.patient_detail.could_not_send_the_activation_link'),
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
