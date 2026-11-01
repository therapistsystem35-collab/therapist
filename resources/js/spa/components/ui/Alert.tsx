import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '../../lib/cn';

export type AlertTone = 'error' | 'warning' | 'info';

const TONE: Record<AlertTone, string> = {
  error: 'tm-error tm-error--banner',
  warning: 'tm-hint tm-hint--warning',
  info: 'tm-hint tm-hint--section',
};

/** Alert — the banner and hint treatments already in form-modal.css. */
export function Alert({ tone = 'info', className, children, ...rest }: HTMLAttributes<HTMLParagraphElement> & { tone?: AlertTone; children?: ReactNode }) {
  return (
    <p role="alert" className={cn(TONE[tone], className)} {...rest}>
      {children}
    </p>
  );
}
