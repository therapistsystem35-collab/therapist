import { useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';
import type { DashboardFollowUpData, DashboardRecentPatientData, DashboardScheduleRowData, PhysioDashboardData } from '../generated/api';

/**
 * Physio home (/api/physio/dashboard; PhysioDashboardController). Shapes in
 * app/Http/Data/Physio/Dashboard (generated types). Read only. Patient and case ids are EncryptedIds.
 */

/** One of today's appointments (the first five, by time). `time` is the therapist's 24h clock ("09:30"). */
export type DashboardScheduleRow = Omit<DashboardScheduleRowData, 'status'> & { status: DashboardAppointmentStatus };

export type DashboardAppointmentStatus = 'scheduled' | 'completed' | 'cancelled' | 'missed';

export type DashboardFollowUp = DashboardFollowUpData;

export type DashboardRecentPatient = DashboardRecentPatientData;

export type PhysioDashboard = Omit<PhysioDashboardData, 'schedule'> & {
  schedule: Omit<PhysioDashboardData['schedule'], 'rows'> & { rows: DashboardScheduleRow[] };
};

/**
 * Shared with the router's first-load prefetch (router.tsx), so the page finds the read in flight. The short staleTime
 * keeps a prefetch that finished before the page mounted from being fetched a second time on mount.
 */
export const physioDashboardQuery = () => ({
  queryKey: queryKeys.physio.dashboard,
  queryFn: async ({ signal }: { signal: AbortSignal }) => (await api.get<{ data: PhysioDashboard }>('/physio/dashboard', { signal })).data.data,
  staleTime: 10_000,
});

export function usePhysioDashboard() {
  return useQuery(physioDashboardQuery());
}
