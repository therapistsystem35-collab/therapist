import type { ReactNode } from 'react';

/** The line above Continue: what is chosen so far, or a hint to pick; read out as it changes. */
export function BookingContinueNote({ picked, children }: { picked: boolean; children: ReactNode }) {
  return (
    <p className="tlb-continue__note" role="status" aria-live="polite" data-continue-note data-picked={picked ? '' : undefined}>
      {children}
    </p>
  );
}
