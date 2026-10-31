import { apiGet, apiPost } from '../api/client';

export type NotificationTab = 'all' | 'unread' | 'system' | 'activity';

export type NotificationInboxItem = {
    id: number;
    title: string;
    body: string;
    type: string;
    type_label: string;
    category: string;
    sender_name: string;
    is_unread: boolean;
    created_at: string | null;
};

export type NotificationInboxMeta = {
    page: number;
    per_page: number;
    total: number;
    last_page: number;
    tab_counts: {
        total: number;
        unread: number;
        system: number;
        activity: number;
    };
    global_unread: number;
};

export type NotificationInboxResponse = {
    data: NotificationInboxItem[];
    meta: NotificationInboxMeta;
};

export type NotificationListParams = {
    tab?: NotificationTab;
    search?: string;
    page?: number;
};

export async function fetchNotifications(
    params: NotificationListParams = {},
): Promise<NotificationInboxResponse> {
    const query = new URLSearchParams();

    if (params.tab && params.tab !== 'all') {
        query.set('tab', params.tab);
    }
    if (params.search?.trim()) {
        query.set('search', params.search.trim());
    }
    if (params.page && params.page > 1) {
        query.set('page', String(params.page));
    }

    const qs = query.toString();

    return apiGet<NotificationInboxResponse>(`/api/notifications${qs ? `?${qs}` : ''}`);
}

export async function fetchUnreadCount(): Promise<number> {
    const response = await apiGet<{ unread_count: number }>('/api/notifications/unread-count');

    return response.unread_count;
}

export async function markNotificationRead(id: number): Promise<number> {
    const response = await apiPost<{ ok: boolean; unread_count: number }>(
        `/api/notifications/${id}/read`,
    );

    return response.unread_count;
}

export async function markAllNotificationsRead(): Promise<void> {
    await apiPost<{ ok: boolean; unread_count: number }>('/api/notifications/mark-all-read');
}
