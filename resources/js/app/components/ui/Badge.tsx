import type { ReactNode } from 'react';

type BadgeTone = 'neutral' | 'success' | 'warning' | 'danger' | 'info';

type BadgeProps = {
    tone?: BadgeTone;
    children: ReactNode;
};

const tones: Record<BadgeTone, string> = {
    neutral: 'bg-zinc-100 text-zinc-700',
    success: 'bg-green-100 text-green-800',
    warning: 'bg-amber-100 text-amber-900',
    danger: 'bg-red-100 text-red-800',
    info: 'bg-sky-100 text-sky-900',
};

export function Badge({ tone = 'neutral', children }: BadgeProps) {
    return (
        <span className={`inline-flex items-center rounded-md px-2 py-0.5 text-xs font-medium ${tones[tone]}`}>
            {children}
        </span>
    );
}
