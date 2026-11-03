import type { ReactNode } from 'react';

/** Status pill. Tone is the only color choice. */
export type BadgeTone = 'neutral' | 'success' | 'warning' | 'danger';

const TONE: Record<BadgeTone, string> = {
  neutral: 'bg-[color-mix(in_srgb,var(--color-muted)_16%,var(--color-surface))] text-muted',
  success: 'bg-[color-mix(in_srgb,var(--color-success)_16%,var(--color-surface))] text-success',
  warning: 'bg-[color-mix(in_srgb,var(--color-warning)_16%,var(--color-surface))] text-warning',
  danger: 'bg-[color-mix(in_srgb,var(--color-danger)_16%,var(--color-surface))] text-danger',
};

export function Badge({ tone = 'neutral', children }: { tone?: BadgeTone; children?: ReactNode }) {
  return <span className={`inline-flex items-center rounded-full px-2 py-0.5 text-label font-medium ${TONE[tone]}`}>{children}</span>;
}
