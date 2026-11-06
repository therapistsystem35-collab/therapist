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
 * Physio patient profile: header, cases, reminders, activation, unlink and global documents
 * (/api/physio/patients/{patient}/*; PhysioPatientProfileController), the booking no-shows card
 * (PhysioBookingStrikesController), the health profile's sleep pattern (PhysioSleepPatternController)
 * and the reports access resend (PhysioReportsAccessController). Resources in
 * app/Http/Resources/Physio/PatientProfile. Every write refreshes the whole area.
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
  assessment: string;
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
  age: string | null;
  gender: string | null;
  phone: string | null;
  email: string | null;
  active_cases: number;
  total_cases: number;
  next_appointment: { date: string; time: string | null } | null;
  folders: { key: string; href: string; title: string; count: string; filled: boolean; desc: string }[];
  links: { appointments: string; patients: string };
  cases: ProfileCase[];
  body_areas: string[];
};

export type PatientDocumentFile = { id: string; kind: string; name: string; category: string | null; size: string; date: string; can_delete: boolean };

/** `key` is `general` or the encrypted case id; a closed case's group is not `open`. */
export type PatientDocumentGroup = { key: string; title: string; open: boolean; files: PatientDocumentFile[] };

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

const documentUrl = (patientId: string, file: PatientDocumentFile) => apiUrl(physioPatientUrl(patientId), 'documents', file.kind, file.id);
const refreshArea = [queryKeys.physio.patientProfileRoot] as const;

export function usePatientProfile(patientId: string) {
  return useQuery({
    queryKey: queryKeys.physio.patientProfile(patientId),
    enabled: patientId !== '',
    queryFn: async () => (await api.get<{ data: PatientProfile }>(`${physioPatientUrl(patientId)}/profile`)).data.data,
  });
}

export function usePatientDocuments(patientId: string, enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.physio.patientDocuments(patientId),
    enabled: enabled && patientId !== '',
    queryFn: async () => (await api.get<{ data: PatientDocumentGroup[] }>(`${physioPatientUrl(patientId)}/documents`)).data.data,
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
export function usePatientFileUrl(patientId: string) {
  return useDocumentUrl(
    async (file: PatientDocumentFile) => (await api.get<{ data: { url: string } }>(apiUrl(documentUrl(patientId, file), 'url'))).data.data.url,
    t('physio.patient_record_toasts.could_not_open_document'),
  );
}

export function useCreateCase(patientId: string) {
  return useApiMutation({
    mutationFn: async (caseForm: CaseFields) =>
      (await api.post<Created>(`${physioPatientUrl(patientId)}/cases`, { caseForm })).data,
    invalidates: refreshArea,
    success: t('physio.patients_patient_profile_page.case_created'),
    failure: t('physio.patients_patient_profile_page.could_not_save_the_case'),
    form: true,
  });
}

export function useUpdateCase(patientId: string) {
  return useApiMutation({
    mutationFn: async ({ id, ...caseForm }: CaseFields & { id: string }) =>
      (await api.put<Updated>(apiUrl(physioPatientUrl(patientId), 'cases', id), { caseForm })).data,
    invalidates: refreshArea,
    success: t('physio.patients_patient_profile_page.case_updated'),
    failure: t('physio.patients_patient_profile_page.could_not_save_the_case'),
    form: true,
  });
}

export function useSetPatientReminders(patientId: string) {
  return useApiMutation({
    mutationFn: async (enabled: boolean) => (await api.put<Updated>(`${physioPatientUrl(patientId)}/reminders`, { enabled })).data,
    invalidates: refreshArea,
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
    invalidates: refreshArea,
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
    invalidates: refreshArea,
    success: t('physio.patients_patient_profile_page.activation_link_sent'),
    failure: t('physio.patients_patient_profile_page.could_not_send_the_activation_link'),
  });
}

/** `group` is `general` or the encrypted id of an open case. */
export function useUploadPatientDocument(patientId: string) {
  return useApiMutation({
    mutationFn: async ({ group, file }: { group: string; file: File }) => {
      const body = toFormData({ group, files: [file] });
      return (await api.post<{ data: { saved: number } }>(`${physioPatientUrl(patientId)}/documents`, body)).data;
    },
    invalidates: refreshArea,
    success: t('physio.patients_patient_profile_page.file_added'),
    failure: t('physio.patients_patient_profile_page.could_not_upload_the_file'),
  });
}

export function useDeletePatientDocument(patientId: string) {
  return useApiMutation({
    mutationFn: async (file: PatientDocumentFile) => (await api.delete<Deleted>(documentUrl(patientId, file))).data,
    invalidates: refreshArea,
    success: t('physio.patients_patient_profile_page.file_deleted'),
    failure: t('physio.patients_patient_profile_page.could_not_delete_the_file'),
  });
}

export function useResetPatientStrikes(patientId: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ data: { removed: number } }>(`${physioPatientUrl(patientId)}/booking-strikes/reset`)).data,
    invalidates: refreshArea,
    success: t('physio.booking_strikes.reset_done'),
    failure: t('physio.booking_strikes.reset_failed'),
  });
}

/** Saves the health profile's sleep pattern; the 422 key is `sleepPatternForm`. */
export function useSaveSleepPattern(patientId: string) {
  return useApiMutation({
    mutationFn: async (sleepPatternForm: string) =>
      (await api.put<{ data: { sleep_pattern: string | null } }>(`${physioPatientUrl(patientId)}/sleep-pattern`, { sleepPatternForm })).data,
    invalidates: [...refreshArea, queryKeys.physio.medicalHistory(patientId)],
    success: t('physio.sleep_pattern.saved'),
    failure: t('physio.sleep_pattern.save_failed'),
    form: true,
  });
}

/** For a patient who declined sharing reports and has logged into the portal; any other case answers 422. */
export function useResendReportsAccess(patientId: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ data: { sent: true } }>(`${physioPatientUrl(patientId)}/reports-access/resend`)).data,
    invalidates: [...refreshArea, queryKeys.physio.subjective(patientId)],
    success: t('physio.reports_access.sent'),
    failure: t('physio.reports_access.resend_failed'),
  });
}
