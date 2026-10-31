import { useQuery } from '@tanstack/react-query';
import { Alert, Loading, PageHeader } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { useAuth } from '../../lib/auth/AuthContext';
import { fetchSubscriptionStatus } from '../../lib/physio/settingsApi';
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

    return (
        <div>
            <PageHeader
                title="Subscription"
                description="Plan status for your practice. Billing changes stay in the legacy panel for now."
            />
            <div className="space-y-3 rounded-lg border border-zinc-200 bg-white p-4">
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
                        className="inline-flex items-center justify-center rounded-md bg-sky-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-sky-700"
                    >
                        Manage subscription
                    </a>
                    <button
                        type="button"
                        className="inline-flex items-center justify-center rounded-md bg-white px-3.5 py-2 text-sm font-medium text-zinc-800 ring-1 ring-zinc-300 hover:bg-zinc-50"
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
        </div>
    );
}
