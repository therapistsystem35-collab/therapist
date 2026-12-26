import type { ReactNode } from 'react';
import { Badge as UiBadge } from '@/components/ui/badge';
import { cn } from '@/lib/cn';

export type StatePillTone = 'success' | 'warning' | 'danger' | 'neutral';

/** Soft fills from the status palette (Filament .pp-portal-badge--active / --pending / --inactive, .pp-reports-access-badge--declined). */
const TONE: Record<StatePillTone, string> = {
  success: 'bg-success/10 text-success-soft-foreground',
  warning: 'bg-warning/10 text-warning-soft-foreground',
  danger: 'bg-destructive/10 text-destructive-soft-foreground',
  neutral: 'bg-muted text-muted-foreground',
};

/**
 * A small read-only state pill with a dot (Filament .pp-portal-badge on the physio Subjective Info header, e.g.
 * "● Files access: Accepted"): 11px semibold, .02em tracking, 2px 8px, no border, a 6px dot in the text color.
 * `dot={false}` leaves the dot out ("Portal not activated" has none).
 */
export function StatePill({ tone = 'neutral', dot = true, title, children }: { tone?: StatePillTone; dot?: boolean; /** A tooltip. */ title?: string; children: ReactNode }) {
  return (
    <UiBadge variant="ghost" title={title} data-tone={tone} className={cn('gap-[5px] border-0 px-2 py-0.5 text-[11px] font-semibold tracking-[0.02em]', TONE[tone])}>
      {dot ? <span data-slot="badge-dot" aria-hidden="true" className="size-1.5 shrink-0 rounded-full bg-current" /> : null}
      {children}
    </UiBadge>
  );
}
