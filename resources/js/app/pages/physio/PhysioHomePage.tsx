import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { HomeQueryState } from '../../components/home/HomeQueryState';
import { StatGrid } from '../../components/home/StatGrid';
import { PageHeader, StatCard } from '../../components/ui';
import { useAuth } from '../../lib/auth/AuthContext';
import { fetchPhysioHome } from '../../lib/physio/homeApi';
import { ctasForRole } from '../../lib/routing';

export function PhysioHomePage() {
    const { user } = useAuth();
    const query = useQuery({
        queryKey: ['physio', 'home'],
        queryFn: fetchPhysioHome,
    });
    const ctas = ctasForRole(user?.role);
    const data = query.data;

    return (
        <HomeQueryState isLoading={query.isLoading} error={query.error}>
            {data ? (
                <div>
                    <PageHeader
                        title="Physio home"
                        description="Today’s clinical snapshot."
                        actions={
                            ctas[0] ? (
                                <Link
                                    to={ctas[0].to}
                                    className="inline-flex items-center justify-center rounded-md bg-sky-600 px-3.5 py-2 text-sm font-medium text-white hover:bg-sky-700"
                                >
                                    {ctas[0].label}
                                </Link>
                            ) : undefined
                        }
                    />

                    <StatGrid>
                        <StatCard label="Open cases" value={data.open_cases} />
                        <StatCard label="Appointments today" value={data.appointments.today} />
                        <StatCard label="Rest of week" value={data.appointments.remaining_week} />
                        <StatCard label="Missed this week" value={data.appointments.missed_week} />
                    </StatGrid>
                </div>
            ) : null}
        </HomeQueryState>
    );
}
