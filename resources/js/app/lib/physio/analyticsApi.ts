import { apiGet, apiPost } from '../api/client';

export type AnalyticsPeriod = 'weekly' | 'monthly' | 'yearly';

export type AnalyticsQuery = {
    period?: AnalyticsPeriod;
    date_from?: string;
    date_to?: string;
};

function qs(query: AnalyticsQuery): string {
    const params = new URLSearchParams();
    if (query.period) {
        params.set('period', query.period);
    }
    if (query.date_from) {
        params.set('date_from', query.date_from);
    }
    if (query.date_to) {
        params.set('date_to', query.date_to);
    }
    const encoded = params.toString();

    return encoded === '' ? '' : `?${encoded}`;
}

export type AnalyticsSummary = {
    period: string;
    date_from: string;
    date_to: string;
    from: string;
    to: string;
    metric_access: Record<string, boolean>;
    exports_enabled: boolean;
    document_exports_enabled: boolean;
    stat_cards: Record<string, unknown> | null;
    case_completion_rate: Record<string, unknown> | null;
    clinical_pain_change: Record<string, unknown> | null;
    unbooked_patients: Record<string, unknown> | null;
    reminders_sent: Record<string, unknown> | null;
    exercise_usage: Record<string, unknown> | null;
    body_areas: Record<string, unknown> | null;
    key_insight: Record<string, unknown> | unknown[];
};

export type ChartSeries = {
    has_data?: boolean;
    labels?: string[];
    [key: string]: unknown;
};

export type AnalyticsCharts = {
    period: string;
    appointments_by_status: ChartSeries;
    cases_opened_vs_closed: ChartSeries;
    peak_hours: ChartSeries;
    busiest_days: ChartSeries;
    reminders_sent: ChartSeries;
    no_show_by_slot: ChartSeries;
    booking_lead_time: ChartSeries;
    locked: Record<string, boolean>;
};

export async function fetchAnalyticsSummary(query: AnalyticsQuery): Promise<AnalyticsSummary> {
    const response = await apiGet<{ data: AnalyticsSummary }>(
        `/api/physio/analytics/summary${qs(query)}`,
    );
    return response.data;
}

export async function fetchAnalyticsCharts(query: AnalyticsQuery): Promise<AnalyticsCharts> {
    const response = await apiGet<{ data: AnalyticsCharts }>(
        `/api/physio/analytics/charts${qs(query)}`,
    );
    return response.data;
}

export type IncomeStatement = {
    period: string;
    from: string;
    to: string;
    currency: string;
    lbp_rate: number;
    document_exports_enabled: boolean;
    total_revenue: number;
    total_expenses: number;
    net_profit: number;
    margin_percent: number;
    expense_breakdown: Array<{ category: string; total: number }>;
    series: Array<{ label: string; income: number; expense: number }>;
};

export async function fetchIncomeStatement(query: AnalyticsQuery & { currency?: string }) {
    const params = new URLSearchParams();
    if (query.period) {
        params.set('period', query.period);
    }
    if (query.date_from) {
        params.set('date_from', query.date_from);
    }
    if (query.date_to) {
        params.set('date_to', query.date_to);
    }
    if (query.currency) {
        params.set('currency', query.currency);
    }
    const encoded = params.toString();
    const response = await apiGet<{ data: IncomeStatement }>(
        `/api/physio/income-statement${encoded ? `?${encoded}` : ''}`,
    );
    return response.data;
}

export type ExportQueueResult = {
    status: 'queued' | 'already_in_progress';
    title: string;
    body: string;
    data?: { id: string; type: string };
};

export async function queuePhysioExport(
    type: string,
    payload: Record<string, unknown> = {},
): Promise<ExportQueueResult> {
    return apiPost<ExportQueueResult>(`/api/physio/exports/${type}`, payload);
}
