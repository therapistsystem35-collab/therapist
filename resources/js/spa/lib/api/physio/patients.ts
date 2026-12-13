import { useQuery, keepPreviousData } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import type { PhoneCountryOption } from '../../phone';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, CursorPageMeta, Saved } from '../types';

/**
 * Physio patients list and the add-patient modal (/api/physio/patients*; PhysioPatientsController).
 * Resources in app/Http/Resources/Physio/Patients. Every write refreshes the whole list.
 *
 * Form field names are the 422 keys (`addForm_*`). A full caseload fails with a message only.
 */

export type PatientRow = {
  id: string;
  name: string;
  initials: string;
  phone: string;
  email: string | null;
  portal_label: string;
  portal_variant: string;
  has_open_case: boolean;
  is_pinned: boolean;
};

/** PhysioPatientListResource. */
export type PatientList = {
  rows: PatientRow[];
  stats: { caseload: number; open_cases: number; closed_cases: number; pinned_count: number; pin_limit: number };
  /** Pinned rows sort first (no filter applied); only then can they be dragged. */
  pin_sort: boolean;
  phone_countries: PhoneCountryOption[];
};

export type PatientFilters = { q: string; case: string; account: string; practice: string };

export type PatientSearchHit = {
  encrypted_user_id: string;
  full_name: string;
  initials: string;
  phone: string | null;
  email: string | null;
  already_mine: boolean;
  profile_url: string | null;
};

/** PatientSearchResultResource. */
export type PatientSearchResult = { state: 'results' | 'toomany' | 'notfound'; results: PatientSearchHit[] };

/** The add-patient modal. */
export type AddPatientFields = {
  addForm_phone: string;
  addForm_email: string;
  addForm_firstName: string;
  addForm_middleName: string;
  addForm_lastName: string;
  addForm_dob: string;
  addForm_gender: string;
  addForm_isClinicPatient: boolean;
  addForm_isPrivatePatient: boolean;
  addForm_hasGuardian: boolean;
  addForm_guardianFirstName: string;
  addForm_guardianLastName: string;
  addForm_guardianPhone: string;
  addForm_guardianRelationship: string;
  /** Ticked after the server says the guardian number belongs to someone with another name. */
  addForm_guardianConfirmed?: boolean;
};

const BASE = '/physio/patients';
const refreshArea = [queryKeys.physio.patientsRoot] as const;

/** `total` counts the rows matching the filters across every cursor page. */
export function usePhysioPatients(filters: PatientFilters, cursor: string | null) {
  return useQuery({
    queryKey: queryKeys.physio.patients({ ...filters, cursor: cursor ?? '' }),
    queryFn: async () => {
      const answer = (await api.get<{ data: PatientList; meta: CursorPageMeta; total: number }>(BASE, { params: { ...filters, cursor: cursor ?? undefined } })).data;
      return { ...answer.data, meta: answer.meta, total: answer.total };
    },
    placeholderData: keepPreviousData,
  });
}

/** One recently opened patient (/api/physio/recent-patients, RecentPatientResource). `id` is an EncryptedId. */
export type RecentPatient = { id: string; name: string; initials: string; file_no: string | null };

/** The therapist's recently opened patients, newest first (session only; patient page endpoints record visits). */
export function useRecentPatients(enabled = true) {
  return useQuery({
    queryKey: queryKeys.physio.recentPatients,
    queryFn: async () => (await api.get<{ data: RecentPatient[] }>('/physio/recent-patients')).data.data,
    enabled,
  });
}

/**
 * Looks for existing accounts before a new patient is created. A lookup, not an edit: no success
 * toast and nothing to refresh. The 422 keys are `addForm_phone` and `addForm_isClinicPatient`.
 */
export function useSearchPatients() {
  return useApiMutation({
    mutationFn: async (fields: AddPatientFields) => (await api.post<{ data: PatientSearchResult }>(`${BASE}/search`, fields)).data.data,
    success: null,
    failure: t('physio.practice_toasts.could_not_search_patients'),
    form: true,
  });
}

export function useCreatePatient() {
  return useApiMutation({
    mutationFn: async (fields: AddPatientFields) => (await api.post<Created>(BASE, fields)).data,
    invalidates: refreshArea,
    success: t('physio.practice_toasts.patient_created'),
    toastId: 'physio-patient-created',
    failure: t('physio.practice_toasts.could_not_add_patient'),
    form: true,
  });
}

/** Adds an existing account (a search hit) to this caseload. */
export function useLinkPatient() {
  return useApiMutation({
    mutationFn: async ({ userId, fields }: { userId: string; fields: AddPatientFields }) =>
      (await api.post<Created>(`${BASE}/link`, { ...fields, encrypted_user_id: userId })).data,
    invalidates: refreshArea,
    success: t('physio.practice_toasts.patient_linked'),
    failure: t('physio.practice_toasts.could_not_add_patient'),
    form: true,
  });
}

/** Pins or unpins `row`; past the pin limit it fails with the reason. */
export function useTogglePatientPin() {
  return useApiMutation({
    mutationFn: async (row: PatientRow) => (await api.post<{ data: { pinned: boolean } }>(apiUrl(BASE, row.id, 'pin'))).data,
    invalidates: refreshArea,
    success: (row) => (row.is_pinned ? t('physio.practice_toasts.patient_unpinned') : t('physio.practice_toasts.patient_pinned')),
    failure: t('physio.patients.could_not_update_the_pin'),
  });
}

/** The pinned rows in their new order, top first. */
export function useReorderPinnedPatients() {
  return useApiMutation({
    mutationFn: async (ids: string[]) => (await api.post<Saved>(`${BASE}/pins`, { ids })).data,
    invalidates: refreshArea,
    success: t('physio.practice_toasts.pin_order_saved'),
    failure: t('physio.patients.could_not_save_pinned_order_refreshing_the_list'),
  });
}
