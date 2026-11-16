import type { ReactNode } from 'react';
import { Badge as UiBadge } from '@/components/ui/badge';

/**
 * Status pill, on shadcn's Badge. Tone is the only color choice.
 * Every tone is soft (tinted background, colored text), like `secondary`: a status never looks like a primary button.
 */
export type BadgeTone = 'neutral' | 'primary' | 'success' | 'warning' | 'danger';

const VARIANT = {
  neutral: 'secondary',
  primary: 'primary',
  success: 'success',
  warning: 'warning',
  danger: 'destructive',
} as const satisfies Record<BadgeTone, string>;

export function Badge({ tone = 'neutral', children }: { tone?: BadgeTone; children?: ReactNode }) {
  return <UiBadge variant={VARIANT[tone]}>{children}</UiBadge>;
}
