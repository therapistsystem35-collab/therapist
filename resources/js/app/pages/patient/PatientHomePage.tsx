import { useQuery } from '@tanstack/react-query';
import { HomeQueryState } from '../../components/home/HomeQueryState';
import { EmptyState, PageHeader } from '../../components/ui';
import { fetchPatientHome } from '../../lib/patient/homeApi';

export function PatientHomePage() {
    const query = useQuery({
        queryKey: ['patient', 'home'],
        queryFn: fetchPatientHome,
    });
    const data = query.data;

    return (
        <HomeQueryState
            isLoading={query.isLoading}
            error={query.error}
            loadingLabel="Loading…"
            errorTitle="Could not load home"
        >
            {data ? (
                <div>
                    <PageHeader
                        title={`Hello, ${data.user.name}`}
                        description="Patient portal shell — reports and exercises land in Batch I."
                    />
                    <EmptyState title="Coming next" description={data.message} />
                </div>
            ) : null}
        </HomeQueryState>
    );
}
