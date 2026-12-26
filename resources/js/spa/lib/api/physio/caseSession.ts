import { keepPreviousData, useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';
import { useCallback, useEffect } from 'react';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl, physioPatientUrl } from '../url';
import type { Created, Deleted, NamedOption, Updated } from '../types';
import { savedTemplateMessage, submitTemplate, clearCaseSessions, rememberSessionOrdinal, sessionCacheKey, type CaseDetail, type CaseSession } from './cases';

/**
 * The session panel of the physio case page (PhysioCaseSessionController, PhysioAssignedTemplateController;
 * resources in app/Http/Resources/Physio/Cases). A session is cached once loaded (by case ordinal, see cases.ts), so
 * reopening it costs no request; a write here refetches that session and the case detail, nothing else.
 * Request field names are the 422 keys (the field name, or `answers.field_{id}` for template answers).
 * A write on a closed case fails on `case`.
 */

export type ExerciseSide = 'left' | 'right' | 'both' | 'each_side';
export const EXERCISE_SIDES: readonly ExerciseSide[] = ['left', 'right', 'both', 'each_side'];

/** The stored progression evaluations (App\Domains\Sessions\Support\SessionProgressionEvaluations). */
export const PROGRESSION_VALUES = [
  'Improving',
  'Stable',
  'Worsening',
  'Fluctuating',
  'Plateaued',
  'Excellent progress',
  'Slow progress',
  'No change',
  'Not assessed',
] as const;

export type SessionExerciseRow = {
  id: string;
  /** The library exercise (the id the library routes use), null when it no longer exists. */
  exercise_id: string | null;
  name: string;
  body_area: string | null;
  sets: number | null;
  reps: number | null;
  weight: number | null;
  duration_seconds: number | null;
  times_per_day: number | null;
  days_per_week: number | null;
  side: ExerciseSide | null;
  equipment: string | null;
  notes: string | null;
  /** Homework shows in the patient portal; false is done in clinic only. */
  is_homework: boolean;
  /** Any of sets, reps, weight, duration, how often or side (ExportExerciseProgramAction::hasDose). */
  has_dose: boolean;
};

/** Which exercises the program PDF prints (ExerciseProgramScope). */
export type ExerciseProgramScope = 'homework' | 'clinic' | 'all';

export type SessionTemplateRow = { id: string; name: string; filled: boolean; assigned_at_label: string | null; filled_at_label: string | null };

/** CaseSessionResource, with the dose fields, the exercise and template rows and the case ordinal. */
export type SessionPanelData = Omit<CaseSession, 'exercises' | 'templates'> & {
  case_ordinal: number | null;
  exercises: SessionExerciseRow[];
  templates: SessionTemplateRow[];
  /** The active templates a session can take (the assign picker's options). */
  assignable_templates: NamedOption[];
};

/** AssignedTemplateResource: one assigned template with its SurveyJS schema and saved answers. */
export type AssignedTemplateDetail = {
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

/** The edit session modal. */
export type SessionEditFields = {
  date: string;
  duration: string;
  progression: string;
  pain_before: number | null;
  pain_after: number | null;
  notes: string;
  feedback: string;
  treatment: string;
};

/** The dose of one logged exercise, as typed. */
export type ExerciseDoseFields = {
  sets: string;
  reps: string;
  weight: string;
  duration_seconds: string;
  times_per_day: string;
  days_per_week: string;
  side: string;
  equipment: string;
  notes: string;
  /** Homework (the patient sees it) or in clinic only. A new exercise starts as homework. */
  is_homework: boolean;
};

export const blankDose = (): ExerciseDoseFields => ({ sets: '', reps: '', weight: '', duration_seconds: '', times_per_day: '', days_per_week: '', side: '', equipment: '', notes: '', is_homework: true });

/** Common home-program defaults when adding an exercise (3×10, once a day, 3 days a week). */
export const standardDose = (equipment = ''): ExerciseDoseFields => ({
  ...blankDose(),
  sets: '3',
  reps: '10',
  times_per_day: '1',
  days_per_week: '3',
  equipment,
});

export const doseOf = (row: SessionExerciseRow): ExerciseDoseFields => ({
  sets: row.sets === null ? '' : String(row.sets),
  reps: row.reps === null ? '' : String(row.reps),
  weight: row.weight === null ? '' : String(row.weight),
  duration_seconds: row.duration_seconds === null ? '' : String(row.duration_seconds),
  times_per_day: row.times_per_day === null ? '' : String(row.times_per_day),
  days_per_week: row.days_per_week === null ? '' : String(row.days_per_week),
  side: row.side ?? '',
  equipment: row.equipment ?? '',
  notes: row.notes ?? '',
  is_homework: row.is_homework,
});

const sessionUrl = (patientId: string, caseId: string, sessionId: string) =>
  apiUrl(physioPatientUrl(patientId), 'cases', caseId, 'sessions', sessionId);
const sessionTemplatesPrefix = (patientId: string, caseId: string) => [...queryKeys.physio.casesRoot, 'session-template', patientId, caseId] as const;
const saveFailed = () => t('physio.case_session_panel.could_not_save');

const blankToNull = (value: string): string | null => (value.trim() === '' ? null : value.trim());
const numberOrNull = (value: string): number | null => (value.trim() === '' ? null : Number(value));

function doseBody(dose: ExerciseDoseFields) {
  return {
    sets: numberOrNull(dose.sets),
    reps: numberOrNull(dose.reps),
    weight: numberOrNull(dose.weight),
    duration_seconds: numberOrNull(dose.duration_seconds),
    times_per_day: numberOrNull(dose.times_per_day),
    days_per_week: numberOrNull(dose.days_per_week),
    side: blankToNull(dose.side),
    equipment: blankToNull(dose.equipment),
    notes: blankToNull(dose.notes),
    is_homework: dose.is_homework,
  };
}

/** One session read: stays fresh until a write to it (or a renumbering) invalidates it. Neighbours and revisits cost nothing. */
function sessionQuery(queryClient: QueryClient, patientId: string, caseId: string, sessionId: string) {
  const queryKey = sessionCacheKey(queryClient, patientId, caseId, sessionId);

  return {
    queryKey,
    staleTime: Infinity,
    refetchOnWindowFocus: false,
    meta: { quiet: true },
    queryFn: async () => {
      const data = (await api.get<{ data: SessionPanelData }>(sessionUrl(patientId, caseId, sessionId))).data.data;
      // Learn the ordinal, so a read under the raw id also lands under the stable key.
      rememberSessionOrdinal(queryClient, patientId, caseId, sessionId, data.case_ordinal);
      rememberSessionOrdinal(queryClient, patientId, caseId, data.id, data.case_ordinal);
      if (data.case_ordinal !== null) {
        queryClient.setQueryData(queryKeys.physio.caseSession(patientId, caseId, `#${data.case_ordinal}`), data);
      }

      return data;
    },
  };
}

const known = (patientId: string, caseId: string, sessionId: string) => patientId !== '' && caseId !== '' && sessionId !== '';

export function useSessionPanel(patientId: string, caseId: string, sessionId: string) {
  const queryClient = useQueryClient();
  const query = useQuery({
    ...sessionQuery(queryClient, patientId, caseId, sessionId),
    enabled: known(patientId, caseId, sessionId),
    // Keep the open panel painted while the next session loads (sidebar stays put; only the panel soft-refreshes).
    placeholderData: keepPreviousData,
  });
  const ordinal = query.data?.case_ordinal;
  const loaded = query.data !== undefined && !query.isPlaceholderData;

  // Warm the previous and next session of the case list.
  useEffect(() => {
    if (!loaded || ordinal === undefined || ordinal === null) return;
    const rows = queryClient.getQueryData<CaseDetail>(queryKeys.physio.caseDetail(patientId, caseId))?.sessions ?? [];
    const at = rows.findIndex((row) => row.case_ordinal === ordinal);
    if (at < 0) return;
    for (const row of [rows[at - 1], rows[at + 1]]) {
      if (row !== undefined) void queryClient.prefetchQuery(sessionQuery(queryClient, patientId, caseId, row.id));
    }
  }, [loaded, ordinal, patientId, caseId, queryClient]);

  return query;
}

/** The same data and cache as `useSessionPanel`, without keeping the previous session on screen (session compare). */
export function useCaseSessionData(patientId: string, caseId: string, sessionId: string, enabled = true) {
  const queryClient = useQueryClient();

  return useQuery({ ...sessionQuery(queryClient, patientId, caseId, sessionId), enabled: enabled && known(patientId, caseId, sessionId) });
}

/** Loads one session into the cache ahead of a click (row hover or focus); a no-op while it is cached. */
export function usePrefetchCaseSession(patientId: string, caseId: string): (sessionId: string) => void {
  const queryClient = useQueryClient();

  return useCallback(
    (sessionId: string) => {
      if (known(patientId, caseId, sessionId)) void queryClient.prefetchQuery(sessionQuery(queryClient, patientId, caseId, sessionId));
    },
    [queryClient, patientId, caseId],
  );
}

/** After a save: refetch the session and the case detail (one request each), and the Progress tab if it was opened. */
function refreshAfterSave(queryClient: QueryClient, patientId: string, caseId: string, sessionId: string, progress = false) {
  void queryClient.invalidateQueries({ queryKey: sessionCacheKey(queryClient, patientId, caseId, sessionId), exact: true });
  void queryClient.invalidateQueries({ queryKey: queryKeys.physio.caseDetail(patientId, caseId), exact: true });
  if (progress) void queryClient.invalidateQueries({ queryKey: queryKeys.physio.caseProgress(patientId, caseId), exact: true });
}

export function useUpdateSession(patientId: string, caseId: string, sessionId: string) {
  const queryClient = useQueryClient();

  return useApiMutation({
    mutationFn: async (fields: SessionEditFields) => {
      const cached = queryClient.getQueryData<SessionPanelData>(sessionCacheKey(queryClient, patientId, caseId, sessionId));
      const saved = (await api.put<Updated>(sessionUrl(patientId, caseId, sessionId), {
        ...fields,
        duration: numberOrNull(fields.duration),
        progression: blankToNull(fields.progression),
      })).data;
      if (cached?.date === fields.date) {
        refreshAfterSave(queryClient, patientId, caseId, sessionId, true);
      } else {
        // A new date renumbers the case's sessions: nothing cached under an ordinal can be trusted.
        clearCaseSessions(queryClient, patientId, caseId);
        void queryClient.invalidateQueries({ queryKey: queryKeys.physio.caseDetail(patientId, caseId), exact: true });
        void queryClient.invalidateQueries({ queryKey: queryKeys.physio.caseProgress(patientId, caseId), exact: true });
      }

      return saved;
    },
    success: t('physio.case_session_panel.session_updated'),
    failure: saveFailed(),
    form: true,
  });
}

/** A save that only refetches this session and the case detail. `progress` also refreshes the Progress tab. */
function useSessionSave<TVariables, TData>(
  patientId: string,
  caseId: string,
  sessionId: string,
  request: (variables: TVariables) => Promise<TData>,
  copy: { success: string | ((variables: TVariables, response: TData) => string); failure: string; form?: boolean },
  progress = false,
  extra?: (queryClient: QueryClient) => void,
) {
  const queryClient = useQueryClient();

  return useApiMutation({
    mutationFn: async (variables: TVariables) => {
      const answer = await request(variables);
      refreshAfterSave(queryClient, patientId, caseId, sessionId, progress);
      extra?.(queryClient);

      return answer;
    },
    success: copy.success,
    failure: copy.failure,
    form: copy.form ?? false,
  });
}

export function useSaveTreatment(patientId: string, caseId: string, sessionId: string) {
  return useSessionSave(
    patientId,
    caseId,
    sessionId,
    async (treatment: string) => (await api.put<Updated>(`${sessionUrl(patientId, caseId, sessionId)}/treatment`, { treatment })).data,
    { success: t('physio.case_session_panel.treatment_saved'), failure: saveFailed(), form: true },
  );
}

export function useSaveNotes(patientId: string, caseId: string, sessionId: string) {
  return useSessionSave(
    patientId,
    caseId,
    sessionId,
    async ({ notes, feedback }: { notes: string; feedback: string }) =>
      (await api.put<Updated>(`${sessionUrl(patientId, caseId, sessionId)}/notes`, {
        notes: notes,
        feedback: feedback,
      })).data,
    { success: t('physio.case_session_panel.notes_saved'), failure: saveFailed(), form: true },
  );
}

/** 422 keys are `amount` and `transaction_date`. */
export function useRecordPayment(patientId: string, caseId: string, sessionId: string) {
  return useSessionSave(
    patientId,
    caseId,
    sessionId,
    async ({ amount, transactionDate }: { amount: string; transactionDate: string }) =>
      (await api.post<{ data: { recorded: true } }>(`${sessionUrl(patientId, caseId, sessionId)}/payment`, { amount, transaction_date: transactionDate })).data,
    { success: t('physio.case_session_panel.payment_recorded'), failure: saveFailed(), form: true },
  );
}

/** `confirm` must be the word DELETE. */
export function useDeleteSession(patientId: string, caseId: string, sessionId: string) {
  const queryClient = useQueryClient();

  return useApiMutation({
    mutationFn: async (confirm: string) => {
      const deleted = (await api.delete<Deleted>(sessionUrl(patientId, caseId, sessionId), { data: { confirm } })).data;
      // The later sessions renumber.
      clearCaseSessions(queryClient, patientId, caseId);
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.caseDetail(patientId, caseId), exact: true });
      void queryClient.invalidateQueries({ queryKey: queryKeys.physio.caseProgress(patientId, caseId), exact: true });

      return deleted;
    },
    success: t('physio.case_session_panel.session_deleted'),
    failure: t('physio.case_session_panel.could_not_delete'),
    form: true,
  });
}

export function useAddSessionExercise(patientId: string, caseId: string, sessionId: string) {
  return useSessionSave(
    patientId,
    caseId,
    sessionId,
    async ({ exerciseId, dose }: { exerciseId: string; dose: ExerciseDoseFields }) =>
      (await api.post<Created>(`${sessionUrl(patientId, caseId, sessionId)}/exercises`, { exercise_id: exerciseId, ...doseBody(dose) })).data,
    { success: t('physio.case_session_panel.exercise_added'), failure: saveFailed(), form: true },
  );
}

/** `exerciseId` is the library exercise (a change of exercise); leave it out to keep the logged one. */
export function useUpdateSessionExercise(patientId: string, caseId: string, sessionId: string) {
  return useSessionSave(
    patientId,
    caseId,
    sessionId,
    async ({ rowId, exerciseId, dose }: { rowId: string; exerciseId?: string; dose: ExerciseDoseFields }) =>
      (await api.put<Updated>(apiUrl(sessionUrl(patientId, caseId, sessionId), 'exercises', rowId), {
        ...(exerciseId === undefined || exerciseId === '' ? {} : { exercise_id: exerciseId }),
        ...doseBody(dose),
      })).data,
    { success: t('physio.case_session_panel.exercise_updated'), failure: saveFailed(), form: true },
  );
}

export function useRemoveSessionExercise(patientId: string, caseId: string, sessionId: string) {
  return useSessionSave(
    patientId,
    caseId,
    sessionId,
    async (rowId: string) => (await api.delete<Deleted>(apiUrl(sessionUrl(patientId, caseId, sessionId), 'exercises', rowId))).data,
    { success: t('physio.case_session_panel.exercise_removed'), failure: t('physio.case_session_panel.could_not_delete') },
  );
}

export function useAssignSessionTemplate(patientId: string, caseId: string, sessionId: string) {
  return useSessionSave(
    patientId,
    caseId,
    sessionId,
    async (templateId: string) => (await api.post<Updated>(`${sessionUrl(patientId, caseId, sessionId)}/templates`, { template_id: templateId })).data,
    { success: t('physio.case_session_panel.template_assigned'), failure: saveFailed(), form: true },
    true,
  );
}

/** One assigned template to fill or view; loaded while its modal is open. */
export function useSessionTemplate(patientId: string, caseId: string, sessionId: string, entryId: string | null) {
  return useQuery({
    queryKey: [...sessionTemplatesPrefix(patientId, caseId), sessionId, entryId ?? ''] as const,
    enabled: entryId !== null,
    refetchOnWindowFocus: false,
    queryFn: async () =>
      (await api.get<{ data: AssignedTemplateDetail }>(apiUrl(sessionUrl(patientId, caseId, sessionId), 'templates', entryId ?? ''))).data.data,
  });
}

/** 422 keys are `answers.field_{id}`. */
export function useFillSessionTemplate(patientId: string, caseId: string, sessionId: string) {
  return useSessionSave(
    patientId,
    caseId,
    sessionId,
    async ({ entryId, answers }: { entryId: string; answers: Record<string, unknown> }) =>
      submitTemplate(apiUrl(sessionUrl(patientId, caseId, sessionId), 'templates', entryId), answers),
    { success: savedTemplateMessage, failure: saveFailed(), form: true },
    true,
    (queryClient) => void queryClient.invalidateQueries({ queryKey: sessionTemplatesPrefix(patientId, caseId) }),
  );
}

export function useDeleteSessionTemplate(patientId: string, caseId: string, sessionId: string) {
  return useSessionSave(
    patientId,
    caseId,
    sessionId,
    async (entryId: string) => (await api.delete<Deleted>(apiUrl(sessionUrl(patientId, caseId, sessionId), 'templates', entryId))).data,
    { success: t('physio.case_session_panel.template_removed'), failure: t('physio.case_session_panel.could_not_delete') },
    true,
    (queryClient) => void queryClient.invalidateQueries({ queryKey: sessionTemplatesPrefix(patientId, caseId) }),
  );
}
