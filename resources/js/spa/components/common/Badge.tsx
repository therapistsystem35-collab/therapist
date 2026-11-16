import type { ReactNode } from 'react';
import { Badge as UiBadge } from '@/components/ui/badge';

/**
 * Status pill, on shadcn's Badge. Tone is the only color choice.
 * Every tone is soft (tinted background, colored text), like `secondary`: a status never looks like a primary button.
 * `outline` is the quietest: a border and muted text on no fill (a state that is not yet live, like "Not activated").
 */
export type BadgeTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger' | 'info' | 'outline';

const VARIANT = {
  neutral: 'secondary',
  primary: 'primary',
  success: 'success',
  warning: 'warning',
  danger: 'destructive',
  info: 'info',
  outline: 'outline',
} as const satisfies Record<BadgeTone, string>;

export function Badge({ tone = 'neutral', dot = false, children }: { tone?: BadgeTone; /** A small decorative currentColor dot before the label. */ dot?: boolean; children?: ReactNode }) {
  return (
    <UiBadge variant={VARIANT[tone]}>
      {dot && <span data-slot="badge-dot" aria-hidden="true" className="size-1.5 shrink-0 rounded-full bg-current" />}
      {children}
    </UiBadge>
  );
}
