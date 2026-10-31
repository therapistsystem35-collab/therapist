import { useQuery } from '@tanstack/react-query';
import { useMemo, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { CreateCaseModal } from '../../components/physio/CreateCaseModal';
import { Alert, Badge, Button, EmptyState, Loading, PageHeader } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { fetchPatient, fetchPatientCases } from '../../lib/physio/casesApi';

export function PatientCasesPage() {
    const { patientId = '' } = useParams();
    const [createOpen, setCreateOpen] = useState(false);

    const patientQuery = useQuery({
        queryKey: ['physio', 'patient', patientId],
        enabled: patientId !== '',
        queryFn: () => fetchPatient(patientId),
    });

    const casesQuery = useQuery({
        queryKey: ['physio', 'cases', patientId],
        enabled: patientId !== '',
        queryFn: () => fetchPatientCases(patientId),
    });

    const rows = casesQuery.data ?? [];
    const patient = patientQuery.data;

    const errorMessage = useMemo(() => {
        const err = patientQuery.error ?? casesQuery.error;
        if (!err) {
            return undefined;
        }

        return err instanceof ApiError ? err.message : 'Failed to load cases';
    }, [patientQuery.error, casesQuery.error]);

    return (
        <div className="space-y-4">
            <PageHeader
                title={patient ? `${patient.name} — Cases` : 'Cases'}
                description="Open a case for sessions, notes, documents, payments, templates, and exercises."
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Link
                            to={`/physio/patients/${patientId}/appointments`}
                            className="inline-flex items-center justify-center rounded-md bg-white px-3.5 py-2 text-sm font-medium text-zinc-800 ring-1 ring-zinc-300 hover:bg-zinc-50"
                        >
                            Appointments
                        </Link>
                        <Link
                            to={`/physio/patients/${patientId}/medical-history`}
                            className="inline-flex items-center justify-center rounded-md bg-white px-3.5 py-2 text-sm font-medium text-zinc-800 ring-1 ring-zinc-300 hover:bg-zinc-50"
                        >
                            Medical history
                        </Link>
                        <Button type="button" onClick={() => setCreateOpen(true)}>
                            Open case
                        </Button>
                    </div>
                }
            />

            {errorMessage ? (
                <Alert tone="danger" title="Could not load cases">
                    {errorMessage}
                </Alert>
            ) : null}

            {patientQuery.isLoading || casesQuery.isLoading ? (
                <Loading label="Loading cases…" />
            ) : null}

            {!casesQuery.isLoading && rows.length === 0 ? (
                <EmptyState
                    title="No cases yet"
                    description="Open the first case for this patient."
                    action={
                        <Button type="button" onClick={() => setCreateOpen(true)}>
                            Open case
                        </Button>
                    }
                />
            ) : null}

            {rows.length > 0 ? (
                <ul className="divide-y divide-zinc-200 overflow-hidden rounded-lg border border-zinc-200 bg-white">
                    {rows.map((row) => (
                        <li key={row.id}>
                            <Link
                                to={`/physio/patients/${patientId}/cases/${row.id}`}
                                className="flex flex-col gap-1 px-4 py-3 hover:bg-zinc-50 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <div>
                                    <p className="text-sm font-medium text-zinc-900">{row.title}</p>
                                    <p className="text-xs text-zinc-500">
                                        {[row.body_area, row.injury_date, row.injury_type]
                                            .filter(Boolean)
                                            .join(' · ') || '—'}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Badge tone={row.status === 'active' ? 'success' : 'neutral'}>
                                        {row.status}
                                    </Badge>
                                    {row.severity ? <Badge tone="warning">{row.severity}</Badge> : null}
                                </div>
                            </Link>
                        </li>
                    ))}
                </ul>
            ) : null}

            <CreateCaseModal
                open={createOpen}
                patientId={patientId}
                onClose={() => setCreateOpen(false)}
            />
        </div>
    );
}
