import type { ReactNode } from 'react';

export type AlertTone = 'neutral' | 'success' | 'warning' | 'danger';

const TONE: Record<AlertTone, string> = {
  neutral: 'tm-hint tm-hint--section',
  success: 'tm-hint tm-hint--section',
  warning: 'tm-hint tm-hint--warning',
  danger: 'tm-error tm-error--banner',
};

/** Notice. Tone, title, and the message. */
export function Alert({ tone = 'neutral', title, children }: { tone?: AlertTone; title?: ReactNode; children?: ReactNode }) {
  return (
    <p role="alert" className={TONE[tone]}>
      {title !== undefined && title !== null && title !== '' && <strong>{title} </strong>}
      {children}
    </p>
  );
}
