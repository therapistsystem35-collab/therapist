import { useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { apiUrl, physioPatientUrl } from '../url';
import type { CaseIsncsciData, IsncsciExamData } from '../generated/api';

/**
 * The case's ISNCSCI (ASIA) exams (PhysioCaseIsncsciController). Every write answers with the refreshed list, which
 * replaces the cached one at once.
 */
export type CaseIsncsci = CaseIsncsciData;
export type IsncsciExamRecord = IsncsciExamData;

/**
 * What a save sends: raw scores as entered (an empty cell is left out), and results only for a completed exam. The
 * exam date and examiner are not sent: the server sets them when the exam is created.
 */
export interface IsncsciExamPayload {
  status: 'draft' | 'completed';
  comments: string;
  scores: IsncsciExamData['scores'];
  voluntary_anal_contraction: string | null;
  deep_anal_pressure: string | null;
  right_lowest_non_key_muscle: string | null;
  left_lowest_non_key_muscle: string | null;
  results: IsncsciExamData['results'];
  calculator_version: string | null;
}

const isncsciUrl = (patientId: string, caseId: string, ...rest: string[]) =>
  apiUrl(physioPatientUrl(patientId), 'cases', caseId, 'isncsci', ...rest);

export function useCaseIsncsci(patientId: string, caseId: string) {
  return useQuery({
    queryKey: queryKeys.physio.caseIsncsci(patientId, caseId),
    queryFn: async ({ signal }) => (await api.get<{ data: CaseIsncsci }>(isncsciUrl(patientId, caseId), { signal })).data.data,
    enabled: patientId !== '' && caseId !== '',
  });
}

/** Creates an exam (no id) or saves an existing one. */
export function useSaveIsncsciExam(patientId: string, caseId: string) {
  const queryClient = useQueryClient();

  return useApiMutation({
    mutationFn: async ({ id, payload }: { id: string | null; payload: IsncsciExamPayload }) => {
      const response = id === null
        ? await api.post<{ data: CaseIsncsci }>(isncsciUrl(patientId, caseId), payload)
        : await api.put<{ data: CaseIsncsci }>(isncsciUrl(patientId, caseId, id), payload);
      const list = response.data.data;
      queryClient.setQueryData(queryKeys.physio.caseIsncsci(patientId, caseId), list);
      return list;
    },
    invalidates: [],
    success: t('physio.case_isncsci.saved'),
    failure: t('physio.case_isncsci.could_not_save'),
    form: true,
  });
}

export function useDeleteIsncsciExam(patientId: string, caseId: string) {
  const queryClient = useQueryClient();

  return useApiMutation({
    mutationFn: async (examId: string) => {
      const list = (await api.delete<{ data: CaseIsncsci }>(isncsciUrl(patientId, caseId, examId))).data.data;
      queryClient.setQueryData(queryKeys.physio.caseIsncsci(patientId, caseId), list);
      return list;
    },
    invalidates: [],
    success: t('physio.case_isncsci.deleted'),
    failure: t('physio.case_isncsci.could_not_delete'),
  });
}
