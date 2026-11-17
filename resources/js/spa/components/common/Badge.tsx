import type { ReactNode } from 'react';
import { Badge as UiBadge } from '@/components/ui/badge';
import { cn } from '@/lib/cn';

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

/**
 * `appearance="record"`: the physio record pages' "● Active" / "● Inactive" pill (Filament .pp-badge-active /
 * .pp-badge-inactive): 11px semibold, no border, a 6px dot in its own color. Only `success` and `neutral` have it;
 * other tones keep the soft look.
 */
const RECORD = {
  success: { pill: 'bg-success-pill text-success-pill-foreground', dot: 'bg-success-dot' },
  neutral: { pill: 'bg-muted text-muted-foreground dark:bg-primary-soft dark:text-primary-ink', dot: 'bg-faint-foreground' },
} as const;

const RECORD_SHAPE = 'gap-[5px] border-0 px-2.5 py-[3px] text-[11px] font-semibold';

export function Badge({
  tone = 'neutral',
  dot = false,
  appearance = 'soft',
  children,
}: {
  tone?: BadgeTone;
  /** A small decorative currentColor dot before the label. */
  dot?: boolean;
  /** `record` is the record pages' status pill, dot included (success and neutral only). Default `soft`. */
  appearance?: 'soft' | 'record';
  children?: ReactNode;
}) {
  const record = appearance === 'record' && (tone === 'success' || tone === 'neutral') ? RECORD[tone] : null;

  if (record !== null) {
    return (
      <UiBadge variant="ghost" data-appearance="record" className={cn(RECORD_SHAPE, record.pill)}>
        <span data-slot="badge-dot" aria-hidden="true" className={cn('size-1.5 shrink-0 rounded-full', record.dot)} />
        {children}
      </UiBadge>
    );
  }

  return (
    <UiBadge variant={VARIANT[tone]}>
      {dot && <span data-slot="badge-dot" aria-hidden="true" className="size-1.5 shrink-0 rounded-full bg-current" />}
      {children}
    </UiBadge>
  );
}
