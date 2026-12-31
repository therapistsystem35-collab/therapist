import { useQuery, useQueryClient } from '@tanstack/react-query';
import { t } from '../../i18n/t';
import { api } from '../client';
import { useApiMutation } from '../mutation';
import { queryKeys } from '../queryKeys';
import { useQueuePanelExport } from '../queuePanelExport';
import { apiUrl, physioPatientUrl } from '../url';
import type { CaseIcfData, IcfChartData, IcfItemData, IcfSourceData } from '../generated/api';

/**
 * The case's ICF charts (PhysioCaseIcfController) and the case fields a chart can prefill from. Every write answers
 * with the refreshed list, which replaces the cached one at once.
 */
export type CaseIcf = CaseIcfData;
export type IcfChartRecord = IcfChartData;
export type IcfItemRecord = IcfItemData;
export type IcfSource = IcfSourceData;

/** What a save sends: the chart's date (Y-m-d), title, notes and every item of its six boxes in order. */
export interface IcfChartPayload {
  chart_date: string;
  title: string;
  notes: string;
  items: IcfItemData[];
}

const icfUrl = (patientId: string, caseId: string, ...rest: string[]) =>
  apiUrl(physioPatientUrl(patientId), 'cases', caseId, 'icf', ...rest);

export function useCaseIcf(patientId: string, caseId: string) {
  return useQuery({
    queryKey: queryKeys.physio.caseIcf(patientId, caseId),
    queryFn: async ({ signal }) => (await api.get<{ data: CaseIcf }>(icfUrl(patientId, caseId), { signal })).data.data,
    enabled: patientId !== '' && caseId !== '',
  });
}

/** Creates a chart (no id) or saves an existing one. */
export function useSaveIcfChart(patientId: string, caseId: string) {
  const queryClient = useQueryClient();

  return useApiMutation({
    mutationFn: async ({ id, payload }: { id: string | null; payload: IcfChartPayload }) => {
      const response = id === null
        ? await api.post<{ data: CaseIcf }>(icfUrl(patientId, caseId), payload)
        : await api.put<{ data: CaseIcf }>(icfUrl(patientId, caseId, id), payload);
      const list = response.data.data;
      queryClient.setQueryData(queryKeys.physio.caseIcf(patientId, caseId), list);
      return list;
    },
    invalidates: [],
    success: t('physio.case_icf.saved'),
    failure: t('physio.case_icf.could_not_save'),
    form: true,
  });
}

export function useDeleteIcfChart(patientId: string, caseId: string) {
  const queryClient = useQueryClient();

  return useApiMutation({
    mutationFn: async (chartId: string) => {
      const list = (await api.delete<{ data: CaseIcf }>(icfUrl(patientId, caseId, chartId))).data.data;
      queryClient.setQueryData(queryKeys.physio.caseIcf(patientId, caseId), list);
      return list;
    },
    invalidates: [],
    success: t('physio.case_icf.deleted'),
    failure: t('physio.case_icf.could_not_delete'),
  });
}

/** Queues the chart's PDF (PhysioExportController::icfChart); the bell says when it is ready. */
export function useExportIcfChart(patientId: string, caseId: string) {
  return useQueuePanelExport('/physio-dashboard/exports/icf-chart', (chartId: string) => ({
    patient_id: patientId,
    case_id: caseId,
    chart_id: chartId,
  }));
}
