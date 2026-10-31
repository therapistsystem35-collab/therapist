import type { ReactNode } from 'react';

type EmptyStateProps = {
    title: string;
    description?: string;
    action?: ReactNode;
    filtered?: boolean;
};

export function EmptyState({ title, description, action, filtered = false }: EmptyStateProps) {
    return (
        <div className="flex flex-col items-center justify-center rounded-lg border border-dashed border-zinc-300 bg-white px-6 py-12 text-center">
            <h2 className="text-base font-semibold text-zinc-900">{title}</h2>
            {description ? <p className="mt-1 max-w-md text-sm text-zinc-600">{description}</p> : null}
            {!filtered && action ? <div className="mt-4">{action}</div> : null}
        </div>
    );
}
