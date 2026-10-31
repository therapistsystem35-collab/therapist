import type { ReactNode } from 'react';
import { EmptyState, Loading } from '../ui';

type DataTableShellProps = {
    loading: boolean;
    fetching: boolean;
    error?: string;
    empty: boolean;
    filtered: boolean;
    emptyTitle: string;
    emptyFilteredTitle: string;
    emptyDescription: string;
    emptyFilteredDescription: string;
    loadingLabel?: string;
    children: ReactNode;
};

export function DataTableShell({
    loading,
    fetching,
    error,
    empty,
    filtered,
    emptyTitle,
    emptyFilteredTitle,
    emptyDescription,
    emptyFilteredDescription,
    loadingLabel = 'Loading…',
    children,
}: DataTableShellProps) {
    if (error) {
        return <EmptyState title="Could not load data" description={error} />;
    }

    if (loading) {
        return (
            <div className="relative min-h-[12rem] rounded-lg border border-zinc-200 bg-white">
                <Loading show variant="table" label={loadingLabel} />
            </div>
        );
    }

    if (empty) {
        return (
            <EmptyState
                title={filtered ? emptyFilteredTitle : emptyTitle}
                description={filtered ? emptyFilteredDescription : emptyDescription}
                filtered={filtered}
            />
        );
    }

    return (
        <div className="relative overflow-hidden rounded-lg border border-zinc-200 bg-white">
            <Loading show={fetching} variant="table" label="Updating…" />
            {children}
        </div>
    );
}
