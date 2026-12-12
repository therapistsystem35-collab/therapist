import type { ReactNode } from 'react';
import { bookingChipsClass } from '@/lib/booking/classes';

/** A part of a booking step that reloads in place (the times of a day): a skeleton stands in while it loads. */
export function BusySection({ busy, label, children }: { busy: boolean; label?: string; children: ReactNode }) {
  return (
    <div className="scroll-mt-3" aria-busy={busy ? 'true' : undefined} data-times-slot>
      {busy ? (
        <>
          {label ? <p className="sr-only">{label}</p> : null}
          <div aria-hidden="true">
            <div className="tlb-skeleton mb-2 h-6 w-3/5" />
            <div className="tlb-skeleton mb-4 h-4 w-2/5" />
            <div className={bookingChipsClass}>
              {Array.from({ length: 12 }, (_, index) => (
                <div key={index} className="tlb-skeleton h-12" />
              ))}
            </div>
          </div>
        </>
      ) : (
        children
      )}
    </div>
  );
}
