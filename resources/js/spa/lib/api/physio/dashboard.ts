import { useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';

/**
 * Physio home (/api/physio/dashboard; PhysioDashboardController). Resource in
 * app/Http/Resources/Physio/Dashboard. Read only. Patient and case ids are EncryptedIds.
 */

export type DashboardScheduleRow = {
  id: string;
  time: string;
  name: string;
  type_label: string;
  status: string;
  status_label: string;
};

export type DashboardFollowUp = {
  patient_id: string;
  case_id: string;
  patient_name: string;
  initials: string;
  case_title: string;
  last_session_date: string | null;
  days_since_last_session: number | null;
};

/** PhysioDashboardResource. */
export type PhysioDashboard = {
  greeting: string;
  stats: { today: number; remaining_week: number; open_cases: number };
  schedule: {
    has_more: boolean;
    next: { time: string; name: string } | null;
    done_for_today: boolean;
    rows: DashboardScheduleRow[];
  };
  follow_ups: DashboardFollowUp[];
  recent_patients: { has_more: boolean; rows: { id: string; name: string; initials: string }[] };
};

export function usePhysioDashboard() {
  return useQuery({
    queryKey: queryKeys.physio.dashboard,
    queryFn: async () => (await api.get<{ data: PhysioDashboard }>('/physio/dashboard')).data.data,
  });
}
