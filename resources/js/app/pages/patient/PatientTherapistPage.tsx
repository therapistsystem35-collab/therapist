import { useQuery } from '@tanstack/react-query';
import { Link, useParams } from 'react-router-dom';
import { Alert, Badge, EmptyState, Loading, PageHeader } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { fetchPortalTherapist } from '../../lib/patient/portalApi';

export function PatientTherapistPage() {
    const { patientId = '' } = useParams();

    const query = useQuery({
        queryKey: ['patient', 'relationships', patientId],
        enabled: patientId !== '',
        queryFn: () => fetchPortalTherapist(patientId),
    });

    const data = query.data;
    const errorMessage =
        query.error instanceof ApiError
            ? query.error.message
            : query.error
              ? 'Failed to load therapist'
              : undefined;

    const activeCases = (data?.cases ?? []).filter((row) => row.status === 'active');
    const pastCases = (data?.cases ?? []).filter((row) => row.status !== 'active');

    return (
        <div className="space-y-4">
            <PageHeader
                title={data?.therapist.name ?? 'Therapist'}
                description={data?.therapist.type ?? 'Your care team'}
                actions={
                    <Link
                        to="/patient"
                        className="inline-flex items-center justify-center rounded-tl-md bg-tl-surface px-3.5 py-2 text-sm font-medium text-tl-text ring-1 ring-tl-border hover:bg-tl-surface-alt"
                    >
                        Back home
                    </Link>
                }
            />

            {errorMessage ? (
                <Alert tone="danger" title="Could not load therapist">
                    {errorMessage}
                </Alert>
            ) : null}

            {query.isLoading ? <Loading label="Loading therapist…" /> : null}

            {data ? (
                <>
                    <div className="flex flex-wrap gap-2">
                        <Badge tone={data.has_active_case ? 'success' : 'neutral'}>
                            {data.has_active_case ? 'Active' : 'Inactive'}
                        </Badge>
                        <Badge tone="info">Access approved</Badge>
                    </div>

                    {(data.therapist.phone || data.therapist.email) && (
                        <details className="rounded-tl-lg border border-tl-border bg-tl-surface p-4">
                            <summary className="cursor-pointer font-medium text-tl-text">
                                Contact therapist
                            </summary>
                            <div className="mt-3 space-y-2 text-sm">
                                {data.therapist.phone ? (
                                    <a
                                        className="block text-tl-accent hover:underline"
                                        href={`tel:${data.therapist.phone}`}
                                    >
                                        Call {data.therapist.phone_display ?? data.therapist.phone}
                                    </a>
                                ) : null}
                                {data.therapist.email ? (
                                    <a
                                        className="block text-tl-accent hover:underline"
                                        href={`mailto:${data.therapist.email}`}
                                    >
                                        Email {data.therapist.email}
                                    </a>
                                ) : null}
                            </div>
                        </details>
                    )}

                    <CaseGroup title="Active treatment" cases={activeCases} empty="No active cases." />
                    <CaseGroup title="Past treatment" cases={pastCases} empty="No past cases." />
                </>
            ) : null}
        </div>
    );
}

function CaseGroup({
    title,
    cases,
    empty,
}: {
    title: string;
    cases: Array<{
        id: string;
        title: string;
        status: string;
        injury_date: string | null;
        end_date: string | null;
        session_count: number;
        latest_session_date: string | null;
    }>;
    empty: string;
}) {
    if (cases.length === 0) {
        return (
            <section className="space-y-2">
                <h2 className="text-base font-semibold text-tl-text">{title}</h2>
                <EmptyState title={empty} />
            </section>
        );
    }

    return (
        <section className="space-y-2">
            <h2 className="text-base font-semibold text-tl-text">
                {title} <span className="text-tl-muted">({cases.length})</span>
            </h2>
            <ul className="divide-y divide-tl-border overflow-hidden rounded-tl-lg border border-tl-border bg-tl-surface">
                {cases.map((row) => (
                    <li
                        key={row.id}
                        className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                    >
                        <div>
                            <p className="font-medium text-tl-text">{row.title}</p>
                            <p className="text-sm text-tl-muted">
                                {row.status === 'active'
                                    ? `Since ${row.injury_date ?? '—'}`
                                    : `Closed ${row.end_date ?? '—'}`}
                                {` · ${row.session_count} session${row.session_count === 1 ? '' : 's'}`}
                            </p>
                        </div>
                        <Link
                            to={`/patient/cases/${row.id}`}
                            className="text-sm font-medium text-tl-accent hover:underline"
                        >
                            View case
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}
