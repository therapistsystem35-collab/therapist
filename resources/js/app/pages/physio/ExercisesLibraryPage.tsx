import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { Alert, Badge, Button, Loading, PageHeader } from '../../components/ui';
import { ApiError } from '../../lib/api/errors';
import { fetchExercises, pinExercise, unpinExercise } from '../../lib/physio/libraryApi';

export function ExercisesLibraryPage() {
    const queryClient = useQueryClient();
    const [page, setPage] = useState(1);
    const query = useQuery({
        queryKey: ['physio', 'exercises', page],
        queryFn: () => fetchExercises(page),
    });

    const pinMutation = useMutation({
        mutationFn: async ({ id, pinned }: { id: string; pinned: boolean }) => {
            if (pinned) {
                await unpinExercise(id);
            } else {
                await pinExercise(id);
            }
        },
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: ['physio', 'exercises'] }),
    });

    const rows = query.data?.data ?? [];

    return (
        <div className="space-y-4">
            <PageHeader title="Exercises" description="Library grid with pin controls." />
            {query.isLoading ? <Loading label="Loading exercises…" /> : null}
            {query.error instanceof ApiError ? (
                <Alert tone="danger" title="Could not load exercises">
                    {query.error.message}
                </Alert>
            ) : null}
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {rows.map((row) => {
                    const id = String(row.id);
                    const title = String(row.name ?? row.title ?? 'Exercise');
                    const pinned = Boolean(row.is_pinned);

                    return (
                        <article
                            key={id}
                            className="rounded-tl-lg border border-tl-border bg-tl-surface p-4"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <h2 className="font-medium text-tl-text">{title}</h2>
                                {pinned ? <Badge tone="info">Pinned</Badge> : null}
                            </div>
                            <div className="mt-3">
                                <Button
                                    type="button"
                                    variant="secondary"
                                    className="!px-2 !py-1 text-xs"
                                    busy={pinMutation.isPending}
                                    onClick={() => pinMutation.mutate({ id, pinned })}
                                >
                                    {pinned ? 'Unpin' : 'Pin'}
                                </Button>
                            </div>
                        </article>
                    );
                })}
            </div>
            <div className="flex gap-2">
                <Button
                    type="button"
                    variant="secondary"
                    disabled={page <= 1}
                    onClick={() => setPage((current) => Math.max(1, current - 1))}
                >
                    Previous
                </Button>
                <Button type="button" variant="secondary" onClick={() => setPage((current) => current + 1)}>
                    Next
                </Button>
            </div>
        </div>
    );
}
