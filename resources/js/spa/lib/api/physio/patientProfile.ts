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

/**
 * Physio patient profile: header, cases, reminders, activation, unlink and the global documents
 * modal's files (/api/physio/patients/{patient}/*; PhysioPatientProfileController), the booking
 * no-shows card (PhysioBookingStrikesController) and the health profile's sleep pattern
 * (PhysioSleepPatternController). Resources in app/Http/Resources/Physio/PatientProfile. Every write
 * refreshes everything about the patient (`queryKeys.physio.patientRoot`), patientRecord.ts included.
 */

export type ProfileCase = {
  id: string;
  title: string;
  cause: string | null;
  body_area: string | null;
  severity: string | null;
  status: string;
  injury_date: string | null;
  end_date: string | null;
  diagnose: string | null;
  injury_type: string | null;
  notes: string | null;
  discharge_summary: string | null;
  /** A key: translate it, never print it. */
  assessment: 'done' | 'pending';
  closed: boolean;
  href: string;
};

export type PatientProfile = {
  patient_id: string;
  name: string;
  initials: string;
  file_no: string | null;
  reminders_enabled: boolean;
  reminders_locked_by: string | null;
  can_remove: boolean;
  activation: { can_send: boolean; can_resend: boolean; phone: string };
  /** "36 yrs"; null without a birth date or under one year. */
  age: string | null;
  /** Whole years for the localised "N yrs"; same null rule as `age`. */
  age_years: number | null;
  /** Locale-neutral gender for the localised label. */
  gender_key: 'male' | 'female' | null;
  /** ISO `Y-m-d`; format it in the user's locale. */
  date_of_birth: string | null;
  /** Medical, surgical and rehab history rows plus the patient's documents. */
  health_profile_count: number;
  gender: string | null;
  /** Raw, for `tel:` links. */
  phone: string | null;
  /** The phone spaced for reading (PhoneDisplayFormatter). */
  phone_display: string | null;
  email: string | null;
  active_cases: number;
  total_cases: number;
  /** The first visit dated today or later that is not cancelled, whatever its time or status. */
  next_appointment: { date: string; time: string | null } | null;
  links: { appointments: string; patients: string };
  cases: ProfileCase[];
  body_areas: string[];
};

/** One file of the global documents modal (general or case files; not the medical history documents). */
export type ProfileFile = { id: string; kind: string; name: string; category: string | null; size: string; date: string; can_delete: boolean };

/** `key` is `general` or the encrypted case id; a closed case's group is not `open`. */
export type ProfileFileGroup = { key: string; title: string; open: boolean; files: ProfileFile[] };

export type BookingStrikes = { available: boolean; strikes: number };

/** The new and edit case modals; the 422 keys are `caseForm.<field>`. */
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

const fileUrl = (patientId: string, file: ProfileFile) => apiUrl(physioPatientUrl(patientId), 'documents', file.kind, file.id);
const refreshPatient = (patientId: string) => [queryKeys.physio.patientRoot(patientId)] as const;

export function usePatientProfile(patientId: string) {
  return useQuery({
    queryKey: queryKeys.physio.patientProfile(patientId),
    enabled: patientId !== '',
    queryFn: async () => (await api.get<{ data: PatientProfile }>(`${physioPatientUrl(patientId)}/profile`)).data.data,
  });
}

export function useProfileFiles(patientId: string, enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.physio.profileFiles(patientId),
    enabled: enabled && patientId !== '',
    queryFn: async () => (await api.get<{ data: ProfileFileGroup[] }>(`${physioPatientUrl(patientId)}/documents`)).data.data,
  });
}

/** `available: false` while online booking is off or the patient has no phone: the card stays hidden. */
export function useBookingStrikes(patientId: string) {
  return useQuery({
    queryKey: queryKeys.physio.bookingStrikes(patientId),
    enabled: patientId !== '',
    queryFn: async () => (await api.get<{ data: BookingStrikes }>(`${physioPatientUrl(patientId)}/booking-strikes`)).data.data,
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
    mutationFn: async (caseForm: CaseFields) =>
      (await api.post<Created>(`${physioPatientUrl(patientId)}/cases`, { caseForm })).data,
    invalidates: refreshPatient(patientId),
    success: t('physio.patients_patient_profile_page.case_created'),
    failure: t('physio.patients_patient_profile_page.could_not_save_the_case'),
    form: true,
  });
}

export function useUpdateCase(patientId: string) {
  return useApiMutation({
    mutationFn: async ({ id, ...caseForm }: CaseFields & { id: string }) =>
      (await api.put<Updated>(apiUrl(physioPatientUrl(patientId), 'cases', id), { caseForm })).data,
    invalidates: refreshPatient(patientId),
    success: t('physio.patients_patient_profile_page.case_updated'),
    failure: t('physio.patients_patient_profile_page.could_not_save_the_case'),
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

export function useResetPatientStrikes(patientId: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ data: { removed: number } }>(`${physioPatientUrl(patientId)}/booking-strikes/reset`)).data,
    invalidates: refreshPatient(patientId),
    success: t('physio.booking_strikes.reset_done'),
    failure: t('physio.booking_strikes.reset_failed'),
  });
}

/** Saves the health profile's sleep pattern; the 422 key is `sleepPatternForm`. */
export function useSaveSleepPattern(patientId: string) {
  return useApiMutation({
    mutationFn: async (sleepPatternForm: string) =>
      (await api.put<{ data: { sleep_pattern: string | null } }>(`${physioPatientUrl(patientId)}/sleep-pattern`, { sleepPatternForm })).data,
    invalidates: refreshPatient(patientId),
    success: t('physio.sleep_pattern.saved'),
    failure: t('physio.sleep_pattern.save_failed'),
    form: true,
  });
}
