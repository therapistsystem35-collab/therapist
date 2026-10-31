import type { ReactNode } from 'react';

type BadgeTone = 'neutral' | 'success' | 'warning' | 'danger' | 'info';

type BadgeProps = {
    tone?: BadgeTone;
    children: ReactNode;
};

const tones: Record<BadgeTone, string> = {
    neutral: 'bg-tl-surface-alt text-tl-muted',
    success: 'bg-tl-success-bg text-tl-success-text',
    warning: 'bg-tl-warning-bg text-tl-warning-text',
    danger: 'bg-tl-error-bg text-tl-error-text',
    info: 'bg-tl-info-bg text-tl-info-text',
};

export function Badge({ tone = 'neutral', children }: BadgeProps) {
    return (
        <span
            className={`inline-flex items-center rounded-tl-md px-2 py-0.5 text-xs font-medium ${tones[tone]}`}
        >
            {children}
        </span>
    );
}
