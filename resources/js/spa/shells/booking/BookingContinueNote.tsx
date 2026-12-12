import type { ReactNode } from 'react';
import { bookingContinueNoteClass } from '@/lib/booking/classes';

/** The line above Continue: what is chosen so far, or a hint to pick; read out as it changes. */
export function BookingContinueNote({ picked, children }: { picked: boolean; children: ReactNode }) {
  return (
    <p className={bookingContinueNoteClass} role="status" aria-live="polite" data-continue-note data-picked={picked ? '' : undefined}>
      {children}
    </p>
  );
}
