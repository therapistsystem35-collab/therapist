import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';
import { periodParams, type StatementPeriod } from './income';

/**
 * Physio analysis (/api/physio/analysis; PhysioAnalysisController, PhysioAnalysisPresenter). Resource
 * in app/Http/Resources/Physio/Analysis. Read only; the period pill is remembered with
 * `useRememberPeriod` (./income). Metrics the plan does not include come back null or `locked`.
 */

export type AnalysisStatCards = {
  sessions_completed: number;
  sessions_completed_trend: string;
  sessions_completed_trend_up: boolean;
  active_patients: number;
  active_patients_trend: string;
  active_patients_trend_up: boolean;
  new_patients: number;
  new_patients_trend: string;
  new_patients_trend_up: boolean;
  sessions_in_period: number;
  sessions_in_period_trend: string;
  sessions_in_period_trend_up: boolean;
};

export type UnbookedPatient = {
  patient_id: string;
  full_name: string;
  initials: string;
  last_session_date: string | null;
  days_inactive: number;
  open_cases_count: number;
};

/** PhysioAnalysisResource. */
export type Analysis = {
  period: string;
  exports_enabled: boolean;
  exports_upgrade_plan: string | null;
  access: Record<string, boolean>;
  dashboard: {
    statCards: AnalysisStatCards | null;
    caseCompletionRate: { rate?: number; closed_this_period?: number; caseload_in_period?: number; trend_display?: string } | null;
    clinicalPainChange: { has_data?: boolean; relief?: number | null; lasting?: number | null; relief_sessions?: number; lasting_cases?: number } | null;
    unbookedPatients: { patients: UnbookedPatient[]; flagged_count: number; truncated: boolean } | null;
    remindersSent: { count: number; trend: string; trend_up: boolean } | null;
    exerciseUsage: { has_data: boolean; rows: { exercise_id: string; name: string; times_prescribed: number; patients: number; share: number }[] } | null;
    bodyAreas: { has_data: boolean; rows: { body_area: string; count: number; share: number }[] } | null;
    keyInsight: { message?: string };
  };
  charts: {
    appointmentActivity: {
      has_data?: boolean;
      labels?: string[];
      counts?: number[];
      cumulative?: number[];
      total?: number;
      rate?: number;
      peak_index?: number;
      peak_value?: number;
      peak_label?: string | null;
    };
    appointmentsByStatus: { has_data?: boolean; labels?: string[]; completed?: number[]; missed?: number[]; cancelled?: number[]; totals?: Record<string, number>; sparse?: boolean };
    casesOpenedVsClosed: { has_data?: boolean; labels?: string[]; opened?: number[]; closed?: number[]; sparse?: boolean };
    peakHours: { has_data?: boolean; labels?: string[]; counts?: number[] };
    busiestDays: { has_data?: boolean; labels?: string[]; counts?: number[] };
    remindersSent: { has_data?: boolean; labels?: string[]; sent?: number[] };
    bookingLeadTime: { has_data?: boolean; labels?: string[]; counts?: number[] };
    locked: Record<string, boolean>;
  };
};

export function usePhysioAnalysis(filters: StatementPeriod) {
  return useQuery({
    queryKey: queryKeys.physio.analysis(filters),
    queryFn: async () => (await api.get<{ data: Analysis }>('/physio/analysis', { params: periodParams(filters) })).data.data,
    placeholderData: keepPreviousData,
  });
}
