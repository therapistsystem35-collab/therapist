import { useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';

/**
 * Physio home (/api/physio/dashboard; PhysioDashboardController). Resource in
 * app/Http/Resources/Physio/Dashboard. Read only. Patient and case ids are EncryptedIds.
 */

/** One of today's appointments (the first five, by time). `time` is the therapist's 24h clock ("09:30"). */
export type DashboardScheduleRow = {
  id: string;
  time: string;
  name: string;
  type_label: string;
  /** AppointmentStatus value: scheduled, completed, cancelled or missed. */
  status: DashboardAppointmentStatus;
  status_label: string;
};

export type DashboardAppointmentStatus = 'scheduled' | 'completed' | 'cancelled' | 'missed';

export type DashboardFollowUp = {
  patient_id: string;
  case_id: string;
  patient_name: string;
  initials: string;
  /** Null when the case has no title; the page shows the translated "Untitled case". */
  case_title: string | null;
  /** DisplayDate::FORMAT, or null when the case has no session yet. */
  last_session_date: string | null;
  days_since_last_session: number | null;
};

export type DashboardRecentPatient = { id: string; name: string; initials: string };

/** PhysioDashboardResource. */
export type PhysioDashboard = {
  /** "Welcome back, Dr. {last name}", falling back to the full name, then "Welcome back". */
  greeting: string;
  stats: { today: number; remaining_week: number; open_cases: number };
  schedule: {
    /** More than the five rows below are booked today. */
    has_more: boolean;
    /** The first scheduled visit at or after now, today. */
    next: { time: string; name: string } | null;
    /** Today has appointments but none still scheduled ahead. */
    done_for_today: boolean;
    rows: DashboardScheduleRow[];
  };
  follow_ups: DashboardFollowUp[];
  recent_patients: { has_more: boolean; rows: DashboardRecentPatient[] };
};

/**
 * Shared with the router's first-load prefetch (router.tsx), so the page finds the read in flight. The short staleTime
 * keeps a prefetch that finished before the page mounted from being fetched a second time on mount.
 */
export const physioDashboardQuery = () => ({
  queryKey: queryKeys.physio.dashboard,
  queryFn: async () => (await api.get<{ data: PhysioDashboard }>('/physio/dashboard')).data.data,
  staleTime: 10_000,
});

export function usePhysioDashboard() {
  return useQuery(physioDashboardQuery());
}
