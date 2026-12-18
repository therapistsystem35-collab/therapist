import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { isAxiosError } from 'axios';
import { t } from '../../i18n/t';
import { toast } from '../../toast/toast';
import { api } from '../client';
import { useDocumentUrl } from '../documentUrl';
import { isSessionError } from '../errorPolicy';
import { axiosMessage } from '../errors';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';

/**
 * Patient case page: /api/patient/cases/{injury}/*, /api/patient/exports/* (PatientCaseController,
 * PatientExportsController; Resources in app/Http/Resources/Patient/Cases). Only the viewer's own cases
 * (or a ward's) with reports access approved; anything else is 403 / 404. Read only: the PDF exports
 * are queued and arrive as a Download notification.
 */

export type PainChartPoint = { label: string; ordinal: number; before: number | null; after: number | null; progression: string | null };
export type PainChart = { hasChart: boolean; points: PainChartPoint[]; totalSessions: number; sessionsWithPainData: number };

export type CaseSessionRow = {
  encryptedId: string;
  ordinal: number;
  date: string;
  dateIso: string | null;
  durationMinutes: number | null;
  exercises: string[];
  paid: boolean;
  painDot: 'neutral' | 'red' | 'amber' | 'green';
  viewPath: string;
};

/** CaseStatus. Only a closed case has a case report. */
export type PatientCaseStatus = 'active' | 'on_hold' | 'closed';

/** PatientCaseDetailResource. */
export type PatientCaseDetail = {
  patientName?: string;
  /** Day labels are the API's English `M j, Y`; the `*Iso` twin (`Y-m-d`) is what Arabic reprints. */
  case: { title: string | null; status: PatientCaseStatus; injuryDate: string | null; injuryDateIso: string | null; endDate: string | null; endDateIso: string | null };
  therapist: { name: string | null; encryptedPatientId: string };
  totalSessions: number;
  shownSessions: number;
  capped: boolean;
  latestSession: string | null;
  latestSessionIso: string | null;
  sessions: CaseSessionRow[];
  pain: PainChart;
};

export type ExerciseDocument = { id: string; name: string | null; isImage: boolean };

export type SessionExercise = {
  name: string | null;
  sets: number | null;
  reps: number | null;
  durationSeconds: number | null;
  weight: string | null;
  equipment: string | null;
  notes: string | null;
  videoUrl: string | null;
  documents: ExerciseDocument[];
};

/** PatientSessionExercisesResource. */
export type SessionExercises = { date: string; dateIso: string | null; notes: string | null; feedback: string | null; treatment: string | null; exercises: SessionExercise[] };

const caseUrl = (injuryId: string) => apiUrl('/patient/cases', injuryId);
const exercisesUrl = (injuryId: string, sessionId: string) => apiUrl(caseUrl(injuryId), 'sessions', sessionId, 'exercises');

export function usePatientCase(injuryId: string) {
  return useQuery({
    queryKey: queryKeys.patient.case(injuryId),
    enabled: injuryId !== '',
    queryFn: async () => (await api.get<{ data: PatientCaseDetail }>(caseUrl(injuryId))).data.data,
  });
}

/** The exercises of the open session (`null` when the modal is closed). */
export function useSessionExercises(injuryId: string, sessionId: string | null) {
  return useQuery({
    queryKey: queryKeys.patient.caseExercises(injuryId, sessionId ?? ''),
    enabled: sessionId !== null,
    queryFn: async () => (await api.get<{ data: SessionExercises }>(exercisesUrl(injuryId, sessionId ?? ''))).data.data,
  });
}

/** Loads a session's exercises before the modal opens, so it never opens empty. Rejects when the load fails. */
export function useLoadSessionExercises(injuryId: string) {
  const queryClient = useQueryClient();
  return (sessionId: string) =>
    queryClient.fetchQuery({
      queryKey: queryKeys.patient.caseExercises(injuryId, sessionId),
      queryFn: async () => (await api.get<{ data: SessionExercises }>(exercisesUrl(injuryId, sessionId))).data.data,
    });
}

/** A short-lived link to an exercise attachment. Not an edit: no success toast, nothing to refresh. */
export function useExerciseDocumentUrl(injuryId: string) {
  return useDocumentUrl(
    async ({ documentId, download }: { documentId: string; download: boolean }) =>
      (await api.post<{ data: { url: string } }>(apiUrl(caseUrl(injuryId), 'documents', documentId, 'url'), { download })).data.data.url,
    t('patient.case_detail_page.could_not_open_document'),
  );
}

/**
 * Queues the case report (closed cases only) or one session report. Not `useApiMutation`: the toast copy
 * comes from the server, and an export already running (409) is a warning, not a failure.
 */
export function useQueueCaseExport() {
  return useMutation({
    mutationFn: async (target: { case: string } | { session: string }) =>
      (await api.post<{ data: { queued: true; title: string; message: string } }>(
        'case' in target ? apiUrl('/patient/exports/case', target.case) : apiUrl('/patient/exports/session', target.session),
      )).data.data,
    onSuccess: ({ title, message }) => toast({ title, body: message, status: 'success' }),
    onError: (error) => {
      if (isSessionError(error)) return;
      if (isAxiosError(error) && error.response?.status === 409) {
        toast({ title: t('patient.case_detail_page.export_already_in_progress'), body: axiosMessage(error), status: 'warning' });
        return;
      }
      toast({ title: t('patient.case_detail_page.export_failed'), body: axiosMessage(error), status: 'danger' });
    },
  });
}
