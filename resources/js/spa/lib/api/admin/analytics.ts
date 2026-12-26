import { keepPreviousData, useQueries, useQuery } from '@tanstack/react-query';
import { api } from '../client';
import { queryKeys } from '../queryKeys';
import { apiUrl } from '../url';
import { useQueuePanelExport } from '../queuePanelExport';
import type { NamedOption } from '../types';

/**
 * Admin analytics: /api/admin/analytics, /analytics/sections/{key} and /analytics/therapists
 * (AdminAnalyticsController; Resources in app/Http/Resources/Admin/Analytics). Read only; the export
 * is queued on the panel route. A tampered plan or therapist id answers 422 on `planId` / `therapistId`.
 * Section payloads are drawn by pages/admin/analyticsCharts.ts.
 */

/** `dateFrom` / `dateTo` only count with the `custom` period; `plan` and `therapist` are encrypted ids. */
export type AnalyticsFilters = { period: string; dateFrom: string; dateTo: string; compare: boolean; plan: string; therapist: string };

export type AnalyticsMeta = {
  summary: string;
  cache: { seconds: number; label: string };
  plans: NamedOption[];
  selected_therapist: string;
  sections: string[];
};

type Direction = 'up' | 'down' | 'flat';

export type Slice = { key: string; label: string; color: string; value: number; percent: number; filters?: string[] };

type EmptyFlag = { empty: boolean };

type Series = Array<number | null>;

export type Spark = { labels: string[]; values: Series };

export type SparkCard = { kind?: string; spark?: Spark | null };

export type KpiCard = {
  key: string;
  label: string;
  value: number | string;
  suffix?: string | null;
  previous?: number | string | null;
  change?: { direction: Direction; label: string } | null;
  trend_from?: string | null;
  note?: string | null;
  kind?: string;
  spark?: Spark | null;
  secondary?: { tone: string; text: string } | null;
};

export type KpiSection = { cards: KpiCard[] };

export type RevenueCard = {
  key: string;
  label: string;
  format?: string;
  hint?: string | null;
  value: number | null;
  previous: number | null;
  signed?: boolean;
  change?: { direction: Direction; label: string; absolute: number; tone?: string } | null;
  kind?: string;
  spark?: Spark | null;
};

type MovementKinds = { new: number; expansion: number; reactivation: number; contraction: number; churn: number };

export type RevenueSection = {
  currency?: string;
  other_currencies?: string[];
  empty: boolean;
  cards: RevenueCard[];
  movements: EmptyFlag & {
    counts: MovementKinds;
    totals: MovementKinds;
    labels: string[];
    new: number[];
    expansion: number[];
    reactivation: number[];
    contraction: number[];
    churn: number[];
    mrr: number[];
  };
  retention: {
    opening_mrr: number;
    nrr: number | null;
    grr: number | null;
    logo_churn: number | null;
    paying_open: number;
    churned: number;
  };
  cash: { amount: number; refunded: number; previous: number; change?: { label: string } | null };
  plan_mix: { rows: Array<{ plan: string; billing: string; therapists: number; mrr: number; share: number }> };
  trial: { rate: number | null; started: number; converted: number; median_days: number | null };
  cohorts: {
    columns: number;
    rows: Array<{ label: string; size: number; cells: Array<{ count: number; percent: number } | null> }>;
  };
};

export type GrowthSeries = EmptyFlag & { labels: string[]; new_patients: number[]; cumulative_therapists: number[]; cumulative_patients: number[] };

export type GrowthSection = {
  growth?: GrowthSeries;
  status: EmptyFlag & { slices: Slice[]; total: number; cancelled: number };
};

export type FunnelStep = { label: string; value: number; conversion: number | null; of_first: number | null };

export type Funnel = EmptyFlag & { steps: FunnelStep[]; note?: string | null };

export type EngagementSection = {
  funnel?: Funnel;
  segments: EmptyFlag & { slices: Slice[]; total: number };
  weekly: EmptyFlag & { labels: string[]; values: Series; tracking_started_on?: string | null };
};

export type HeatCell = { hour: number; value: number; level: number };

export type HeatRow = { day: string; cells: HeatCell[]; other: { value: number; level: number } };

export type UsageSection = {
  empty: boolean;
  title?: string | null;
  rows: HeatRow[];
  hours: number[];
  single?: boolean;
  summary?: string;
  hour_labels: string[];
  by_hour: number[];
  peak_hour?: number | null;
  day_labels: string[];
  by_day: number[];
  peak_day_index?: number | null;
  tracking_started_on?: string | null;
};

export type Histogram = { total: number; labels: string[]; values: number[]; unit: string };

export type DistributionsSection = { patients?: Histogram; sessions?: Histogram };

export type SessionSeries = EmptyFlag & {
  labels: string[];
  confirmed: number[];
  auto: number[];
  missed: number[];
  cancelled: number[];
  marker?: { index: number; label: string } | null;
};

export type SessionsSection = { series?: SessionSeries };


/** One half hour of the practice day: `average` = sessions running at once on an average day; `level` 0..5 of the busiest slot. */
export type PeakSlot = { slot: number; start: string; end: string; minutes: number; average: number; level: number; peak: boolean };

export type PeakHours = EmptyFlag & {
  slots: PeakSlot[];
  days: number;
  max_average: number;
  peak: PeakSlot | null;
  first: PeakSlot | null;
  last: PeakSlot | null;
  busiest: { from_slot: number; to_slot: number; start: string; end: string; share: number } | null;
};

/** When sessions happen: both charts come in one section (one request, one query). */
export type SessionsHeatmapSection = { heatmap: EmptyFlag & { rows: HeatRow[]; hours: number[]; busiest: string }; peak_hours: PeakHours };

export type WhatsAppSeries = EmptyFlag & {
  labels: string[];
  unit: string;
  groups: Record<string, { sent: Series; delivered: Series; failed: Series }>;
  delivery_started_on?: string | null;
  delivery_tracked?: boolean;
  stats: { success_rate: number | null; total: number; failed: number };
};

export type AiSeries = EmptyFlag & { labels: string[]; success: number[]; failed: number[]; tokens: number[] };

export type ChannelsSection = { whatsapp: WhatsAppSeries; ai?: AiSeries };

export type TopRow = { therapist_id?: string | null; name: string; plan?: string | null; value: number | string };

export type TopSection = { hidden?: boolean; metrics: Record<string, { label: string; rows: TopRow[] }> };

export type AttentionSection = {
  total: number;
  rows: Array<{
    therapist_id?: string | null;
    name: string;
    plan?: string | null;
    reason: string;
    reason_label: string;
    reasons?: string[];
    extra?: string[];
    last_seen?: string | null;
    ends_at?: string | null;
  }>;
};

/** Section key → payload. A section is absent until its request resolves. */
export type AnalyticsSections = Partial<{
  kpi_primary: KpiSection;
  kpi_secondary: KpiSection;
  revenue: RevenueSection;
  growth: GrowthSection;
  engagement: EngagementSection;
  therapist_usage: UsageSection;
  distributions: DistributionsSection;
  sessions: SessionsSection;
  sessions_heatmap: SessionsHeatmapSection;
  usage: ChannelsSection;
  top: TopSection;
  attention: AttentionSection;
}>;

function paramsOf(filters: AnalyticsFilters) {
  return {
    period: filters.period,
    date_from: filters.dateFrom,
    date_to: filters.dateTo,
    compare: filters.compare ? 1 : 0,
    plan: filters.plan || undefined,
    therapist: filters.therapist || undefined,
  };
}

const SECTION_CONCURRENCY = 4;
let sectionsRunning = 0;
const sectionsWaiting: Array<() => void> = [];

/** Runs at most SECTION_CONCURRENCY section requests at once, in the order they were asked for. */
async function limitSections<T>(task: () => Promise<T>): Promise<T> {
  if (sectionsRunning < SECTION_CONCURRENCY) {
    sectionsRunning += 1;
  } else {
    await new Promise<void>((resolve) => sectionsWaiting.push(resolve));
  }
  try {
    return await task();
  } finally {
    const next = sectionsWaiting.shift();
    if (next) next();
    else sectionsRunning -= 1;
  }
}

export function useAnalyticsMeta(filters: AnalyticsFilters) {
  return useQuery({
    queryKey: queryKeys.admin.analyticsMeta(filters),
    queryFn: async ({ signal }) => (await api.get<{ data: AnalyticsMeta }>('/admin/analytics', { params: paramsOf(filters), signal })).data.data,
  });
}

/**
 * Loads the `keys` sections (from the meta answer) for `filters`. `sections` fills in as each one
 * resolves; `error` is the first failed section's error.
 */
export function useAnalyticsSections(filters: AnalyticsFilters, keys: string[]) {
  return useQueries({
    queries: keys.map((key) => ({
      queryKey: queryKeys.admin.analyticsSection(key, filters),
      queryFn: ({ signal }: { signal: AbortSignal }) => limitSections(async () =>
        (await api.get<{ data: unknown }>(apiUrl('/admin/analytics/sections', key), { params: paramsOf(filters), signal })).data.data),
    })),
    combine: (results) => {
      const sections: Record<string, unknown> = {};
      results.forEach((result, index) => {
        if (result.data !== undefined) sections[keys[index]] = result.data;
      });
      return {
        sections: sections as AnalyticsSections,
        error: results.find((result) => result.isError)?.error ?? null,
      };
    },
  });
}

/** Therapists whose name, email or phone matches `term`; nothing is asked for an empty term. */
export function useAnalyticsTherapists(term: string) {
  return useQuery({
    queryKey: queryKeys.admin.analyticsTherapists(term),
    enabled: term !== '',
    placeholderData: keepPreviousData,
    queryFn: async () => (await api.get<{ data: NamedOption[] }>('/admin/analytics/therapists', { params: { q: term } })).data.data,
  });
}

/** Queues the analytics CSV for the filters; the file arrives as a Download notification. */
export function useAnalyticsExport() {
  return useQueuePanelExport('/admin-dashboard/exports/analytics', (filters: AnalyticsFilters) => ({
    period: filters.period,
    date_from: filters.dateFrom || undefined,
    date_to: filters.dateTo || undefined,
    compare: filters.compare ? '1' : '0',
    plan_id: filters.plan || undefined,
    therapist_id: filters.therapist || undefined,
  }));
}
