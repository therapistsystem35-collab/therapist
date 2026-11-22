import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl, physioPatientUrl } from '../url';
import type { Created, Deleted, NamedOption, Updated } from '../types';
import type { CaseSession } from './cases';

/**
 * The session panel of the physio case page (PhysioCaseSessionController, PhysioAssignedTemplateController;
 * resources in app/Http/Resources/Physio/Cases). The session read shares its query key with `useCaseSession`, so a
 * write here refreshes the carousel and the case page too (every write refreshes the whole cases area).
 * Request field names are the 422 keys (`sessionEdit_*`, `exerciseForm_*`, `paymentForm.*`, `answers.field_{id}`).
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
};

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
  sessionEdit_date: string;
  sessionEdit_duration: string;
  sessionEdit_progression: string;
  sessionEdit_pain_before: number;
  sessionEdit_pain_after: number;
  sessionEdit_notes: string;
  sessionEdit_feedback: string;
  sessionEdit_treatment: string;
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
};

export const blankDose = (): ExerciseDoseFields => ({ sets: '', reps: '', weight: '', duration_seconds: '', times_per_day: '', days_per_week: '', side: '', equipment: '', notes: '' });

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
});

const sessionUrl = (patientId: string, caseId: string, sessionId: string) =>
  apiUrl(physioPatientUrl(patientId), 'cases', caseId, 'sessions', sessionId);
const refreshArea = [queryKeys.physio.casesRoot] as const;
const saveFailed = () => t('physio.case_session_panel.could_not_save');

const blankToNull = (value: string): string | null => (value.trim() === '' ? null : value.trim());
const numberOrNull = (value: string): number | null => (value.trim() === '' ? null : Number(value));

function doseBody(dose: ExerciseDoseFields) {
  return {
    exerciseForm_sets: numberOrNull(dose.sets),
    exerciseForm_reps: numberOrNull(dose.reps),
    exerciseForm_weight: numberOrNull(dose.weight),
    exerciseForm_duration_seconds: numberOrNull(dose.duration_seconds),
    exerciseForm_times_per_day: numberOrNull(dose.times_per_day),
    exerciseForm_days_per_week: numberOrNull(dose.days_per_week),
    exerciseForm_side: blankToNull(dose.side),
    exerciseForm_equipment: blankToNull(dose.equipment),
    exerciseForm_notes: blankToNull(dose.notes),
  };
}

export function useSessionPanel(patientId: string, caseId: string, sessionId: string) {
  return useQuery({
    queryKey: queryKeys.physio.caseSession(patientId, caseId, sessionId),
    enabled: patientId !== '' && caseId !== '' && sessionId !== '',
    queryFn: async () => (await api.get<{ data: SessionPanelData }>(sessionUrl(patientId, caseId, sessionId))).data.data,
    // Keep the open panel painted while the next session loads (sidebar stays put; only the panel soft-refreshes).
    placeholderData: keepPreviousData,
  });
}

export function useUpdateSession(patientId: string, caseId: string, sessionId: string) {
  return useApiMutation({
    mutationFn: async (fields: SessionEditFields) =>
      (await api.put<Updated>(sessionUrl(patientId, caseId, sessionId), {
        ...fields,
        sessionEdit_duration: numberOrNull(fields.sessionEdit_duration),
        sessionEdit_progression: blankToNull(fields.sessionEdit_progression),
      })).data,
    invalidates: refreshArea,
    success: t('physio.case_session_panel.session_updated'),
    failure: saveFailed(),
    form: true,
  });
}

export function useSaveTreatment(patientId: string, caseId: string, sessionId: string) {
  return useApiMutation({
    mutationFn: async (sessionTreatmentDraft: string) =>
      (await api.put<Updated>(`${sessionUrl(patientId, caseId, sessionId)}/treatment`, { sessionTreatmentDraft })).data,
    invalidates: refreshArea,
    success: t('physio.case_session_panel.treatment_saved'),
    failure: saveFailed(),
    form: true,
  });
}

export function useSaveNotes(patientId: string, caseId: string, sessionId: string) {
  return useApiMutation({
    mutationFn: async ({ notes, feedback }: { notes: string; feedback: string }) =>
      (await api.put<Updated>(`${sessionUrl(patientId, caseId, sessionId)}/notes`, {
        sessionNotesDraft: notes,
        sessionFeedbackDraft: feedback,
      })).data,
    invalidates: refreshArea,
    success: t('physio.case_session_panel.notes_saved'),
    failure: saveFailed(),
    form: true,
  });
}

/** 422 keys are `paymentForm.amount` and `paymentForm.transactionDate`. */
export function useRecordPayment(patientId: string, caseId: string, sessionId: string) {
  return useApiMutation({
    mutationFn: async ({ amount, transactionDate }: { amount: string; transactionDate: string }) =>
      (await api.post<{ data: { recorded: true } }>(`${sessionUrl(patientId, caseId, sessionId)}/payment`, { paymentForm: { amount, transactionDate } })).data,
    invalidates: refreshArea,
    success: t('physio.case_session_panel.payment_recorded'),
    failure: saveFailed(),
    form: true,
  });
}

/** `confirm` must be the word DELETE. */
export function useDeleteSession(patientId: string, caseId: string, sessionId: string) {
  return useApiMutation({
    mutationFn: async (confirm: string) => (await api.delete<Deleted>(sessionUrl(patientId, caseId, sessionId), { data: { confirm } })).data,
    invalidates: refreshArea,
    success: t('physio.case_session_panel.session_deleted'),
    failure: t('physio.case_session_panel.could_not_delete'),
    form: true,
  });
}

export function useAddSessionExercise(patientId: string, caseId: string, sessionId: string) {
  return useApiMutation({
    mutationFn: async ({ exerciseId, dose }: { exerciseId: string; dose: ExerciseDoseFields }) =>
      (await api.post<Created>(`${sessionUrl(patientId, caseId, sessionId)}/exercises`, { exerciseForm_exercise_id: exerciseId, ...doseBody(dose) })).data,
    invalidates: refreshArea,
    success: t('physio.case_session_panel.exercise_added'),
    failure: saveFailed(),
    form: true,
  });
}

/** `exerciseId` is the library exercise (a change of exercise); leave it out to keep the logged one. */
export function useUpdateSessionExercise(patientId: string, caseId: string, sessionId: string) {
  return useApiMutation({
    mutationFn: async ({ rowId, exerciseId, dose }: { rowId: string; exerciseId?: string; dose: ExerciseDoseFields }) =>
      (await api.put<Updated>(apiUrl(sessionUrl(patientId, caseId, sessionId), 'exercises', rowId), {
        ...(exerciseId === undefined || exerciseId === '' ? {} : { exerciseForm_exercise_id: exerciseId }),
        ...doseBody(dose),
      })).data,
    invalidates: refreshArea,
    success: t('physio.case_session_panel.exercise_updated'),
    failure: saveFailed(),
    form: true,
  });
}

export function useRemoveSessionExercise(patientId: string, caseId: string, sessionId: string) {
  return useApiMutation({
    mutationFn: async (rowId: string) => (await api.delete<Deleted>(apiUrl(sessionUrl(patientId, caseId, sessionId), 'exercises', rowId))).data,
    invalidates: refreshArea,
    success: t('physio.case_session_panel.exercise_removed'),
    failure: t('physio.case_session_panel.could_not_delete'),
  });
}

export function useAssignSessionTemplate(patientId: string, caseId: string, sessionId: string) {
  return useApiMutation({
    mutationFn: async (templateId: string) =>
      (await api.post<Updated>(`${sessionUrl(patientId, caseId, sessionId)}/templates`, { template_id: templateId })).data,
    invalidates: refreshArea,
    success: t('physio.case_session_panel.template_assigned'),
    failure: saveFailed(),
    form: true,
  });
}

/** One assigned template to fill or view; loaded while its modal is open. */
export function useSessionTemplate(patientId: string, caseId: string, sessionId: string, entryId: string | null) {
  return useQuery({
    queryKey: [...queryKeys.physio.casesRoot, 'session-template', patientId, caseId, sessionId, entryId ?? ''] as const,
    enabled: entryId !== null,
    queryFn: async () =>
      (await api.get<{ data: AssignedTemplateDetail }>(apiUrl(sessionUrl(patientId, caseId, sessionId), 'templates', entryId ?? ''))).data.data,
  });
}

/** 422 keys are `answers.field_{id}`. */
export function useFillSessionTemplate(patientId: string, caseId: string, sessionId: string) {
  return useApiMutation({
    mutationFn: async ({ entryId, answers }: { entryId: string; answers: Record<string, unknown> }) =>
      (await api.put<Updated>(apiUrl(sessionUrl(patientId, caseId, sessionId), 'templates', entryId), { answers })).data,
    invalidates: refreshArea,
    success: t('physio.case_session_panel.template_saved'),
    failure: saveFailed(),
    form: true,
  });
}

export function useDeleteSessionTemplate(patientId: string, caseId: string, sessionId: string) {
  return useApiMutation({
    mutationFn: async (entryId: string) => (await api.delete<Deleted>(apiUrl(sessionUrl(patientId, caseId, sessionId), 'templates', entryId))).data,
    invalidates: refreshArea,
    success: t('physio.case_session_panel.template_removed'),
    failure: t('physio.case_session_panel.could_not_delete'),
  });
}
