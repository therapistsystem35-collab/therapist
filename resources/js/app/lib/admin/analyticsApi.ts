import { apiGet, apiPost } from '../api/client';

export async function fetchAdminAnalyticsOptions() {
    return apiGet<{
        data: { plans: Array<{ id: number; name: string }>; therapists: Array<{ id: number; name: string }> };
        meta: { sections: string[]; presets: string[] };
    }>('/api/admin/analytics/options');
}

export async function fetchAdminAnalyticsSection(
    section: string,
    query: { period?: string; date_from?: string; date_to?: string } = {},
) {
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
    return apiGet<{ data: Record<string, unknown>; meta: Record<string, string> }>(
        `/api/admin/analytics/sections/${section}${encoded ? `?${encoded}` : ''}`,
    );
}

export async function queueAdminExport(payload: Record<string, unknown>) {
    return apiPost<{
        status: string;
        title: string;
        body: string;
        data?: { id: string; type: string };
    }>('/api/admin/exports', payload);
}
