import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { HomeQueryState } from '../../components/home/HomeQueryState';
import { Alert, Badge, Button, EmptyState, PageHeader } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import {
    approveReportsAccess,
    declineReportsAccess,
    dismissCareTeamNotice,
    fetchPatientPortalHome,
    type PortalRelationship,
} from '../../lib/patient/portalApi';

export function PatientHomePage() {
    const queryClient = useQueryClient();
    const query = useQuery({
        queryKey: ['patient', 'home'],
        queryFn: fetchPatientPortalHome,
    });
    const data = query.data;

    const invalidate = async (): Promise<void> => {
        await queryClient.invalidateQueries({ queryKey: ['patient', 'home'] });
    };

    const approveMutation = useMutation({
        mutationFn: approveReportsAccess,
        onSuccess: invalidate,
    });
    const declineMutation = useMutation({
        mutationFn: declineReportsAccess,
        onSuccess: invalidate,
    });
    const dismissMutation = useMutation({
        mutationFn: dismissCareTeamNotice,
        onSuccess: invalidate,
    });

    const actionError =
        approveMutation.error ?? declineMutation.error ?? dismissMutation.error;
    const actionMessage =
        actionError instanceof ApiError
            ? actionError.message
            : actionError
              ? 'Could not update access'
              : undefined;

    return (
        <HomeQueryState
            isLoading={query.isLoading}
            error={query.error}
            loadingLabel="Loading your care…"
            errorTitle="Could not load home"
        >
            {data ? (
                <div className="space-y-6">
                    <PageHeader
                        title={`Hello, ${data.user.name}`}
                        description="Follow your care, review sessions, and find your exercises."
                    />

                    {data.guardian.viewing_as_guardian && data.guardian.ward_first_name ? (
                        <Alert tone="info" title="Guardian view">
                            Viewing {data.guardian.ward_first_name}&apos;s account.
                        </Alert>
                    ) : null}

                    {actionMessage ? (
                        <Alert tone="danger" title="Access update failed">
                            {actionMessage}
                        </Alert>
                    ) : null}

                    {data.care_team_notices.length > 0 ? (
                        <div className="space-y-2">
                            {data.care_team_notices.map((notice) => (
                                <article
                                    key={notice.patient_id}
                                    className="flex flex-wrap items-start justify-between gap-3 rounded-tl-lg border border-tl-border bg-tl-surface p-4 shadow-tl-sm"
                                >
                                    <div>
                                        <p className="font-medium text-tl-text">{notice.title}</p>
                                        <p className="mt-1 text-sm text-tl-muted">{notice.message}</p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        busy={dismissMutation.isPending}
                                        onClick={() => dismissMutation.mutate(notice.patient_id)}
                                    >
                                        Got it
                                    </Button>
                                </article>
                            ))}
                        </div>
                    ) : null}

                    <div
                        className="grid gap-3 sm:grid-cols-3"
                        role="group"
                        aria-label="Care team summary"
                    >
                        <StatCard value={data.stats.therapists} label="Therapists" />
                        <StatCard value={data.stats.active_care} label="With active care" />
                        <StatCard value={data.stats.files} label="Files" />
                    </div>

                    {data.pending_access.length > 0 ? (
                        <section className="space-y-3">
                            <h2 className="text-base font-semibold text-tl-text">
                                Reports access requests
                            </h2>
                            <ul className="space-y-3">
                                {data.pending_access.map((row) => (
                                    <li
                                        key={row.id}
                                        className="rounded-tl-lg border border-tl-warning-border bg-tl-warning-bg p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                            <div>
                                                <p className="font-medium text-tl-text">
                                                    {row.therapist.name}
                                                </p>
                                                <p className="text-sm text-tl-muted">
                                                    {row.therapist.type ?? 'Therapist'}
                                                    {row.pending_countdown
                                                        ? ` · ${row.pending_countdown}`
                                                        : ''}
                                                </p>
                                            </div>
                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    type="button"
                                                    busy={approveMutation.isPending}
                                                    onClick={() => approveMutation.mutate(row.id)}
                                                >
                                                    Approve
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="secondary"
                                                    busy={declineMutation.isPending}
                                                    onClick={() => declineMutation.mutate(row.id)}
                                                >
                                                    Decline
                                                </Button>
                                            </div>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ) : null}

                    <section className="space-y-3">
                        <h2 className="text-base font-semibold text-tl-text">Your treatment</h2>
                        {data.relationships.filter((row) => row.reports_access_status === 'approved')
                            .length === 0 ? (
                            <EmptyState
                                title="No approved therapists yet"
                                description="When a therapist requests reports access, you can approve it here."
                            />
                        ) : (
                            <ul className="divide-y divide-tl-border overflow-hidden rounded-tl-lg border border-tl-border bg-tl-surface">
                                {data.relationships
                                    .filter((row) => row.reports_access_status === 'approved')
                                    .map((row) => (
                                        <RelationshipRow key={row.id} row={row} />
                                    ))}
                            </ul>
                        )}
                    </section>
                </div>
            ) : null}
        </HomeQueryState>
    );
}

function StatCard({ value, label }: { value: number; label: string }) {
    return (
        <div className="rounded-tl-lg border border-tl-border bg-tl-surface p-4 shadow-tl-sm">
            <p className="text-2xl font-semibold text-tl-text">{value}</p>
            <p className="text-sm text-tl-muted">{label}</p>
        </div>
    );
}

function RelationshipRow({ row }: { row: PortalRelationship }) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <div>
                <p className="font-medium text-tl-text">{row.therapist.name}</p>
                <p className="text-sm text-tl-muted">
                    {row.therapist.type ?? 'Therapist'}
                    {row.injury_count > 0 ? ` · ${row.injury_count} case${row.injury_count === 1 ? '' : 's'}` : ''}
                </p>
            </div>
            <div className="flex items-center gap-2">
                <Badge tone={row.is_active_care ? 'success' : 'neutral'}>
                    {row.is_active_care ? 'Active care' : 'Inactive'}
                </Badge>
                <Link
                    to={`/patient/therapists/${row.id}`}
                    className="text-sm font-medium text-tl-accent hover:underline"
                >
                    Open
                </Link>
            </div>
        </li>
    );
}
