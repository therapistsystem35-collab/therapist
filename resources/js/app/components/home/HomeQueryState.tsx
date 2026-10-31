import type { ReactNode } from 'react';
import { EmptyState, Loading } from '../ui';
import { ApiError } from '../../lib/api/errors';

type HomeQueryStateProps = {
    isLoading: boolean;
    error: unknown;
    children: ReactNode;
    loadingLabel?: string;
    errorTitle?: string;
};

export function HomeQueryState({
    isLoading,
    error,
    children,
    loadingLabel = 'Loading dashboard…',
    errorTitle = 'Could not load dashboard',
}: HomeQueryStateProps) {
    if (isLoading) {
        return (
            <div className="relative min-h-[12rem]">
                <Loading show variant="section" label={loadingLabel} />
            </div>
        );
    }

    if (error) {
        const message = error instanceof ApiError ? error.message : 'Request failed';

        return <EmptyState title={errorTitle} description={message} />;
    }

    return <>{children}</>;
}
