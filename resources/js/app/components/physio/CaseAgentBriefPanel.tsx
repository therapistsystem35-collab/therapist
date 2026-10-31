import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Alert, Badge, Button } from '../ui';
import { ApiError } from '../../lib/api/errors';
import { fetchCaseAgentBrief, queueCaseAgentBrief } from '../../lib/physio/libraryApi';

export function CaseAgentBriefPanel({
    patientId,
    caseId,
}: {
    patientId: string;
    caseId: string;
}) {
    const queryClient = useQueryClient();
    const query = useQuery({
        queryKey: ['physio', 'case-agent-brief', patientId, caseId],
        queryFn: () => fetchCaseAgentBrief(patientId, caseId),
        refetchInterval: (state) =>
            state.state.data?.status === 'pending' || state.state.data?.status === 'queued' ? 4000 : false,
    });

    const mutation = useMutation({
        mutationFn: () => queueCaseAgentBrief(patientId, caseId),
        onSuccess: () =>
            void queryClient.invalidateQueries({
                queryKey: ['physio', 'case-agent-brief', patientId, caseId],
            }),
    });

    return (
        <section className="space-y-3 rounded-tl-lg border border-tl-border bg-tl-surface p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-sm font-semibold text-tl-text">AI case brief</h2>
                {query.data ? <Badge tone="info">{query.data.status}</Badge> : null}
            </div>
            {query.error instanceof ApiError ? (
                <Alert tone="danger" title="Could not load brief">
                    {query.error.message}
                </Alert>
            ) : null}
            {mutation.error instanceof ApiError ? (
                <Alert tone="danger" title="Could not queue brief">
                    {mutation.error.message}
                </Alert>
            ) : null}
            <p className="text-sm text-tl-muted">
                {query.data
                    ? `Last update ${query.data.updated_at ? new Date(query.data.updated_at).toLocaleString() : '—'}`
                    : 'No brief generated yet.'}
            </p>
            <Button type="button" busy={mutation.isPending} busyLabel="Queueing…" onClick={() => mutation.mutate()}>
                Queue brief
            </Button>
        </section>
    );
}
