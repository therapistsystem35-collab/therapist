import type { ReactNode } from 'react';

/** Status pill. Tone is the only color choice. */
export type BadgeTone = 'neutral' | 'success' | 'warning' | 'danger';

const TONE: Record<BadgeTone, string> = {
  neutral: 'bg-[color-mix(in_srgb,var(--muted-foreground)_16%,var(--background))] text-muted-foreground',
  success: 'bg-[color-mix(in_srgb,var(--success)_16%,var(--background))] text-success',
  warning: 'bg-[color-mix(in_srgb,var(--warning)_16%,var(--background))] text-warning',
  danger: 'bg-[color-mix(in_srgb,var(--destructive)_16%,var(--background))] text-danger',
};

export function Badge({ tone = 'neutral', children }: { tone?: BadgeTone; children?: ReactNode }) {
  return <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-label font-medium ${TONE[tone]}`}>{children}</span>;
}
