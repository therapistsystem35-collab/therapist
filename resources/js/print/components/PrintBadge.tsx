import type { ReactNode } from 'react';

export type PrintBadgeTone = 'neutral' | 'success' | 'warning' | 'danger' | 'primary';

const TONE: Record<PrintBadgeTone, string> = {
  neutral: 'border-border text-muted-foreground',
  success: 'border-success text-success',
  warning: 'border-warning text-warning',
  danger: 'border-destructive text-destructive',
  primary: 'border-primary text-primary',
};

/** A status word in a report (outlined, so it survives black-and-white printing). */
export function PrintBadge({ tone = 'neutral', children }: { tone?: PrintBadgeTone; children?: ReactNode }) {
  return <span className={`inline-block rounded-sm border px-1.5 text-print-meta font-semibold ${TONE[tone]}`}>{children}</span>;
}
