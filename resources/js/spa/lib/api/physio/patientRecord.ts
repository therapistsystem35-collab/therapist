import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import type { PhoneCountryOption } from '../../phone';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { axiosFieldErrors } from '../errors';
import { mutationFailure, useApiMutation, type FieldErrors } from '../mutation';
import { queryKeys } from '../queryKeys';
import type { Created, Deleted, Updated } from '../types';

/**
 * Physio patient record: subjective info and medical history
 * (/api/physio/patients/{patient}/subjective/*, /api/physio/patients/{patient}/medical-history/*;
 * PhysioSubjectiveInfoController, PhysioMedicalHistoryController). Resources in
 * app/Http/Resources/Physio/PatientRecord. Every write refreshes the whole area.
 *
 * Field names are the 422 keys: `profileForm.*` and `form_blood_type` for subjective info, the
 * `form_*` / `editForm_*` / `medForm_*` / `medEditForm_*` names for history records.
 */

export type ProfileForm = Record<string, string | number | null>;
export type NationalityOption = { iso: string; name: string; label: string; flag: string; pinned?: boolean };

/** SubjectiveInfoResource. */
export type SubjectiveInfo = {
  patient_id: string;
  reports_access: { label: string; can_resend: boolean };
  name: string;
  age: string | null;
  gender: string | null;
  nationality: string | null;
  active_cases: number;
  total_cases: number;
  next_appointment: { date: string | null; time: string | null } | null;
  links: { profile: string; appointments: string };
  profileForm: ProfileForm;
  form_blood_type: string;
  editable: string[];
  phone_countries: PhoneCountryOption[];
  nationalities: NationalityOption[];
};

export type SubjectiveHandoff = { guardian_name: string; relationship: string; patient_name: string };

/** A save answers the refreshed page, or (SubjectiveHandoffResource) the copy of the handoff confirm. */
export type SubjectiveSaveResult =
  | (SubjectiveInfo & { saved: true; requires_handoff_confirmation?: false; warning?: string | null })
  | { saved: false; requires_handoff_confirmation: true; handoff: SubjectiveHandoff };

export type SubjectiveTab = 'overview' | 'clinical';

export type HistoryNamed = { id: string; name: string; since: string | null; since_label: string | null; notes: string | null };
export type HistoryRehab = { id: string; condition: string; treatment_type: string | null; duration: string | null; clinic: string | null; notes: string | null };
export type HistorySurgery = { id: string; name: string; date: string | null; date_label: string | null; hospital: string | null; surgeon: string | null; notes: string | null };
export type HistoryMedication = { id: string; name: string; dosage: string | null; frequency: string | null; start_date: string | null; end_date: string | null; start_label: string | null; end_label: string | null };
export type PatientDocumentRow = { id: string; file_name: string; stem: string; category: string | null; file_type: string | null; size: string; date: string | null };

/** MedicalHistoryResource. */
export type MedicalHistory = {
  name: string;
  sleep_pattern: string | null;
  categories: string[];
  chronic: HistoryNamed[];
  allergies: HistoryNamed[];
  rehab: HistoryRehab[];
  surgical: HistorySurgery[];
  medications: HistoryMedication[];
  documents: PatientDocumentRow[];
};

export type HistorySection = 'chronic' | 'allergy' | 'rehab' | 'surgical' | 'medications';

const patientUrl = (patientId: string) => `/physio/patients/${encodeURIComponent(patientId)}`;
const historyUrl = (patientId: string, section: HistorySection | 'documents') => `${patientUrl(patientId)}/medical-history/${section}`;
const refreshArea = [queryKeys.physio.patientRecordRoot] as const;

export function useSubjectiveInfo(patientId: string) {
  return useQuery({
    queryKey: queryKeys.physio.subjective(patientId),
    enabled: patientId !== '',
    queryFn: async () => (await api.get<{ data: SubjectiveInfo }>(`${patientUrl(patientId)}/subjective`)).data.data,
  });
}

/**
 * Saves one tab. When the Overview save would move portal access from the guardian to the patient,
 * nothing is saved and the answer carries the handoff copy: repeat with `confirm_handoff: true`.
 * Toasts only a real save; `fieldErrors` holds the 422 bag of the last attempt.
 */
export function useSaveSubjectiveInfo(patientId: string) {
  const queryClient = useQueryClient();
  const mutation = useMutation({
    mutationFn: async ({ tab, ...body }: { tab: SubjectiveTab; profileForm: ProfileForm; form_blood_type: string; confirm_handoff: boolean }) =>
      (await api.put<{ data: SubjectiveSaveResult }>(`${patientUrl(patientId)}/subjective/${tab}`, body)).data.data,
    onSuccess: (result) => {
      if (!result.saved) return;
      toast({ title: t('physio.patient_record_toasts.subjective_saved'), status: 'success' });
      if (result.warning) toast({ title: result.warning, status: 'warning' });
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.patientRecordRoot });
    },
    onError: (error) => {
      const shown = mutationFailure(error, t('physio.patient_record_toasts.could_not_save'), true);
      if (shown !== null) toast({ ...shown, status: 'danger' });
    },
  });

  return { ...mutation, fieldErrors: axiosFieldErrors(mutation.error) as FieldErrors };
}

/** Asks a patient who declined again for access to their files (PhysioReportsAccessController). */
export function useResendReportsAccess(patientId: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ sent: boolean }>(`${patientUrl(patientId)}/reports-access/resend`)).data,
    invalidates: [...refreshArea, queryKeys.physio.patientProfileRoot],
    success: t('physio.reports_access.sent'),
    failure: t('physio.patient_record_toasts.could_not_resend'),
  });
}

export function useMedicalHistory(patientId: string) {
  return useQuery({
    queryKey: queryKeys.physio.medicalHistory(patientId),
    enabled: patientId !== '',
    queryFn: async () => (await api.get<{ data: MedicalHistory }>(`${patientUrl(patientId)}/medical-history`)).data.data,
  });
}

/** Adds a record (`id` null, `form_*` names) or edits one (`editForm_*` / `medEditForm_*` names). */
export function useSaveHistoryRecord(patientId: string) {
  return useApiMutation({
    mutationFn: async ({ section, id, fields }: { section: HistorySection; id: string | null; fields: Record<string, string> }) =>
      id === null
        ? (await api.post<Created>(historyUrl(patientId, section), fields)).data
        : (await api.put<Updated>(`${historyUrl(patientId, section)}/${encodeURIComponent(id)}`, fields)).data,
    invalidates: refreshArea,
    success: ({ id }) => (id === null ? t('physio.patient_record_toasts.record_added') : t('physio.patient_record_toasts.record_updated')),
    failure: t('physio.patient_record_toasts.could_not_save'),
    form: true,
  });
}

export function useDeleteHistoryRecord(patientId: string) {
  return useApiMutation({
    mutationFn: async ({ section, id }: { section: HistorySection; id: string }) =>
      (await api.delete<Deleted>(`${historyUrl(patientId, section)}/${encodeURIComponent(id)}`)).data,
    invalidates: refreshArea,
    success: t('physio.patient_record_toasts.record_deleted'),
    failure: t('physio.patient_record_toasts.could_not_delete'),
  });
}

/** 422 keys: `uploadFile`, `uploadCategory`. */
export function useUploadPatientDocument(patientId: string) {
  return useApiMutation({
    mutationFn: async ({ file, category }: { file: File | null; category: string }) => {
      const body = new FormData();
      if (file) body.append('uploadFile', file);
      if (category) body.append('uploadCategory', category);
      return (await api.post<Created>(historyUrl(patientId, 'documents'), body)).data;
    },
    invalidates: [...refreshArea, queryKeys.physio.patientProfileRoot],
    success: t('physio.patient_record_toasts.document_uploaded'),
    failure: t('physio.patient_record_toasts.could_not_upload'),
    form: true,
  });
}

/** 422 keys: `editFileName`, `editCategory`. The extension stays as it was. */
export function useUpdatePatientDocument(patientId: string) {
  return useApiMutation({
    mutationFn: async ({ id, ...fields }: { id: string; editFileName: string; editCategory: string }) =>
      (await api.put<Updated>(`${historyUrl(patientId, 'documents')}/${encodeURIComponent(id)}`, fields)).data,
    invalidates: [...refreshArea, queryKeys.physio.patientProfileRoot],
    success: t('physio.patient_record_toasts.document_updated'),
    failure: t('physio.patient_record_toasts.could_not_save'),
    form: true,
  });
}

export function useDeletePatientDocument(patientId: string) {
  return useApiMutation({
    mutationFn: async (id: string) => (await api.delete<Deleted>(`${historyUrl(patientId, 'documents')}/${encodeURIComponent(id)}`)).data,
    invalidates: [...refreshArea, queryKeys.physio.patientProfileRoot],
    success: t('physio.patient_record_toasts.document_deleted'),
    failure: t('physio.patient_record_toasts.could_not_delete'),
  });
}

/** A short-lived link to one patient document. Not an edit: no success toast, nothing to refresh. */
export function usePatientDocumentUrl(patientId: string) {
  return useMutation({
    mutationFn: async (id: string) => (await api.get<{ data: { url: string } }>(`${historyUrl(patientId, 'documents')}/${encodeURIComponent(id)}/url`)).data.data.url,
    onError: () => toast({ title: t('physio.patient_record_toasts.could_not_open_document'), status: 'danger' }),
  });
}
