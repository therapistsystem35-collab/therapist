import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

/**
 * A status as a colored dot and text, with no pill (the physio cases table's "● Active", Filament .pp-case-status).
 * `success` is green, `warning` amber (on hold), `neutral` grey (closed). `size="md"` is the phone card's larger dot.
 */
export type StatusDotTone = 'success' | 'warning' | 'neutral';

const TONE = {
  success: { text: 'text-success-dot-foreground', dot: 'bg-success-dot' },
  warning: { text: 'text-warning-dot-foreground', dot: 'bg-warning-dot' },
  neutral: { text: 'text-muted-foreground', dot: 'bg-faint-foreground' },
} as const satisfies Record<StatusDotTone, { text: string; dot: string }>;

export function StatusDot({ tone = 'neutral', size = 'sm', children }: { tone?: StatusDotTone; size?: 'sm' | 'md'; children?: ReactNode }) {
  return (
    <span data-slot="status-dot" data-tone={tone} className={cn('inline-flex shrink-0 items-center gap-1.5 text-xs font-medium', TONE[tone].text)}>
      <span aria-hidden="true" className={cn('inline-block shrink-0 rounded-full', size === 'md' ? 'size-2' : 'size-1.5', TONE[tone].dot)} />
      {children}
    </span>
  );
}

/** A small pulsing dot for "waiting" (connecting). The pulse stops under reduced motion. */
export function PulseDot() {
  return <span className="size-2 animate-pulse rounded-full bg-muted-foreground/50 motion-reduce:animate-none" aria-hidden="true" />;
}
