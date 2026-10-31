import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { HomeQueryState } from '../../components/home/HomeQueryState';
import { StatGrid } from '../../components/home/StatGrid';
import { PageHeader, StatCard } from '../../components/ui';
import { fetchAdminHome } from '../../lib/admin/homeApi';
import { useAuth } from '../../lib/auth/AuthContext';
import { ctasForRole } from '../../lib/routing';

export function AdminHomePage() {
    const { user } = useAuth();
    const query = useQuery({
        queryKey: ['admin', 'home'],
        queryFn: fetchAdminHome,
    });
    const ctas = ctasForRole(user?.role);
    const data = query.data;

    return (
        <HomeQueryState isLoading={query.isLoading} error={query.error}>
            {data ? (
                <div>
                    <PageHeader
                        title="Admin home"
                        description="Platform snapshot — Filament remains production UI until cutover."
                        actions={
                            <>
                                {ctas.map((cta, index) => (
                                    <Link
                                        key={cta.to}
                                        to={cta.to}
                                        className={
                                            index === 0
                                                ? 'inline-flex items-center justify-center rounded-md bg-sky-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-sky-700'
                                                : 'inline-flex items-center justify-center rounded-md bg-white px-3.5 py-2 text-sm font-medium text-zinc-800 ring-1 ring-zinc-300 hover:bg-zinc-50'
                                        }
                                    >
                                        {cta.label}
                                    </Link>
                                ))}
                            </>
                        }
                    />

                    <StatGrid>
                        <StatCard
                            label="Therapists"
                            value={data.therapists.total}
                            hint={`${data.therapists.active} active`}
                        />
                        <StatCard
                            label="Patients"
                            value={data.patients.total}
                            hint={`${data.patients.active} active`}
                        />
                        <StatCard
                            label="Subscriptions"
                            value={data.subscriptions.active_count}
                            hint={`${data.subscriptions.expiring_seven_days} expiring in 7 days`}
                        />
                        <StatCard
                            label="Needs attention"
                            value={
                                data.attention.expired_subscriptions +
                                data.attention.payment_alerts +
                                data.attention.pending_activations
                            }
                            hint={`${data.attention.pending_activations} pending activations`}
                        />
                    </StatGrid>
                </div>
            ) : null}
        </HomeQueryState>
    );
}
