import { useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useDocumentUrl } from '../documentUrl';
import { toFormData } from '../formData';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl, physioPatientUrl } from '../url';
import type { Created, Deleted, NamedOption, Updated } from '../types';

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
export type CaseSessionCard = { id: string; date: string | null; date_label: string; duration: number | null; pain_before: number | null; pain_after: number | null; case_ordinal: number | null };
/** An assigned template on the case page (Referral & Assessment block); the labels are server-formatted days. */
export type CaseAssessment = CaseEntry & { assigned_at_label: string | null; filled_at_label: string | null };
/** PainProgressionService::buildChartPayload: one point per session with pain data, in date order. */
export type PainProgressionPoint = { label: string; ordinal: number; before: number | null; after: number | null; progression: string | null };
export type PainProgression = { hasChart: boolean; points: PainProgressionPoint[]; totalSessions: number; sessionsWithPainData: number };
export type CaseBriefUsage = { used: number; limit: number; remaining: number; percent: number; enabled: boolean };
/** PhysicalExamSystemTemplates::summarize — Inspection / ROM read-out for the Exam tab. */
export type CasePhysicalExam = {
  inspection: string | null;
  palpation: string | null;
  rom_strength_recorded: boolean;
  has_any_data: boolean;
};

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
  physical_exam: CasePhysicalExam;
  discharge_summary: string | null;
  assessment_completed: boolean;
  body_areas: string[];
  referral: { label: string; value: string }[];
  referral_form: { reffered_by: string | null; referred_date: string | null; note: string | null; pmh: string | null; family_history: string | null; general_health_status: string | null; referral_medication: string | null; diagnosis: string | null };
  activities: { label: string; value: string | null }[];
  activities_form: { personal: string | null; work: string | null; leisure: string | null; devices: string | null };
  pain_points: PainPoint[];
  pain_progression: PainProgression;
  sessions: CaseSessionCard[];
  assessments: CaseAssessment[];
  assignable_templates: NamedOption[];
  links: { profile: string; documents: string; patients: string };
  brief_enabled: boolean;
  usage: CaseBriefUsage;
};

/** CaseSessionResource (the session panel extends it in caseSession.ts). */
export type CaseSession = {
  id: string;
  case_ordinal: number | null;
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
export type CaseDocuments = { patient_id: string; patient_name: string; case_id: string; title: string; closed: boolean; documents: CaseDocument[] };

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
  sessionForm_progression: string;
  sessionForm_pain_before: string;
  sessionForm_pain_after: string;
  sessionForm_notes: string;
  sessionForm_feedback: string;
};

/** GET /cases/{case}/templates/{entry}: one assigned template with its SurveyJS schema and saved answers. */
export type CaseTemplateEntry = {
  id: string;
  name: string;
  filled: boolean;
  filled_at: string | null;
  filled_at_label: string | null;
  assigned_at: string | null;
  assigned_at_label: string | null;
  read_only: boolean;
  schema: Record<string, unknown>;
  answers: Record<string, unknown>;
};

type DeletedCase = { data: { deleted: true; redirect: string } };

const caseUrl = (patientId: string, caseId: string) => apiUrl(physioPatientUrl(patientId), 'cases', caseId);
const refreshArea = [queryKeys.physio.casesRoot] as const;
const saveFailed = t('physio.case_toasts.could_not_save');

export function useCaseDetail(patientId: string, caseId: string) {
  return useQuery({
    queryKey: queryKeys.physio.caseDetail(patientId, caseId),
    enabled: patientId !== '' && caseId !== '',
    queryFn: async () => (await api.get<{ data: CaseDetail }>(caseUrl(patientId, caseId))).data.data,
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
    queryFn: async () => (await api.get<{ data: BriefHistoryEntry }>(apiUrl(caseUrl(patientId, caseId), 'brief', 'history', briefId ?? ''))).data.data,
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
    invalidates: [...refreshArea, queryKeys.physio.patientRoot(patientId)],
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

/** Assigns a template to the case (the session panel assigns to a session in caseSession.ts). */
export function useAssignCaseTemplate(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async ({ template_id }: { template_id: string }) =>
      (await api.post<Updated>(`${caseUrl(patientId, caseId)}/templates`, { template_id })).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.template_assigned'),
    failure: saveFailed,
    form: true,
  });
}

/** Loaded while the fill / view modal is open. GET works on a closed case (`read_only`). */
export function useCaseTemplateEntry(patientId: string, caseId: string, entryId: string | null) {
  return useQuery({
    queryKey: queryKeys.physio.caseTemplateEntry(patientId, caseId, entryId ?? ''),
    enabled: entryId !== null && patientId !== '' && caseId !== '',
    queryFn: async () => (await api.get<{ data: CaseTemplateEntry }>(apiUrl(caseUrl(patientId, caseId), 'templates', entryId ?? ''))).data.data,
  });
}

/** The whole answers object (`field_{id}` → value); an empty value on an optional field deletes it. 422 keys are `answers.field_{id}`. */
export function useSaveCaseTemplateEntry(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async ({ entryId, answers }: { entryId: string; answers: Record<string, unknown> }) =>
      (await api.put<Updated>(apiUrl(caseUrl(patientId, caseId), 'templates', entryId), { answers })).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.template_saved'),
    failure: saveFailed,
    form: true,
  });
}

export function useDeleteCaseTemplateEntry(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (entryId: string) => (await api.delete<Deleted>(apiUrl(caseUrl(patientId, caseId), 'templates', entryId))).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.template_removed'),
    failure: t('physio.case_toasts.could_not_delete'),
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
    mutationFn: async (briefId: string) => (await api.delete<Deleted>(apiUrl(caseUrl(patientId, caseId), 'brief', 'history', briefId))).data,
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
        sessionForm_progression: fields.sessionForm_progression,
        sessionForm_notes: fields.sessionForm_notes,
        sessionForm_feedback: fields.sessionForm_feedback,
      })).data,
    invalidates: refreshArea,
    success: t('physio.case_toasts.session_added'),
    failure: saveFailed,
    form: true,
  });
}

/** Upload and delete answer with the refreshed list, which replaces the cached one at once. */
export function useUploadCaseDocument(patientId: string, caseId: string) {
  const queryClient = useQueryClient();

  return useApiMutation({
    mutationFn: async ({ file, category }: { file: File | null; category: string }) => {
      const body = toFormData({ caseUploadFile: file, caseUploadCategory: category });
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
      const list = (await api.delete<{ data: CaseDocuments }>(apiUrl(caseUrl(patientId, caseId), 'documents', documentId))).data.data;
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
  return useDocumentUrl(
    async (documentId: string) =>
      (await api.get<{ data: { url: string } }>(apiUrl(caseUrl(patientId, caseId), 'documents', documentId, 'url'))).data.data.url,
    t('physio.case_toasts.could_not_open_document'),
  );
}
