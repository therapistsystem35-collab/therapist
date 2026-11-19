import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

/*
 * The Session Info facts (Filament .psd-session-facts / .psd-session-fact): one row of labelled values split by 1px
 * vertical rules; under 900px they wrap three to a row with the notes on their own lines, under 640px two to a row.
 */

export function SessionFacts({ children }: { children?: ReactNode }) {
  return (
    <div role="list" className="flex w-full flex-nowrap items-start justify-between max-[900px]:flex-wrap">
      {children}
    </div>
  );
}

const FACT =
  'min-w-0 flex-1 basis-0 border-s border-border px-4 py-[0.15rem] first:border-s-0 first:ps-0 last:pe-0 max-[900px]:basis-[calc(33.333%-0.5rem)] max-sm:basis-[calc(50%-0.5rem)] max-sm:border-s-0 max-sm:border-t max-sm:border-tile max-sm:px-0 max-sm:py-2 max-sm:[&:nth-child(-n+3)]:border-t-0 max-sm:[&:nth-child(-n+3)]:pt-0';
const FACT_WIDE =
  'max-[900px]:mt-2 max-[900px]:basis-full max-[900px]:border-s-0 max-[900px]:border-t max-[900px]:border-tile max-[900px]:px-0 max-[900px]:pt-3 max-sm:mt-0 max-sm:pt-2';

/** One fact. `wide` is a text fact (feedback, notes) that takes the whole line on small screens; `action` sits beside its label (the eye). */
export function SessionFact({ label, action, wide = false, children }: { label: ReactNode; action?: ReactNode; wide?: boolean; children?: ReactNode }) {
  return (
    <div role="listitem" className={cn(FACT, wide && FACT_WIDE)}>
      <div className="mb-[0.35rem] flex items-center justify-between gap-[0.35rem]">
        <span className="block text-[11px] font-semibold tracking-[0.06em] text-muted-foreground uppercase">{label}</span>
        {action}
      </div>
      {children}
    </div>
  );
}

/** A fact's value: 14px semibold on one line; `empty` is the quiet "—" and the unset texts; `clamp` is a medium text cut to one line. */
export function SessionFactValue({ empty = false, clamp = false, children }: { empty?: boolean; clamp?: boolean; children?: ReactNode }) {
  return (
    <p className={cn('m-0 block max-w-full min-w-0 truncate text-sm leading-[1.35]', empty ? 'font-medium text-muted-foreground' : clamp ? 'font-medium text-foreground' : 'font-semibold text-foreground')}>
      {children}
    </p>
  );
}
