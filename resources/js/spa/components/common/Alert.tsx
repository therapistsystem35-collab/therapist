import type { ReactNode } from 'react';

export type AlertTone = 'neutral' | 'success' | 'warning' | 'danger';

const TONE: Record<AlertTone, string> = {
  neutral: 'border-border text-foreground',
  success: 'border-success text-foreground',
  warning: 'border-warning text-foreground',
  danger: 'border-danger text-danger',
};

/** Notice. Tone, title, and the message. */
export function Alert({ tone = 'neutral', title, children }: { tone?: AlertTone; title?: ReactNode; children?: ReactNode }) {
  return (
    <p role="alert" className={`rounded-control border bg-surface px-3 py-2 text-control ${TONE[tone]}`}>
      {title !== undefined && title !== null && title !== '' && <strong>{title} </strong>}
      {children}
    </p>
  );
}
