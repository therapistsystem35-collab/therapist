import type { ReactNode } from 'react';

export function StatGrid({ children }: { children: ReactNode }) {
    return <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{children}</div>;
}
