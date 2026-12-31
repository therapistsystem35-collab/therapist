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
import type {
  ExerciseDocumentLinkData,
  PainProgressionData,
  PainProgressionPointData,
  PatientCaseDetailData,
  PatientSessionExercisesData,
  PortalCaseSessionData,
  PortalCaseSummaryData,
  PortalSessionExerciseData,
} from '../generated/api';

/**
 * Patient case page: /api/patient/cases/{injury}/*, /api/patient/exports/* (PatientCaseController,
 * PatientExportsController; shapes in app/Http/Data/Patient/Portal, types generated). Only the viewer's own cases
 * (or a ward's) with reports access approved; anything else is 403 / 404. Read only: the PDF exports
 * are queued and arrive as a Download notification.
 */

export type PainChartPoint = PainProgressionPointData;
export type PainChart = PainProgressionData;

export type CaseSessionRow = Omit<PortalCaseSessionData, 'painDot'> & { painDot: 'neutral' | 'red' | 'amber' | 'green' };

/** CaseStatus. Only a closed case has a case report. */
export type PatientCaseStatus = 'active' | 'on_hold' | 'closed';

/** Day labels are the API's English `M j, Y`; the `*Iso` twin (`Y-m-d`) is what Arabic reprints. */
export type PatientCaseDetail = Omit<PatientCaseDetailData, 'case' | 'sessions'> & {
  case: Omit<PortalCaseSummaryData, 'status'> & { status: PatientCaseStatus };
  sessions: CaseSessionRow[];
};

export type ExerciseDocument = ExerciseDocumentLinkData;

export type SessionExercise = PortalSessionExerciseData;

export type SessionExercises = PatientSessionExercisesData;

const caseUrl = (injuryId: string) => apiUrl('/patient/cases', injuryId);
const exercisesUrl = (injuryId: string, sessionId: string) => apiUrl(caseUrl(injuryId), 'sessions', sessionId, 'exercises');

export function usePatientCase(injuryId: string) {
  return useQuery({
    queryKey: queryKeys.patient.case(injuryId),
    enabled: injuryId !== '',
    queryFn: async ({ signal }) => (await api.get<{ data: PatientCaseDetail }>(caseUrl(injuryId), { signal })).data.data,
  });
}

/** The exercises of the open session (`null` when the modal is closed). */
export function useSessionExercises(injuryId: string, sessionId: string | null) {
  return useQuery({
    queryKey: queryKeys.patient.caseExercises(injuryId, sessionId ?? ''),
    enabled: sessionId !== null,
    queryFn: async ({ signal }) => (await api.get<{ data: SessionExercises }>(exercisesUrl(injuryId, sessionId ?? ''), { signal })).data.data,
  });
}

/** Loads a session's exercises before the modal opens, so it never opens empty. Rejects when the load fails. */
export function useLoadSessionExercises(injuryId: string) {
  const queryClient = useQueryClient();
  return (sessionId: string) =>
    queryClient.fetchQuery({
      queryKey: queryKeys.patient.caseExercises(injuryId, sessionId),
      queryFn: async ({ signal }) => (await api.get<{ data: SessionExercises }>(exercisesUrl(injuryId, sessionId), { signal })).data.data,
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
