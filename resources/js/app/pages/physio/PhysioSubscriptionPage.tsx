import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { Alert, Button, Loading, PageHeader } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { useAuth } from '../../lib/auth/AuthContext';
import { fetchSubscriptionHistory, fetchSubscriptionStatus } from '../../lib/physio/settingsApi';
import { SubscriptionLockedPage } from './SubscriptionLockedPage';

export function PhysioSubscriptionPage() {
    const query = useQuery({
        queryKey: ['physio', 'subscription'],
        queryFn: fetchSubscriptionStatus,
    });

    if (query.isLoading) {
        return <Loading label="Loading subscription…" />;
    }

    if (query.error) {
        const message =
            query.error instanceof ApiError ? query.error.message : 'Failed to load subscription';

        return (
            <Alert tone="danger" title="Could not load subscription">
                {message}
            </Alert>
        );
    }

    const status = query.data;

    if (!status?.active) {
        return <SubscriptionLockedPage />;
    }

    return <ActiveSubscriptionSummary status={status} />;
}

function ActiveSubscriptionSummary({
    status,
}: {
    status: {
        subscription_ends_at: string | null;
        days_remaining: number | null;
        manage_url: string;
    };
}) {
    const { logout } = useAuth();
    const [page, setPage] = useState(1);
    const historyQuery = useQuery({
        queryKey: ['physio', 'subscription', 'history', page],
        queryFn: () => fetchSubscriptionHistory(page),
    });

    return (
        <div className="space-y-6">
            <PageHeader title="Subscription" description="Plan status and billing history for your practice." />
            <div className="space-y-3 rounded-tl-lg border border-tl-border bg-tl-surface p-4">
                <Alert tone="success" title="Active">
                    Your subscription is active
                    {status.days_remaining != null
                        ? ` · ${status.days_remaining} day${status.days_remaining === 1 ? '' : 's'} remaining`
                        : ''}
                    {status.subscription_ends_at
                        ? ` (ends ${new Date(status.subscription_ends_at).toLocaleDateString()})`
                        : ''}
                    .
                </Alert>
                <div className="flex flex-wrap gap-3">
                    <a
                        href={status.manage_url}
                        className="inline-flex items-center justify-center rounded-tl-md bg-tl-accent px-3.5 py-2 text-sm font-medium text-white hover:opacity-90"
                    >
                        Manage subscription
                    </a>
                    <button
                        type="button"
                        className="inline-flex items-center justify-center rounded-tl-md bg-tl-surface px-3.5 py-2 text-sm font-medium text-tl-text ring-1 ring-tl-border hover:bg-tl-bg"
                        onClick={() => {
                            void logout().then(() => {
                                window.location.assign('/app/login');
                            });
                        }}
                    >
                        Sign out
                    </button>
                </div>
            </div>

            <section className="space-y-3 rounded-tl-lg border border-tl-border bg-tl-surface p-4">
                <h2 className="text-sm font-semibold text-tl-text">Billing history</h2>
                {historyQuery.isLoading ? <Loading label="Loading history…" /> : null}
                {historyQuery.error instanceof ApiError ? (
                    <Alert tone="danger" title="Could not load history">
                        {historyQuery.error.message}
                    </Alert>
                ) : null}
                <ul className="divide-y divide-tl-border text-sm">
                    {(historyQuery.data?.data ?? []).map((row, index) => {
                        const record = row as Record<string, unknown>;
                        const key = String(record.id ?? index);
                        const title = String(record.label ?? record.plan_name ?? record.type ?? 'Billing event');
                        const when = record.created_at
                            ? new Date(String(record.created_at)).toLocaleDateString()
                            : '—';
                        const amount = record.amount != null ? String(record.amount) : null;

                        return (
                            <li key={key} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div>
                                    <p className="font-medium text-tl-text">{title}</p>
                                    <p className="text-xs text-tl-muted">{when}</p>
                                </div>
                                {amount ? <span className="font-medium text-tl-text">{amount}</span> : null}
                            </li>
                        );
                    })}
                </ul>
                {(historyQuery.data?.data ?? []).length === 0 && !historyQuery.isLoading ? (
                    <p className="text-sm text-tl-muted">No billing history yet.</p>
                ) : null}
                {historyQuery.data && historyQuery.data.meta.last_page > 1 ? (
                    <div className="flex gap-2">
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={page <= 1}
                            onClick={() => setPage((current) => Math.max(1, current - 1))}
                        >
                            Previous
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={page >= historyQuery.data.meta.last_page}
                            onClick={() => setPage((current) => current + 1)}
                        >
                            Next
                        </Button>
                    </div>
                ) : null}
            </section>
        </div>
    );
}
