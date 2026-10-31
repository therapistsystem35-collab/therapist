import type { ReactNode } from 'react';

type AlertTone = 'info' | 'success' | 'warning' | 'danger';

type AlertProps = {
    tone?: AlertTone;
    title?: string;
    children: ReactNode;
};

const tones: Record<AlertTone, string> = {
    info: 'border-tl-info-border bg-tl-info-bg text-tl-info-text',
    success: 'border-tl-success-border bg-tl-success-bg text-tl-success-text',
    warning: 'border-tl-warning-border bg-tl-warning-bg text-tl-warning-text',
    danger: 'border-tl-error-border bg-tl-error-bg text-tl-error-text',
};

export function Alert({ tone = 'info', title, children }: AlertProps) {
    return (
        <div className={`rounded-tl-md border px-3 py-2 text-sm ${tones[tone]}`} role="status">
            {title ? <p className="font-medium">{title}</p> : null}
            <div className={title ? 'mt-1' : undefined}>{children}</div>
        </div>
    );
}
