import type { ReactNode } from 'react';

type AlertTone = 'info' | 'success' | 'warning' | 'danger';

type AlertProps = {
    tone?: AlertTone;
    title?: string;
    children: ReactNode;
};

const tones: Record<AlertTone, string> = {
    info: 'border-sky-200 bg-sky-50 text-sky-950',
    success: 'border-olive-200 bg-green-50 text-green-950',
    warning: 'border-amber-200 bg-amber-50 text-amber-950',
    danger: 'border-red-200 bg-red-50 text-red-950',
};

export function Alert({ tone = 'info', title, children }: AlertProps) {
    return (
        <div className={`rounded-md border px-3 py-2 text-sm ${tones[tone]}`} role="status">
            {title ? <p className="font-medium">{title}</p> : null}
            <div className={title ? 'mt-1' : undefined}>{children}</div>
        </div>
    );
}
