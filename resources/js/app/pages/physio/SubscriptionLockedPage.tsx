import { Alert, PageHeader } from '../../components/ui';
import { useAuth } from '../../lib/auth/AuthContext';

export function SubscriptionLockedPage() {
    const { logout } = useAuth();

    return (
        <div>
            <PageHeader
                title="Subscription required"
                description="Renew to restore full Physio access."
            />
            <Alert tone="warning" title="Access paused">
                Your subscription has expired past the grace window. Choose a plan in the legacy
                panel for now — React billing lands in a later batch.
            </Alert>
            <div className="mt-4 flex flex-wrap gap-3">
                <a
                    href="/physio-dashboard/subscription"
                    className="inline-flex items-center justify-center rounded-md bg-sky-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-sky-700"
                >
                    Open subscription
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
    );
}
