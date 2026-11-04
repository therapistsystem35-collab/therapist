/**
 * GET /api/admin/analytics/sections/{key} payloads, as the Admin Analytics page reads them.
 * Chart series are drawn by adminAnalyticsRuntime from the raw JSON, so only rendered fields are typed.
 */
type Direction = 'up' | 'down' | 'flat';

type Slice = { key: string; label: string; color: string; value: number; percent: number; filters?: string[] };

type EmptyFlag = { empty: boolean };

export type KpiCard = {
  key: string;
  label: string;
  value: number | string;
  suffix?: string | null;
  previous?: number | string | null;
  change?: { direction: Direction; label: string } | null;
  trend_from?: string | null;
  note?: string | null;
  spark?: unknown;
  secondary?: { tone: string; text: string } | null;
};

export type KpiSection = { cards: KpiCard[] };

export type RevenueCard = {
  key: string;
  label: string;
  format?: string;
  value: number | null;
  previous: number | null;
  signed?: boolean;
  change?: { direction: Direction; label: string; absolute: number; tone?: string } | null;
  spark?: unknown;
};

type MovementKinds = { new: number; expansion: number; reactivation: number; contraction: number; churn: number };

export type RevenueSection = {
  currency?: string;
  other_currencies?: string[];
  empty: boolean;
  cards: RevenueCard[];
  movements: EmptyFlag & { counts: MovementKinds; totals: MovementKinds };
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

export type GrowthSection = {
  growth?: EmptyFlag;
  status: EmptyFlag & { slices: Slice[]; cancelled: number };
};

export type EngagementSection = {
  funnel?: EmptyFlag & { note?: string | null };
  segments: EmptyFlag & { slices: Slice[] };
  weekly: EmptyFlag & { tracking_started_on?: string | null };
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
  tracking_started_on?: string | null;
};

export type DistributionsSection = { patients?: { total: number }; sessions?: { total: number } };

export type SessionsSection = { series?: EmptyFlag };

export type SessionsHeatmapSection = { heatmap: EmptyFlag & { rows: HeatRow[]; hours: number[]; busiest: string } };

export type ChannelsSection = {
  whatsapp: EmptyFlag & {
    delivery_started_on?: string | null;
    delivery_tracked?: boolean;
    stats: { success_rate: number | null; total: number; failed: number };
  };
  ai?: EmptyFlag;
};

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
