import { apiDelete, apiGet, apiPatch, apiPost } from '../api/client';

export async function fetchOpsSettings(): Promise<Record<string, unknown>> {
    const response = await apiGet<{ data: Record<string, unknown> }>('/api/admin/ops/settings');

    return response.data;
}

export async function updateOpsSettings(
    group: 'general' | 'notifications' | 'activation',
    payload: Record<string, unknown>,
): Promise<void> {
    await apiPatch('/api/admin/ops/settings', { group, payload });
}

export async function fetchOpsList(path: string): Promise<unknown> {
    const response = await apiGet<{ data: unknown }>(`/api/admin/ops/${path}`);

    return response.data;
}

export async function clearOpsErrors(): Promise<void> {
    await apiDelete('/api/admin/ops/errors');
}

export async function createOpsAdmin(payload: Record<string, unknown>): Promise<void> {
    await apiPost('/api/admin/ops/admins', payload);
}

export async function broadcastOpsNotification(payload: {
    title: string;
    body: string;
    audience: string;
}): Promise<void> {
    await apiPost('/api/admin/ops/broadcast', payload);
}
