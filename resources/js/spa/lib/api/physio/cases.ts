import { useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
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
 * Resources in app/Http/Resources/Physio/Cases. A write refreshes only the case detail (and what it touches), never the whole area.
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
/** PhysicalExamSystemTemplates::summarize — the API still sends it; no case tab reads it since the Exam tab was removed. */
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
const detailArea = (patientId: string, caseId: string) => [queryKeys.physio.caseDetail(patientId, caseId)] as const;
/** Case writes that change what the Progress tab charts. */
const progressArea = (patientId: string, caseId: string) =>
  [queryKeys.physio.caseDetail(patientId, caseId), queryKeys.physio.caseProgress(patientId, caseId)] as const;
const caseEntryPrefix = (patientId: string, caseId: string) => queryKeys.physio.caseTemplateEntry(patientId, caseId, '').slice(0, -1);
const saveFailed = t('physio.case_toasts.could_not_save');

/** The case page reads change only on its own writes: no refetch on focus, and a minute of freshness covers tab switches. */
export const CASE_PAGE_QUERY = { staleTime: 60_000, refetchOnWindowFocus: false } as const;

export const caseDetailQuery = (patientId: string, caseId: string) => ({
  queryKey: queryKeys.physio.caseDetail(patientId, caseId),
  queryFn: async () => (await api.get<{ data: CaseDetail }>(caseUrl(patientId, caseId))).data.data,
  ...CASE_PAGE_QUERY,
});

export const caseDocumentsQuery = (patientId: string, caseId: string) => ({
  queryKey: queryKeys.physio.caseDocuments(patientId, caseId),
  queryFn: async () => (await api.get<{ data: CaseDocuments }>(`${caseUrl(patientId, caseId)}/documents`)).data.data,
  ...CASE_PAGE_QUERY,
});

export function useCaseDetail(patientId: string, caseId: string) {
  return useQuery({ ...caseDetailQuery(patientId, caseId), enabled: patientId !== '' && caseId !== '' });
}

/*
 * Session ids are encrypted afresh on every case response, so a session is cached by its case ordinal (the stable
 * `case_ordinal`, learned from the case detail or the session answer). The ordinal renumbers when a session is added,
 * deleted or re-dated: those writes call `clearCaseSessions`.
 */
const knownOrdinals = new WeakMap<QueryClient, Map<string, number>>();
const ordinalTag = (patientId: string, caseId: string) => `${patientId}|${caseId}|`;
const sessionsPrefix = (patientId: string, caseId: string) => queryKeys.physio.caseSession(patientId, caseId, '').slice(0, -1);

export function rememberSessionOrdinal(queryClient: QueryClient, patientId: string, caseId: string, sessionId: string, ordinal: number | null) {
  if (ordinal === null) return;
  let map = knownOrdinals.get(queryClient);
  if (map === undefined) knownOrdinals.set(queryClient, (map = new Map()));
  map.set(ordinalTag(patientId, caseId) + sessionId, ordinal);
}

/** The ordinal of a session id from an earlier answer or the cached case detail; null when not known yet. */
export function sessionOrdinal(queryClient: QueryClient, patientId: string, caseId: string, sessionId: string): number | null {
  const known = knownOrdinals.get(queryClient)?.get(ordinalTag(patientId, caseId) + sessionId);
  if (known !== undefined) return known;
  const detail = queryClient.getQueryData<CaseDetail>(queryKeys.physio.caseDetail(patientId, caseId));
  const ordinal = detail?.sessions.find((row) => row.id === sessionId)?.case_ordinal ?? null;
  rememberSessionOrdinal(queryClient, patientId, caseId, sessionId, ordinal);

  return ordinal;
}

/** The cache key of one session: by ordinal when known, else by the raw id. */
export function sessionCacheKey(queryClient: QueryClient, patientId: string, caseId: string, sessionId: string) {
  const ordinal = sessionOrdinal(queryClient, patientId, caseId, sessionId);

  return queryKeys.physio.caseSession(patientId, caseId, ordinal === null ? sessionId : `#${ordinal}`);
}

/** Drops every cached session of the case and the ids learned for it (after a session is added, deleted or re-dated). */
export function clearCaseSessions(queryClient: QueryClient, patientId: string, caseId: string) {
  const map = knownOrdinals.get(queryClient);
  const tag = ordinalTag(patientId, caseId);
  for (const key of [...(map?.keys() ?? [])]) {
    if (key.startsWith(tag)) map?.delete(key);
  }
  queryClient.removeQueries({ queryKey: sessionsPrefix(patientId, caseId) });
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
  return useQuery({ ...caseDocumentsQuery(patientId, caseId), enabled: patientId !== '' && caseId !== '' });
}

export function useUpdateCaseInfo(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: CaseInfoFields) =>
      (await api.put<Updated>(`${caseUrl(patientId, caseId)}/info`, { ...fields, caseEdit_severity: fields.caseEdit_severity || null })).data,
    invalidates: detailArea(patientId, caseId),
    success: t('physio.case_toasts.info_updated'),
    failure: saveFailed,
    form: true,
  });
}

export function useUpdateCaseNotes(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: { caseFieldEdit_notes: string }) => (await api.put<Updated>(`${caseUrl(patientId, caseId)}/notes`, fields)).data,
    invalidates: detailArea(patientId, caseId),
    success: t('physio.case_toasts.notes_updated'),
    failure: saveFailed,
    form: true,
  });
}

export function useUpdateCaseReferral(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: CaseReferralFields) => (await api.put<Updated>(`${caseUrl(patientId, caseId)}/referral`, fields)).data,
    invalidates: detailArea(patientId, caseId),
    success: t('physio.case_toasts.referral_updated'),
    failure: saveFailed,
    form: true,
  });
}

export function useUpdateCaseActivities(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: CaseActivitiesFields) => (await api.put<Updated>(`${caseUrl(patientId, caseId)}/activities`, fields)).data,
    invalidates: detailArea(patientId, caseId),
    success: t('physio.case_toasts.activities_updated'),
    failure: saveFailed,
    form: true,
  });
}

export function useUpdateCaseDischarge(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: { caseFieldEdit_discharge_summary: string }) => (await api.put<Updated>(`${caseUrl(patientId, caseId)}/discharge`, fields)).data,
    invalidates: detailArea(patientId, caseId),
    success: t('physio.case_toasts.discharge_updated'),
    failure: saveFailed,
    form: true,
  });
}

export function useCloseCase(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: { closeCaseForm_end_date: string }) => (await api.post<Updated>(`${caseUrl(patientId, caseId)}/close`, fields)).data,
    invalidates: [...detailArea(patientId, caseId), queryKeys.physio.caseDocuments(patientId, caseId)],
    success: t('physio.case_toasts.case_closed'),
    failure: saveFailed,
    form: true,
  });
}

export function useReopenCase(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<Updated>(`${caseUrl(patientId, caseId)}/reopen`)).data,
    invalidates: [...detailArea(patientId, caseId), queryKeys.physio.caseDocuments(patientId, caseId)],
    success: t('physio.case_toasts.case_reopened'),
    failure: saveFailed,
  });
}

/** `confirm` must be the word DELETE. Answers where to go next (`data.redirect`). */
export function useDeleteCase(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (confirm: string) => (await api.delete<DeletedCase>(caseUrl(patientId, caseId), { data: { confirm } })).data,
    invalidates: [queryKeys.physio.casesRoot, queryKeys.physio.patientRoot(patientId)],
    success: t('physio.case_toasts.case_deleted'),
    failure: t('physio.case_toasts.could_not_delete'),
  });
}

export function useSaveCasePainMap(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: { points: PainPoint[] }) => (await api.put<Updated>(`${caseUrl(patientId, caseId)}/pain-map`, fields)).data,
    invalidates: detailArea(patientId, caseId),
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
    invalidates: progressArea(patientId, caseId),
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
export async function submitTemplate(url: string, answers: Record<string, unknown>) {
  const response = await api.put<Updated>(url, { answers });
  return { ...response.data, savedCount: response.headers?.['x-saved-values'] };
}

export function savedTemplateMessage(_: unknown, response: { savedCount?: string }) {
  return response.savedCount == null ? t('physio.case_toasts.template_saved')
    : t('physio.patients_case_detail_page.saved_values', { count: response.savedCount });
}

export function useSaveCaseTemplateEntry(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async ({ entryId, answers }: { entryId: string; answers: Record<string, unknown> }) =>
      submitTemplate(apiUrl(caseUrl(patientId, caseId), 'templates', entryId), answers),
    invalidates: [...progressArea(patientId, caseId), caseEntryPrefix(patientId, caseId)],
    success: savedTemplateMessage,
    failure: saveFailed,
    form: true,
  });
}

export function useDeleteCaseTemplateEntry(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (entryId: string) => (await api.delete<Deleted>(apiUrl(caseUrl(patientId, caseId), 'templates', entryId))).data,
    invalidates: [...progressArea(patientId, caseId), caseEntryPrefix(patientId, caseId)],
    success: t('physio.case_toasts.template_removed'),
    failure: t('physio.case_toasts.could_not_delete'),
  });
}

/** Queues a brief; answers the refreshed sheet. A closed case or a used-up quota fails with the reason. */
export function useStartCaseBrief(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async () => (await api.post<{ data: CaseBrief }>(`${caseUrl(patientId, caseId)}/brief`)).data,
    invalidates: [queryKeys.physio.caseBrief(patientId, caseId), queryKeys.physio.briefUsage],
    success: t('physio.case_toasts.brief_started'),
    failure: t('physio.case_toasts.could_not_start_brief'),
  });
}

/** Removes an archived brief from the history; the request count does not change. */
export function useRemoveBriefHistoryEntry(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (briefId: string) => (await api.delete<Deleted>(apiUrl(caseUrl(patientId, caseId), 'brief', 'history', briefId))).data,
    invalidates: [queryKeys.physio.caseBrief(patientId, caseId)],
    success: t('physio.case_brief_history.removed'),
    failure: t('physio.case_toasts.could_not_remove_brief'),
  });
}

/** Answers the new session id. */
export function useAddCaseSession(patientId: string, caseId: string) {
  const queryClient = useQueryClient();

  return useApiMutation({
    mutationFn: async (fields: CaseSessionFields) => {
      const created = (await api.post<Created>(`${caseUrl(patientId, caseId)}/sessions`, {
        sessionForm_date: fields.sessionForm_date,
        sessionForm_duration: fields.sessionForm_duration === '' ? null : Number(fields.sessionForm_duration),
        sessionForm_pain_before: fields.sessionForm_pain_before === '' ? null : Number(fields.sessionForm_pain_before),
        sessionForm_pain_after: fields.sessionForm_pain_after === '' ? null : Number(fields.sessionForm_pain_after),
        sessionForm_progression: fields.sessionForm_progression,
        sessionForm_notes: fields.sessionForm_notes,
        sessionForm_feedback: fields.sessionForm_feedback,
      })).data;
      // A session with an earlier date renumbers the others.
      clearCaseSessions(queryClient, patientId, caseId);

      return created;
    },
    invalidates: progressArea(patientId, caseId),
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
    invalidates: [],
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
    invalidates: [],
    success: t('physio.case_toasts.document_deleted'),
    failure: t('physio.case_toasts.could_not_delete'),
  });
}

/**
 * A short-lived link to one case document. Not an edit: no success toast, nothing to refresh.
 * `inline` asks for a link the browser shows in the tab (View) instead of saving the file (Download).
 */
export function useCaseDocumentUrl(patientId: string, caseId: string, { inline = false }: { inline?: boolean } = {}) {
  return useDocumentUrl(
    async (documentId: string) =>
      (await api.get<{ data: { url: string } }>(apiUrl(caseUrl(patientId, caseId), 'documents', documentId, 'url'), inline ? { params: { inline: 1 } } : undefined)).data.data.url,
    t('physio.case_toasts.could_not_open_document'),
  );
}
