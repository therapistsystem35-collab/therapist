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

export type AnalysisCompletion = {
  rate?: number;
  closed_this_period?: number;
  caseload_in_period?: number;
  period_range?: string;
  trend_display?: string;
  trend_label?: string;
  trend_positive?: boolean;
  trend_negative?: boolean;
};

export type AnalysisPain = {
  has_data?: boolean;
  relief?: number | null;
  lasting?: number | null;
  relief_sessions?: number;
  lasting_cases?: number;
  min_sessions?: number;
  min_cases?: number;
};

export type NoShowCell = { rate: number | null; missed: number; attended: number; rated: number; sparse: boolean; level: number };

export type NoShowSlots = {
  has_data?: boolean;
  hours?: { hour: number; label: string }[];
  rows?: { day: string; cells: NoShowCell[]; rate: number | null; rated: number; sparse: boolean }[];
  overall_rate?: number | null;
  rated?: number;
  missed?: number;
  attended?: number;
  min_sample?: number;
};

/** The metrics a plan can lock; `upgrade` names the cheapest plan that grants each (null when none does). */
export type AnalysisUpgradeKey =
  | 'stat_cards'
  | 'clinical_pain_change'
  | 'case_opened_closed'
  | 'session_peak_hours'
  | 'session_busiest_days'
  | 'case_completion_rate'
  | 'no_show_by_slot'
  | 'booking_lead_time'
  | 'reminders_sent';

/** PhysioAnalysisResource. */
export type Analysis = {
  period: string;
  onlineBooking: {
    total: number;
    new_patients: number;
    returning_patients: number;
  } | null;
  exports_enabled: boolean;
  exports_upgrade_plan: string | null;
  access: Record<string, boolean>;
  upgrade: Partial<Record<AnalysisUpgradeKey, string | null>>;
  dashboard: {
    statCards: AnalysisStatCards | null;
    caseCompletionRate: AnalysisCompletion | null;
    clinicalPainChange: AnalysisPain | null;
    unbookedPatients: { patients: UnbookedPatient[]; flagged_count: number; truncated: boolean } | null;
    remindersSent: { count: number; trend: string; trend_up: boolean } | null;
    exerciseUsage: { has_data: boolean; rows: { exercise_id: string; name: string; times_prescribed: number; patients: number; share: number }[] } | null;
    bodyAreas: { has_data: boolean; rows: { body_area: string; count: number; share: number }[] } | null;
    keyInsight: { message?: string };
  };
  charts: {
    appointmentsByStatus: { has_data?: boolean; labels?: string[]; completed?: number[]; missed?: number[]; cancelled?: number[]; totals?: Record<string, number>; sparse?: boolean };
    casesOpenedVsClosed: { has_data?: boolean; labels?: string[]; opened?: number[]; closed?: number[]; sparse?: boolean };
    peakHours: { has_data?: boolean; labels?: string[]; counts?: number[]; peak_index?: number };
    dayPeakHours: DayPeakHours;
    busiestDays: { has_data?: boolean; labels?: string[]; counts?: number[]; peak_index?: number };
    remindersSent: { has_data?: boolean; labels?: string[]; sent?: number[] };
    noShowBySlot: NoShowSlots;
    bookingLeadTime: { has_data?: boolean; labels?: string[]; counts?: number[]; total?: number; median_days?: number | null; same_day_share?: number | null; backdated?: number };
    locked: Record<string, boolean>;
  };
};

/** One half hour of the day: `average` = sessions running at once on an average day of the period; `level` 0..5 of the busiest half hour. */
export type DayPeakSlot = { slot: number; start: string; end: string; minutes: number; average: number; level: number; peak: boolean };

/** The 24-hour day in 48 half hours (the half-circle chart). Only `has_data` is sent when the chart is locked. */
export type DayPeakHours = {
  has_data?: boolean;
  slots?: DayPeakSlot[];
  days?: number;
  max_average?: number;
  peak?: DayPeakSlot | null;
  first?: DayPeakSlot | null;
  last?: DayPeakSlot | null;
  busiest?: { from_slot: number; to_slot: number; start: string; end: string; share: number } | null;
};

export function usePhysioAnalysis(filters: StatementPeriod) {
  return useQuery({
    queryKey: queryKeys.physio.analysis(filters),
    queryFn: async ({ signal }) => (await api.get<{ data: Analysis }>('/physio/analysis', { params: periodParams(filters), signal })).data.data,
    placeholderData: keepPreviousData,
  });
}
