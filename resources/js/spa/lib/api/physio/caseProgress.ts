import { useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';
import { apiUrl, physioPatientUrl } from '../url';
import type { PainProgression } from './cases';

/**
 * The case Progress tab (GET /api/physio/patients/{patient}/cases/{case}/progress; PhysioCaseProgressController,
 * CaseProgressResource): the pain trend and the ROM and strength series built from the filled assessments.
 */

export type ProgressLabel = { key: string; label: string };

/** One filled form: `values[rowKey][columnKey]`, null when not recorded (never 0). */
export type ProgressEntry = {
  filled_at: string;
  /** `Y-m-d`. */
  date: string;
  date_label: string;
  session_ordinal: number | null;
  values: Record<string, Record<string, number | null>>;
};

/** ROM (degrees) or strength (0 to 5): one row per joint, one column per side, entries oldest first. */
export type ProgressSeries = {
  available: boolean;
  template_name: string;
  rows: ProgressLabel[];
  columns: ProgressLabel[];
  min: number;
  max: number;
  /** '°' or '/5'. */
  unit: string;
  entries: ProgressEntry[];
};

export type CaseProgress = { pain: PainProgression; rom: ProgressSeries; strength: ProgressSeries };

/**
 * Loads once the Progress tab has been opened (`enabled`), then stays: the case writes that change it (template fill,
 * delete, assign, session writes) invalidate the key themselves.
 */
export function useCaseProgress(patientId: string, caseId: string, enabled: boolean) {
  return useQuery({
    queryKey: queryKeys.physio.caseProgress(patientId, caseId),
    enabled: enabled && patientId !== '' && caseId !== '',
    staleTime: Infinity,
    refetchOnWindowFocus: false,
    queryFn: async ({ signal }) => (await api.get<{ data: CaseProgress }>(apiUrl(physioPatientUrl(patientId), 'cases', caseId, 'progress'), { signal })).data.data,
  });
}
