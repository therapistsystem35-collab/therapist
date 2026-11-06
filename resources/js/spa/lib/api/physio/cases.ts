import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import type { Created, Deleted, Updated } from '../types';

/**
 * Physio case pages: case detail, the session panel, the brief sheet with its history and diff,
 * case documents and the case form type-ahead (/api/physio/patients/{patient}/cases/{case}/*,
 * /api/physio/case-suggestions; PhysioCaseDetailController, PhysioCaseSessionController,
 * PhysioCaseBriefHistoryController, PhysioCaseDocumentsController, PhysioCaseSuggestionsController).
 * Resources in app/Http/Resources/Physio/Cases. Every write refreshes the whole area.
 *
 * Request field names are the 422 keys (`caseEdit_*`, `sessionForm_*`, `paymentForm.amount`, …).
 * A write on a closed case fails on `case`.
 */

export type CaseEntry = { id: string; name: string; filled: boolean };
export type PainPoint = { x: number; y: number; severity: string };
export type CaseSessionCard = { id: string; date: string | null; date_label: string; duration: number | null; pain_before: number | null; pain_after: number | null };
export type CaseBriefUsage = { used: number; limit: number; remaining: number; percent: number; enabled: boolean };

/** CaseDetailResource. */
export type CaseDetail = {
  patient_id: string;
  case_id: string;
  patient_name: string;
  title: string;
  closed: boolean;
  status: string;
  status_label: string;
  injury_type: string | null;
  cause: string | null;
  diagnose: string | null;
  severity: string | null;
  severity_label: string | null;
  body_area: string | null;
  injury_date: string | null;
  injury_date_label: string | null;
  end_date: string | null;
  end_date_label: string | null;
  notes: string | null;
  discharge_summary: string | null;
  assessment_completed: boolean;
  body_areas: string[];
  referral: { label: string; value: string }[];
  referral_form: { reffered_by: string | null; referred_date: string | null; note: string | null; pmh: string | null; family_history: string | null; general_health_status: string | null; referral_medication: string | null; diagnosis: string | null };
  activities: { label: string; value: string | null }[];
  activities_form: { personal: string | null; work: string | null; leisure: string | null; devices: string | null };
  pain_points: PainPoint[];
  sessions: CaseSessionCard[];
  assessments: CaseEntry[];
  assignable_templates: { id: string; name: string }[];
  links: { profile: string; documents: string; patients: string };
  brief_enabled: boolean;
  usage: CaseBriefUsage;
};

/** CaseSessionResource. */
export type CaseSession = {
  id: string;
  date: string;
  date_label: string;
  duration: number | null;
  pain_before: number | null;
  pain_after: number | null;
  progression: string | null;
  notes: string | null;
  feedback: string | null;
  treatment: string | null;
  closed: boolean;
  exercises: { id: string; name: string; sets: number | null; reps: number | null; notes: string | null }[];
  exercises_without_dose: number;
  templates: CaseEntry[];
  payment: { total: string; count: number };
};

export type BriefSection = { heading?: string; body?: string; lines?: string[] };
export type BriefHistoryItem = { id: string; when: string; preview: string; canDelete: boolean };

/** CaseBriefResource. */
export type CaseBrief = {
  status: string;
  failed_message: string;
  can_generate: boolean;
  generate_label: string;
  generate_busy_label: string;
  has_english: boolean;
  has_arabic: boolean;
  sections_en: BriefSection[];
  sections_ar: BriefSection[];
  step_index: number;
  at_limit: boolean;
  usage: CaseBriefUsage;
  history: BriefHistoryItem[];
};

/** CaseBriefHistoryEntryResource. */
export type BriefHistoryEntry = { id: string; when: string; can_delete: boolean; sections: BriefSection[] };

export type BriefDiffRow = { path: string; kind: string; before: string | null; after: string | null };
/** CaseBriefDiffResource. */
export type BriefDiff = { has_snapshot: boolean; groups: Record<string, BriefDiffRow[]> };

export type CaseSuggestions = { titles: string[]; causes: string[]; injury_types: string[] };

export type CaseDocument = {
  id: string;
  file_name: string;
  file_name_preview: string;
  file_name_truncated: boolean;
  category: string | null;
  category_preview: string | null;
  category_truncated: boolean;
  file_type: string;
  size: string;
  date: string;
};

/** CaseDocumentsResource. */
export type CaseDocuments = { patient_id: string; case_id: string; title: string; closed: boolean; documents: CaseDocument[] };

export type ExerciseOption = { id: string; name: string };

/** The case info modal. */
export type CaseInfoFields = {
  caseEdit_diagnose: string;
  caseEdit_injury_type: string;
  caseEdit_cause: string;
  caseEdit_status: string;
  caseEdit_severity: string;
  caseEdit_body_area: string;
  caseEdit_notes: string | null;
  caseEdit_discharge_summary: string | null;
};

export type CaseReferralFields = {
  caseReferralEdit_reffered_by: string;
  caseReferralEdit_referred_date: string;
  caseReferralEdit_note: string;
  caseReferralEdit_pmh: string;
  caseReferralEdit_family_history: string;
  caseReferralEdit_general_health_status: string;
  caseReferralEdit_referral_medication: string;
  caseReferralEdit_diagnosis: string;
};

export type CaseActivitiesFields = {
  caseActivitiesEdit_activities_personal: string;
  caseActivitiesEdit_activities_work: string;
  caseActivitiesEdit_activities_leisure: string;
  caseActivitiesEdit_activities_devices: string;
};

/** The add session modal; the hook sends duration and pain as numbers. */
export type CaseSessionFields = {
  sessionForm_date: string;
  sessionForm_duration: string;
  sessionForm_pain_before: string;
  sessionForm_pain_after: string;
  sessionForm_notes: string;
};

type DeletedCase = { data: { deleted: true; redirect: string } };

const caseUrl = (patientId: string, caseId: string) => `/physio/patients/${encodeURIComponent(patientId)}/cases/${encodeURIComponent(caseId)}`;
const sessionUrl = (patientId: string, caseId: string, sessionId: string) => `${caseUrl(patientId, caseId)}/sessions/${encodeURIComponent(sessionId)}`;
const refreshArea = [queryKeys.physio.casesRoot] as const;
const saveFailed = t('physio.case_toasts.could_not_save');

export function useCaseDetail(patientId: string, caseId: string) {
  return useQuery({
    queryKey: queryKeys.physio.caseDetail(patientId, caseId),
    enabled: patientId !== '' && caseId !== '',
    queryFn: async () => (await api.get<{ data: CaseDetail }>(caseUrl(patientId, caseId))).data.data,
  });
}

export function useCaseSession(patientId: string, caseId: string, sessionId: string) {
  return useQuery({
    queryKey: queryKeys.physio.caseSession(patientId, caseId, sessionId),
    enabled: patientId !== '' && caseId !== '' && sessionId !== '',
    queryFn: async () => (await api.get<{ data: CaseSession }>(sessionUrl(patientId, caseId, sessionId))).data.data,
  });
}

/** Loaded when the brief sheet opens. */
export function useCaseBrief(patientId: string, caseId: string, enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.physio.caseBrief(patientId, caseId),
    enabled: enabled && patientId !== '' && caseId !== '',
    queryFn: async () => (await api.get<{ data: CaseBrief }>(`${caseUrl(patientId, caseId)}/brief`)).data.data,
  });
}

export function useCaseBriefDiff(patientId: string, caseId: string) {
  return useQuery({
    queryKey: queryKeys.physio.caseBriefDiff(patientId, caseId),
    queryFn: async () => (await api.get<{ data: BriefDiff }>(`${caseUrl(patientId, caseId)}/brief/diff`)).data.data,
  });
}

export function useCaseBriefEntry(patientId: string, caseId: string, briefId: string | null) {
  return useQuery({
    queryKey: queryKeys.physio.caseBriefEntry(patientId, caseId, briefId ?? ''),
    enabled: briefId !== null,
    queryFn: async () => (await api.get<{ data: BriefHistoryEntry }>(`${caseUrl(patientId, caseId)}/brief/history/${encodeURIComponent(briefId ?? '')}`)).data.data,
  });
}

/** Type-ahead lists for the case form. They never change at runtime, so one fetch per session is enough. */
export function useCaseSuggestions(enabled: boolean): CaseSuggestions | undefined {
  const query = useQuery({
    queryKey: queryKeys.physio.caseSuggestions,
    enabled,
    staleTime: Infinity,
    queryFn: async () => (await api.get<{ data: CaseSuggestions }>('/physio/case-suggestions')).data.data,
  });

  return query.data;
}

/** Active exercises for the session "add exercise" picker (the physio exercise library, first page). */
export function useSessionExerciseOptions(enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.physio.caseExercisePicker,
    enabled,
    queryFn: async () => (await api.get<{ data: ExerciseOption[] }>('/physio/exercises', { params: { active_status: 'active' } })).data.data,
  });
}

export function useCaseDocuments(patientId: string, caseId: string) {
  return useQuery({
    queryKey: queryKeys.physio.caseDocuments(patientId, caseId),
    enabled: patientId !== '' && caseId !== '',
    queryFn: async () => (await api.get<{ data: CaseDocuments }>(`${caseUrl(patientId, caseId)}/documents`)).data.data,
  });
}

export function useUpdateCaseInfo(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: CaseInfoFields) =>
      (await api.put<Updated>(`${caseUrl(patientId, caseId)}/info`, { ...fields, caseEdit_severity: fields.caseEdit_severity || null })).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.info_updated'),
    failure: saveFailed,
    form: true,
  });
}

export function useUpdateCaseNotes(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: { caseFieldEdit_notes: string }) => (await api.put<Updated>(`${caseUrl(patientId, caseId)}/notes`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.notes_updated'),
    failure: saveFailed,
    form: true,
  });
}

export function useUpdateCaseReferral(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: CaseReferralFields) => (await api.put<Updated>(`${caseUrl(patientId, caseId)}/referral`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.referral_updated'),
    failure: saveFailed,
    form: true,
  });
}

export function useUpdateCaseActivities(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: CaseActivitiesFields) => (await api.put<Updated>(`${caseUrl(patientId, caseId)}/activities`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.activities_updated'),
    failure: saveFailed,
    form: true,
  });
}

export function useUpdateCaseDischarge(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: { caseFieldEdit_discharge_summary: string }) => (await api.put<Updated>(`${caseUrl(patientId, caseId)}/discharge`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.discharge_updated'),
    failure: saveFailed,
    form: true,
  });
}

export function useCloseCase(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: { closeCaseForm_end_date: string }) => (await api.post<Updated>(`${caseUrl(patientId, caseId)}/close`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.case_closed'),
    failure: saveFailed,
    form: true,
  });
}

export function useReopenCase(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<Updated>(`${caseUrl(patientId, caseId)}/reopen`)).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.case_reopened'),
    failure: saveFailed,
  });
}

/** `confirm` must be the word DELETE. Answers where to go next (`data.redirect`). */
export function useDeleteCase(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (confirm: string) => (await api.delete<DeletedCase>(caseUrl(patientId, caseId), { data: { confirm } })).data,
    invalidates: [...refreshArea, queryKeys.physio.patientProfileRoot],
    success: t('physio.case_toasts.case_deleted'),
    failure: t('physio.case_toasts.could_not_delete'),
  });
}

export function useSaveCasePainMap(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: { points: PainPoint[] }) => (await api.put<Updated>(`${caseUrl(patientId, caseId)}/pain-map`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.pain_map_saved'),
    failure: saveFailed,
    form: true,
  });
}

/** To the case, or to a session when `sessionId` is set. */
export function useAssignCaseTemplate(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async ({ sessionId, template_id }: { sessionId: string | null; template_id: string }) =>
      (await api.post<Updated>(`${sessionId === null ? caseUrl(patientId, caseId) : sessionUrl(patientId, caseId, sessionId)}/templates`, { template_id })).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.template_assigned'),
    failure: saveFailed,
    form: true,
  });
}

/** Queues a brief; answers the refreshed sheet. A closed case or a used-up quota fails with the reason. */
export function useStartCaseBrief(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ data: CaseBrief }>(`${caseUrl(patientId, caseId)}/brief`)).data,
    invalidates: [...refreshArea, queryKeys.physio.briefUsage],
    success: t('physio.case_toasts.brief_started'),
    failure: t('physio.case_toasts.could_not_start_brief'),
  });
}

/** Removes an archived brief from the history; the request count does not change. */
export function useRemoveBriefHistoryEntry(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (briefId: string) => (await api.delete<Deleted>(`${caseUrl(patientId, caseId)}/brief/history/${encodeURIComponent(briefId)}`)).data,
    invalidates: refreshArea,
    success: t('physio.case_brief_history.removed'),
    failure: t('physio.case_toasts.could_not_remove_brief'),
  });
}

/** Answers the new session id. */
export function useAddCaseSession(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: CaseSessionFields) =>
      (await api.post<Created>(`${caseUrl(patientId, caseId)}/sessions`, {
        sessionForm_date: fields.sessionForm_date,
        sessionForm_duration: fields.sessionForm_duration === '' ? null : Number(fields.sessionForm_duration),
        sessionForm_pain_before: Number(fields.sessionForm_pain_before),
        sessionForm_pain_after: Number(fields.sessionForm_pain_after),
        sessionForm_notes: fields.sessionForm_notes,
      })).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.session_added'),
    failure: saveFailed,
    form: true,
  });
}

/** `confirm` must be the word DELETE. */
export function useDeleteCaseSession(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async ({ sessionId, confirm }: { sessionId: string; confirm: string }) =>
      (await api.delete<Deleted>(sessionUrl(patientId, caseId, sessionId), { data: { confirm } })).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.session_deleted'),
    failure: t('physio.case_toasts.could_not_delete'),
  });
}

export function useSaveSessionTreatment(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async ({ sessionId, ...fields }: { sessionId: string; sessionTreatmentDraft: string }) =>
      (await api.put<Updated>(`${sessionUrl(patientId, caseId, sessionId)}/treatment`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.treatment_saved'),
    failure: saveFailed,
    form: true,
  });
}

export function useAddSessionExercise(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async ({ sessionId, ...fields }: { sessionId: string; exerciseForm_exercise_id: string }) =>
      (await api.post<Created>(`${sessionUrl(patientId, caseId, sessionId)}/exercises`, fields)).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.exercise_added'),
    failure: saveFailed,
    form: true,
  });
}

/** 422 keys are `paymentForm.amount` and `paymentForm.transactionDate`. */
export function useRecordSessionPayment(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async ({ sessionId, amount, transactionDate }: { sessionId: string; amount: string; transactionDate: string }) =>
      (await api.post<{ data: { recorded: true } }>(`${sessionUrl(patientId, caseId, sessionId)}/payment`, { paymentForm: { amount, transactionDate } })).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.payment_recorded'),
    failure: saveFailed,
    form: true,
  });
}

/** Upload and delete answer with the refreshed list, which replaces the cached one at once. */
export function useUploadCaseDocument(patientId: string, caseId: string) {
  const queryClient = useQueryClient();

  return useApiMutation({
    mutationFn: async ({ file, category }: { file: File | null; category: string }) => {
      const body = new FormData();
      if (file) body.append('caseUploadFile', file);
      body.append('caseUploadCategory', category);
      const list = (await api.post<{ data: CaseDocuments }>(`${caseUrl(patientId, caseId)}/documents`, body)).data.data;
      queryClient.setQueryData(queryKeys.physio.caseDocuments(patientId, caseId), list);
      return list;
    },
    invalidates: refreshArea,
    success: t('physio.case_toasts.document_uploaded'),
    failure: t('physio.case_toasts.could_not_upload'),
    form: true,
  });
}

export function useDeleteCaseDocument(patientId: string, caseId: string) {
  const queryClient = useQueryClient();

  return useApiMutation({
    mutationFn: async (documentId: string) => {
      const list = (await api.delete<{ data: CaseDocuments }>(`${caseUrl(patientId, caseId)}/documents/${encodeURIComponent(documentId)}`)).data.data;
      queryClient.setQueryData(queryKeys.physio.caseDocuments(patientId, caseId), list);
      return list;
    },
    invalidates: refreshArea,
    success: t('physio.case_toasts.document_deleted'),
    failure: t('physio.case_toasts.could_not_delete'),
  });
}

/** A short-lived link to one case document. Not an edit: no success toast, nothing to refresh. */
export function useCaseDocumentUrl(patientId: string, caseId: string) {
  return useMutation({
    mutationFn: async (documentId: string) =>
      (await api.get<{ data: { url: string } }>(`${caseUrl(patientId, caseId)}/documents/${encodeURIComponent(documentId)}/url`)).data.data.url,
    onError: () => toast({ title: t('physio.case_toasts.could_not_open_document'), status: 'danger' }),
  });
}
