import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { FilterBar } from '../../components/lists/FilterBar';
import { ListPager } from '../../components/lists/ListPager';
import { Alert, Badge, Button, EmptyState, Loading, PageHeader, TextField } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { useDeferredFilters } from '../../lib/lists/useDeferredFilters';
import {
    fetchNotifications,
    markAllNotificationsRead,
    markNotificationRead,
    type NotificationTab,
} from '../../lib/notifications/api';

const FILTER_DEFAULTS = {
    search: '',
};

const TABS: { value: NotificationTab; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'unread', label: 'Unread' },
    { value: 'system', label: 'System' },
    { value: 'activity', label: 'Activity' },
];

export function NotificationsPage() {
    const queryClient = useQueryClient();
    const filters = useDeferredFilters(FILTER_DEFAULTS);
    const [tab, setTab] = useState<NotificationTab>('all');
    const [page, setPage] = useState(1);

    const query = useQuery({
        queryKey: ['notifications', tab, filters.applied, page],
        queryFn: () =>
            fetchNotifications({
                tab,
                search: filters.applied.search,
                page,
            }),
    });

    const invalidateInbox = () => {
        void queryClient.invalidateQueries({ queryKey: ['notifications'] });
    };

    const markOne = useMutation({
        mutationFn: markNotificationRead,
        onSuccess: invalidateInbox,
    });

    const markAll = useMutation({
        mutationFn: markAllNotificationsRead,
        onSuccess: invalidateInbox,
    });

    const items = query.data?.data ?? [];
    const meta = query.data?.meta;
    const globalUnread = meta?.global_unread ?? 0;

    const errorMessage = useMemo(() => {
        if (!query.error) {
            return undefined;
        }

        return query.error instanceof ApiError ? query.error.message : 'Failed to load notifications';
    }, [query.error]);

    return (
        <div>
            <PageHeader
                title="Notifications"
                description="Inbox alerts and activity for your account."
                actions={
                    <Button
                        type="button"
                        variant="secondary"
                        busy={markAll.isPending}
                        busyLabel="Marking…"
                        disabled={globalUnread === 0}
                        onClick={() => markAll.mutate()}
                    >
                        Mark all as read
                    </Button>
                }
            />

            {errorMessage ? (
                <Alert tone="danger" title="Could not load inbox">
                    {errorMessage}
                </Alert>
            ) : null}

            <div className="mb-4 flex flex-wrap gap-2">
                {TABS.map((entry) => {
                    const count =
                        entry.value === 'all'
                            ? meta?.tab_counts.total
                            : entry.value === 'unread'
                              ? meta?.tab_counts.unread
                              : entry.value === 'system'
                                ? meta?.tab_counts.system
                                : meta?.tab_counts.activity;

                    return (
                        <button
                            key={entry.value}
                            type="button"
                            className={`rounded-md px-3 py-1.5 text-sm font-medium transition ${
                                tab === entry.value
                                    ? 'bg-sky-50 text-sky-800 ring-1 ring-sky-200'
                                    : 'bg-white text-zinc-600 ring-1 ring-zinc-200 hover:bg-zinc-50'
                            }`}
                            onClick={() => {
                                setTab(entry.value);
                                setPage(1);
                            }}
                        >
                            {entry.label}
                            {typeof count === 'number' ? (
                                <span className="ml-1.5 text-xs text-zinc-500">{count}</span>
                            ) : null}
                        </button>
                    );
                })}
            </div>

            <FilterBar
                busy={query.isFetching && !query.isLoading}
                clearVisible={filters.isActive}
                onApply={() => {
                    setPage(1);
                    filters.apply();
                }}
                onClear={() => {
                    setPage(1);
                    filters.clear();
                }}
            >
                <TextField
                    label="Search"
                    name="search"
                    value={filters.draft.search}
                    onChange={(e) => filters.setDraftField('search', e.target.value)}
                    onKeyDown={(e) => {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            setPage(1);
                            filters.apply();
                        }
                    }}
                />
            </FilterBar>

            {query.isLoading ? <Loading label="Loading notifications…" /> : null}

            {!query.isLoading && items.length === 0 ? (
                <EmptyState
                    title={filters.isActive || tab !== 'all' ? 'No matching notifications' : 'No notifications yet'}
                    description={
                        filters.isActive || tab !== 'all'
                            ? 'Try clearing search or switching tabs.'
                            : 'New alerts will show up here.'
                    }
                    filtered={filters.isActive || tab !== 'all'}
                />
            ) : null}

            {items.length > 0 ? (
                <div className="overflow-hidden rounded-lg border border-zinc-200 bg-white">
                    <ul className="divide-y divide-zinc-200">
                        {items.map((item) => (
                            <li
                                key={item.id}
                                className={`flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-start sm:justify-between ${
                                    item.is_unread ? 'bg-sky-50/40' : ''
                                }`}
                            >
                                <div className="min-w-0 space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="text-sm font-medium text-zinc-900">{item.title}</p>
                                        {item.is_unread ? <Badge tone="info">Unread</Badge> : null}
                                        <Badge tone="neutral">{item.category}</Badge>
                                    </div>
                                    <p className="text-sm text-zinc-600">{item.body}</p>
                                    <p className="text-xs text-zinc-400">
                                        {item.sender_name}
                                        {item.created_at
                                            ? ` · ${new Date(item.created_at).toLocaleString()}`
                                            : ''}
                                    </p>
                                </div>
                                {item.is_unread ? (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        className="!px-2 !py-1 text-xs shrink-0"
                                        busy={markOne.isPending && markOne.variables === item.id}
                                        busyLabel="…"
                                        onClick={() => markOne.mutate(item.id)}
                                    >
                                        Mark read
                                    </Button>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                    <ListPager
                        meta={
                            meta
                                ? {
                                      page: meta.page,
                                      last_page: meta.last_page,
                                      total: meta.total,
                                      per_page: meta.per_page,
                                  }
                                : undefined
                        }
                        rowCount={items.length}
                        noun="notification"
                        busy={query.isFetching}
                        onPrev={() => setPage((current) => Math.max(1, current - 1))}
                        onNext={() =>
                            setPage((current) =>
                                meta ? Math.min(meta.last_page, current + 1) : current + 1,
                            )
                        }
                    />
                </div>
            ) : null}
        </div>
    );
}
