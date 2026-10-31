import { useQuery } from '@tanstack/react-query';
import { useMemo } from 'react';
import { Link, useParams } from 'react-router-dom';
import { Alert, Badge, Loading, PageHeader } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { fetchCaseOverview, fetchPatient } from '../../lib/physio/casesApi';

export function CaseOverviewPage() {
    const { patientId = '', caseId = '' } = useParams();

    const patientQuery = useQuery({
        queryKey: ['physio', 'patient', patientId],
        enabled: patientId !== '',
        queryFn: () => fetchPatient(patientId),
    });

    const caseQuery = useQuery({
        queryKey: ['physio', 'cases', patientId, caseId],
        enabled: patientId !== '' && caseId !== '',
        queryFn: () => fetchCaseOverview(patientId, caseId),
    });

    const injury = caseQuery.data;
    const patient = patientQuery.data;

    const errorMessage = useMemo(() => {
        const err = patientQuery.error ?? caseQuery.error;
        if (!err) {
            return undefined;
        }

        return err instanceof ApiError ? err.message : 'Failed to load case';
    }, [patientQuery.error, caseQuery.error]);

    return (
        <div className="space-y-4">
            <PageHeader
                title={injury?.title ?? 'Case'}
                description={
                    patient
                        ? `Overview for ${patient.name}. Sessions, notes, payments, and exercises stay Filament until later F slices.`
                        : 'Case overview.'
                }
                actions={
                    <Link
                        to={`/physio/patients/${patientId}/cases`}
                        className="inline-flex items-center justify-center rounded-md bg-white px-3.5 py-2 text-sm font-medium text-zinc-800 ring-1 ring-zinc-300 hover:bg-zinc-50"
                    >
                        All cases
                    </Link>
                }
            />

            {errorMessage ? (
                <Alert tone="danger" title="Could not load case">
                    {errorMessage}
                </Alert>
            ) : null}

            {caseQuery.isLoading ? <Loading label="Loading case…" /> : null}

            {injury ? (
                <div className="space-y-4 rounded-lg border border-zinc-200 bg-white p-4">
                    <div className="flex flex-wrap gap-2">
                        <Badge tone={injury.status === 'active' ? 'success' : 'neutral'}>
                            {injury.status}
                        </Badge>
                        {injury.severity ? <Badge tone="warning">{injury.severity}</Badge> : null}
                        {injury.body_area ? <Badge tone="neutral">{injury.body_area}</Badge> : null}
                    </div>

                    <dl className="grid gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt className="font-medium text-zinc-800">Injury date</dt>
                            <dd className="text-zinc-600">{injury.injury_date ?? '—'}</dd>
                        </div>
                        <div>
                            <dt className="font-medium text-zinc-800">Type</dt>
                            <dd className="text-zinc-600">{injury.injury_type ?? '—'}</dd>
                        </div>
                        <div>
                            <dt className="font-medium text-zinc-800">Cause</dt>
                            <dd className="text-zinc-600">{injury.cause ?? '—'}</dd>
                        </div>
                        <div>
                            <dt className="font-medium text-zinc-800">End date</dt>
                            <dd className="text-zinc-600">{injury.end_date ?? '—'}</dd>
                        </div>
                        <div className="sm:col-span-2">
                            <dt className="font-medium text-zinc-800">Diagnosis</dt>
                            <dd className="text-zinc-600 whitespace-pre-wrap">
                                {injury.diagnose ?? '—'}
                            </dd>
                        </div>
                        <div className="sm:col-span-2">
                            <dt className="font-medium text-zinc-800">Notes</dt>
                            <dd className="text-zinc-600 whitespace-pre-wrap">{injury.notes ?? '—'}</dd>
                        </div>
                    </dl>

                    <Alert tone="info" title="Session panel next">
                        Treatment notes, payments, assigned templates, and exercise logs remain in
                        Filament until F3–F5.
                    </Alert>
                </div>
            ) : null}
        </div>
    );
}
