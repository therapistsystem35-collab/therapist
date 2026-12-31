import { useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useDocumentUrl } from '../documentUrl';
import { toFormData, uploadProgress } from '../formData';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl, physioPatientUrl } from '../url';
import type { Created, Deleted, Updated } from '../types';
import type {
  BriefDiffData,
  BriefHistoryEntryData,
  BriefHistoryItemData,
  CaseBriefData,
  CaseBriefUsageData,
  CaseDetailData,
  CaseDocumentData,
  CaseDocumentsData,
  CasePhysicalExamData,
  CaseSessionCardData,
  CaseSessionData,
  CaseSuggestionsData,
  CaseTemplateEntryData,
  PainPointData,
  PainProgressionData,
  PainProgressionPointData,
} from '../generated/api';

/**
 * Physio case pages: case detail, the session panel, the brief sheet with its history and diff,
 * case documents and the case form type-ahead (/api/physio/patients/{patient}/cases/{case}/*,
 * /api/physio/case-suggestions; PhysioCaseDetailController, PhysioCaseSessionController,
 * PhysioCaseBriefHistoryController, PhysioCaseDocumentsController, PhysioCaseSuggestionsController).
 * Shapes in app/Http/Data/Physio/Cases (types generated). A write refreshes only the case detail (and what it touches), never the whole area.
 *
 * Request field names are the 422 keys (`caseEdit_*`, `sessionForm_*`, `amount`, …).
 * A write on a closed case fails on `case`.
 */

export type CaseEntry = { id: string; name: string; filled: boolean };
export type PainPoint = PainPointData;
export type CaseSessionCard = CaseSessionCardData;

export type CaseAssessment = CaseTemplateEntryData;

export type PainProgressionPoint = PainProgressionPointData;
export type PainProgression = PainProgressionData;
export type CaseBriefUsage = CaseBriefUsageData;

export type CasePhysicalExam = CasePhysicalExamData;

export type CaseDetail = CaseDetailData;

/** The session panel's answer (caseSession.ts reads the full rows). */
export type CaseSession = CaseSessionData;

export type BriefSection = { heading?: string; body?: string; lines?: string[] };
export type BriefHistoryItem = BriefHistoryItemData;

/** `sections_en` / `sections_ar` are BriefSection lists. */
export type CaseBrief = Omit<CaseBriefData, 'sections_en' | 'sections_ar'> & { sections_en: BriefSection[]; sections_ar: BriefSection[] };

export type BriefHistoryEntry = Omit<BriefHistoryEntryData, 'sections'> & { sections: BriefSection[] };

export type BriefDiffRow = { path: string; kind: string; before: string | null; after: string | null };
/** `groups` is [] when nothing changed. */
export type BriefDiff = Omit<BriefDiffData, 'groups'> & { groups: Record<string, BriefDiffRow[]> };

export type CaseSuggestions = CaseSuggestionsData;

export type CaseDocument = CaseDocumentData;

export type CaseDocuments = CaseDocumentsData;

export type CaseInfoFields = {
  title: string;
  /** YYYY-MM-DD; '' only for an old case saved without one (then not sent). */
  injury_date: string;
  diagnose: string;
  injury_type: string;
  cause: string;
  status: string;
  severity: string;
  body_area: string;
  notes: string | null;
  discharge_summary: string | null;
};

export type CaseReferralFields = {
  reffered_by: string;
  referred_date: string;
  note: string;
  pmh: string;
  family_history: string;
  general_health_status: string;
  referral_medication: string;
  diagnosis: string;
};

export type CaseActivitiesFields = {
  activities_personal: string;
  activities_work: string;
  activities_leisure: string;
  activities_devices: string;
};

/** The add session modal; the hook sends duration and pain as numbers. */
export type CaseSessionFields = {
  date: string;
  duration: string;
  progression: string;
  pain_before: string;
  pain_after: string;
  notes: string;
  feedback: string;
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
  queryFn: async ({ signal }: { signal: AbortSignal }) => (await api.get<{ data: CaseDetail }>(caseUrl(patientId, caseId), { signal })).data.data,
  ...CASE_PAGE_QUERY,
});

export const caseDocumentsQuery = (patientId: string, caseId: string) => ({
  queryKey: queryKeys.physio.caseDocuments(patientId, caseId),
  queryFn: async ({ signal }: { signal: AbortSignal }) => (await api.get<{ data: CaseDocuments }>(`${caseUrl(patientId, caseId)}/documents`, { signal })).data.data,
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
    queryFn: async ({ signal }) => (await api.get<{ data: CaseBrief }>(`${caseUrl(patientId, caseId)}/brief`, { signal })).data.data,
  });
}

export function useCaseBriefDiff(patientId: string, caseId: string) {
  return useQuery({
    queryKey: queryKeys.physio.caseBriefDiff(patientId, caseId),
    queryFn: async ({ signal }) => (await api.get<{ data: BriefDiff }>(`${caseUrl(patientId, caseId)}/brief/diff`, { signal })).data.data,
  });
}

export function useCaseBriefEntry(patientId: string, caseId: string, briefId: string | null) {
  return useQuery({
    queryKey: queryKeys.physio.caseBriefEntry(patientId, caseId, briefId ?? ''),
    enabled: briefId !== null,
    queryFn: async ({ signal }) => (await api.get<{ data: BriefHistoryEntry }>(apiUrl(caseUrl(patientId, caseId), 'brief', 'history', briefId ?? ''), { signal })).data.data,
  });
}

/** Type-ahead lists for the case form. They never change at runtime, so one fetch per session is enough. */
export function useCaseSuggestions(enabled: boolean): CaseSuggestions | undefined {
  const query = useQuery({
    queryKey: queryKeys.physio.caseSuggestions,
    enabled,
    staleTime: Infinity,
    queryFn: async ({ signal }) => (await api.get<{ data: CaseSuggestions }>('/physio/case-suggestions', { signal })).data.data,
  });

  return query.data;
}

export function useCaseDocuments(patientId: string, caseId: string) {
  return useQuery({ ...caseDocumentsQuery(patientId, caseId), enabled: patientId !== '' && caseId !== '' });
}

export function useUpdateCaseInfo(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: CaseInfoFields) =>
      (await api.put<Updated>(`${caseUrl(patientId, caseId)}/info`, { ...fields, severity: fields.severity || null, injury_date: fields.injury_date || undefined })).data,
    invalidates: detailArea(patientId, caseId),
    success: t('physio.case_toasts.info_updated'),
    failure: saveFailed,
    form: true,
  });
}

export function useUpdateCaseNotes(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: { notes: string }) => (await api.put<Updated>(`${caseUrl(patientId, caseId)}/notes`, fields)).data,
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
    mutationFn: async (fields: { discharge_summary: string }) => (await api.put<Updated>(`${caseUrl(patientId, caseId)}/discharge`, fields)).data,
    invalidates: detailArea(patientId, caseId),
    success: t('physio.case_toasts.discharge_updated'),
    failure: saveFailed,
    form: true,
  });
}

export function useCloseCase(patientId: string, caseId: string) {
  return useApiMutation({
    mutationFn: async (fields: { end_date: string }) => (await api.post<Updated>(`${caseUrl(patientId, caseId)}/close`, fields)).data,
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
    queryFn: async ({ signal }) => (await api.get<{ data: CaseTemplateEntry }>(apiUrl(caseUrl(patientId, caseId), 'templates', entryId ?? ''), { signal })).data.data,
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
        date: fields.date,
        duration: fields.duration === '' ? null : Number(fields.duration),
        pain_before: fields.pain_before === '' ? null : Number(fields.pain_before),
        pain_after: fields.pain_after === '' ? null : Number(fields.pain_after),
        progression: fields.progression,
        notes: fields.notes,
        feedback: fields.feedback,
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
    mutationFn: async ({ file, category, onProgress }: { file: File | null; category: string; onProgress?: (percent: number) => void }) => {
      const body = toFormData({ file: file, category: category });
      const list = (await api.post<{ data: CaseDocuments }>(`${caseUrl(patientId, caseId)}/documents`, body, uploadProgress(onProgress))).data.data;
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
