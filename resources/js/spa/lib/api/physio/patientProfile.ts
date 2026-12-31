import { isAxiosError } from 'axios';
import { useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useDocumentUrl } from '../documentUrl';
import { toFormData } from '../formData';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl, physioPatientUrl } from '../url';
import type { Created, Deleted, Updated } from '../types';
import type { BookingStrikesData, PatientProfileData, ProfileCaseData, ProfileFileData, ProfileFileGroupData } from '../generated/api';

/**
 * Physio patient profile: header, cases, reminders, activation, unlink and the global documents
 * modal's files (/api/physio/patients/{patient}/*; PhysioPatientProfileController), and the missed
 * online-booking badge (PhysioBookingStrikesController). Shapes in app/Http/Data/Physio/PatientProfile (generated types). Every write
 * refreshes everything about the patient (`queryKeys.physio.patientRoot`), patientRecord.ts included.
 */

/** `assessment` is a key: translate it, never print it. */
export type ProfileCase = ProfileCaseData;

/**
 * `age` is "36 yrs", null without a birth date or under one year; `age_years` the whole years for the localised
 * label (same null rule); `date_of_birth` ISO, to format in the user's locale; `phone` raw for `tel:` links.
 */
export type PatientProfile = Omit<PatientProfileData, 'gender_key'> & {
  /** Locale-neutral gender for the localised label. */
  gender_key: 'male' | 'female' | null;
};

/** One file of the global documents modal (general or case files; not the medical history documents). */
export type ProfileFile = ProfileFileData;

/** `key` is `general` or the encrypted case id; a closed case's group is not `open`. */
export type ProfileFileGroup = ProfileFileGroupData;

export type BookingStrikes = BookingStrikesData;

/** The new and edit case modals; each 422 key is the field name. */
export type CaseFields = {
  title: string;
  body_area: string;
  severity: string;
  injury_type: string;
  cause: string;
  injury_date: string;
  diagnose: string;
  notes: string;
  discharge_summary: string;
  status: string;
  end_date: string;
};

/** The New case modal sends these only: the server starts every new case as active and open-ended. */
export type NewCaseFields = Omit<CaseFields, 'discharge_summary' | 'status' | 'end_date'>;

const fileUrl = (patientId: string, file: ProfileFile) => apiUrl(physioPatientUrl(patientId), 'documents', file.kind, file.id);
const refreshPatient = (patientId: string) => [queryKeys.physio.patientRoot(patientId)] as const;

export function usePatientProfile(patientId: string) {
  return useQuery({
    queryKey: queryKeys.physio.patientProfile(patientId),
    enabled: patientId !== '',
    queryFn: async ({ signal }) => (await api.get<{ data: PatientProfile }>(`${physioPatientUrl(patientId)}/profile`, { signal })).data.data,
  });
}

export function useProfileFiles(patientId: string, enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.physio.profileFiles(patientId),
    enabled: enabled && patientId !== '',
    queryFn: async ({ signal }) => (await api.get<{ data: ProfileFileGroup[] }>(`${physioPatientUrl(patientId)}/documents`, { signal })).data.data,
  });
}

/** `available: false` while online booking is off or the patient has no phone: the badge stays hidden. */
export function useBookingStrikes(patientId: string) {
  return useQuery({
    queryKey: queryKeys.physio.bookingStrikes(patientId),
    enabled: patientId !== '',
    queryFn: async ({ signal }) => (await api.get<{ data: BookingStrikes }>(`${physioPatientUrl(patientId)}/booking-strikes`, { signal })).data.data,
  });
}

/** A short-lived download link of one file of the documents modal; opened in a new tab, never cached. */
export function useProfileFileUrl(patientId: string) {
  return useDocumentUrl(
    async (file: ProfileFile) => (await api.get<{ data: { url: string } }>(apiUrl(fileUrl(patientId, file), 'url'))).data.data.url,
    t('physio.patient_record_toasts.could_not_open_document'),
  );
}

export function useCreateCase(patientId: string) {
  return useApiMutation({
    mutationFn: async (fields: NewCaseFields) =>
      (await api.post<Created>(`${physioPatientUrl(patientId)}/cases`, fields)).data,
    invalidates: refreshPatient(patientId),
    success: t('physio.patients_patient_profile_page.case_created'),
    failure: t('physio.patients_patient_profile_page.could_not_save_the_case'),
    form: true,
  });
}

export function useUpdateCase(patientId: string) {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: CaseFields & { id: string }) =>
      (await api.put<Updated>(apiUrl(physioPatientUrl(patientId), 'cases', id), fields)).data,
    invalidates: refreshPatient(patientId),
    success: t('physio.patients_patient_profile_page.case_updated'),
    failure: t('physio.patients_patient_profile_page.could_not_save_the_case'),
    form: true,
  });
}

export type PracticeSetting = Pick<PatientProfile, 'is_clinic_patient' | 'is_private_patient'>;

/** Also refreshes the patients list, which filters by practice. */
export function useSetPracticeSetting(patientId: string) {
  return useApiMutation({
    mutationFn: async (fields: PracticeSetting) => (await api.put<Updated>(`${physioPatientUrl(patientId)}/practice-setting`, fields)).data,
    invalidates: [...refreshPatient(patientId), queryKeys.physio.patientsRoot],
    success: t('physio.patients_patient_profile_page.practice_setting_updated'),
    failure: t('physio.patients_patient_profile_page.could_not_update_the_practice_setting'),
    form: true,
  });
}

export function useSetPatientReminders(patientId: string) {
  return useApiMutation({
    mutationFn: async (enabled: boolean) => (await api.put<Updated>(`${physioPatientUrl(patientId)}/reminders`, { enabled })).data,
    invalidates: refreshPatient(patientId),
    success: (enabled) => (enabled
      ? t('physio.patients_patient_profile_page.reminders_turned_on')
      : t('physio.patients_patient_profile_page.reminders_turned_off')),
    failure: t('physio.patients_patient_profile_page.could_not_update_reminders'),
  });
}

/** A refused removal answers 422 with every reason under `reasons`: read them with `unlinkBlockedReasons`. */
export function useUnlinkPatient(patientId: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<Deleted>(`${physioPatientUrl(patientId)}/unlink`, { confirm: 'DELETE' })).data,
    invalidates: refreshPatient(patientId),
    success: t('physio.patients_patient_profile_page.patient_removed_from_your_list'),
    failure: t('physio.patients_patient_profile_page.could_not_remove_this_patient'),
  });
}

/** Why the server kept the patient on the list; empty for any other failure. */
export function unlinkBlockedReasons(error: unknown): string[] {
  if (!isAxiosError(error) || error.response?.status !== 422) return [];
  const reasons = (error.response.data as { errors?: { reasons?: unknown } } | undefined)?.errors?.reasons;
  return Array.isArray(reasons) ? reasons.filter((reason): reason is string => typeof reason === 'string') : [];
}

export function useSendPatientActivation(patientId: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ data: { sent: true } }>(`${physioPatientUrl(patientId)}/activation`)).data,
    invalidates: refreshPatient(patientId),
    success: t('physio.patients_patient_profile_page.activation_link_sent'),
    failure: t('physio.patients_patient_profile_page.could_not_send_the_activation_link'),
  });
}

/** `group` is `general` or the encrypted id of an open case. */
export function useUploadProfileFile(patientId: string) {
  return useApiMutation({
    mutationFn: async ({
      group,
      file,
      onProgress,
    }: {
      group: string;
      file: File;
      onProgress?: (percent: number) => void;
    }) => {
      const body = toFormData({ group, files: [file] });
      return (
        await api.post<{ data: { saved: number } }>(`${physioPatientUrl(patientId)}/documents`, body, {
          onUploadProgress: (event) => {
            if (!event.total) return;
            onProgress?.(Math.round((event.loaded / event.total) * 100));
          },
        })
      ).data;
    },
    invalidates: refreshPatient(patientId),
    success: t('physio.patients_patient_profile_page.file_added'),
    failure: t('physio.patients_patient_profile_page.could_not_upload_the_file'),
  });
}

export function useDeleteProfileFile(patientId: string) {
  return useApiMutation({
    mutationFn: async (file: ProfileFile) => (await api.delete<Deleted>(fileUrl(patientId, file))).data,
    invalidates: refreshPatient(patientId),
    success: t('physio.patients_patient_profile_page.file_deleted'),
    failure: t('physio.patients_patient_profile_page.could_not_delete_the_file'),
  });
}
