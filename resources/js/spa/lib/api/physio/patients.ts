import { useQuery, keepPreviousData } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import type { Created, CursorPageMeta, Saved } from '../types';
import type { PatientSearchHitData, PatientSearchResultData, PhysioPatientListData, PhysioPatientRowData, RecentPatientRowData } from '../generated/api';

/**
 * Physio patients list and the add-patient modal (/api/physio/patients*; PhysioPatientsController).
 * Shapes in app/Http/Data/Physio/Patients (types generated into ../generated/api.ts). Every write refreshes the whole list.
 *
 * Form field names are the 422 keys (the field name). A full caseload fails with a message only.
 */

export type PatientRow = PhysioPatientRowData;

/** `pin_sort`: pinned rows sort first (no filter applied); only then can they be dragged. */
export type PatientList = PhysioPatientListData;

export type PatientFilters = { q: string; case: string; account: string; practice: string };

export type PatientSearchHit = PatientSearchHitData;

export type PatientSearchResult = PatientSearchResultData;

/** The add-patient modal. */
export type AddPatientFields = {
  phone: string;
  email: string;
  first_name: string;
  middle_name: string;
  last_name: string;
  date_of_birth: string;
  gender: string;
  is_clinic_patient: boolean;
  is_private_patient: boolean;
  has_guardian: boolean;
  guardian_first_name: string;
  guardian_last_name: string;
  guardian_phone: string;
  guardian_relationship: string;
  /** Ticked after the server says the guardian number belongs to someone with another name. */
  guardian_confirmed?: boolean;
};

const BASE = '/physio/patients';
const refreshArea = [queryKeys.physio.patientsRoot] as const;

/** `total` counts the rows matching the filters across every cursor page. */
export function usePhysioPatients(filters: PatientFilters, cursor: string | null) {
  return useQuery({
    queryKey: queryKeys.physio.patients({ ...filters, cursor: cursor ?? '' }),
    queryFn: async ({ signal }) => {
      const answer = (await api.get<{ data: PatientList; meta: CursorPageMeta; total: number }>(BASE, { params: { ...filters, cursor: cursor ?? undefined }, signal })).data;
      return { ...answer.data, meta: answer.meta, total: answer.total };
    },
    placeholderData: keepPreviousData,
  });
}

/** One recently opened patient (/api/physio/recent-patients). `id` is an EncryptedId. */
export type RecentPatient = RecentPatientRowData;

/** The therapist's recently opened patients, newest first (session only; patient page endpoints record visits). */
export function useRecentPatients(enabled = true) {
  return useQuery({
    queryKey: queryKeys.physio.recentPatients,
    queryFn: async ({ signal }) => (await api.get<{ data: RecentPatient[] }>('/physio/recent-patients', { signal })).data.data,
    enabled,
  });
}

/**
 * Looks for existing accounts before a new patient is created. A lookup, not an edit: no success
 * toast and nothing to refresh. The 422 keys are `phone` and `is_clinic_patient`.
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
