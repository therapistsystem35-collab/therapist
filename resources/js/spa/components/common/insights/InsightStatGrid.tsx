import type { ReactNode } from 'react';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';

/**
 * The row of Analytics stat cards, laid out by the container's width (Filament's analytics.css): one column below
 * 40rem, two from 40rem, four from 48rem. `five` (the Reminders card is granted) is three from 48rem and five from 60rem;
 * between 40 and 48rem the fifth spans the row. `locked` is a `<FeatureLock overlay>`: the cards blur under it.
 * `busy` covers the grid with the skeleton overlay while the period changes.
 */
export function InsightStatGrid({ children, five = false, locked, busy = false, busyLabel }: { children: ReactNode; five?: boolean; locked?: ReactNode; busy?: boolean; busyLabel?: string }) {
  const columns = five
    ? '@min-[40rem]:grid-cols-2 @min-[48rem]:grid-cols-3 @min-[60rem]:grid-cols-5 @min-[40rem]:@max-[47.9375rem]:[&>:nth-child(5)]:col-span-full'
    : '@min-[40rem]:grid-cols-2 @min-[48rem]:grid-cols-4';
  const blurred = locked ? 'pointer-events-none select-none opacity-45 blur-[3px]' : '';

  return (
    <div className="relative min-w-0">
      <SectionOverlay show={busy} variant="skeleton" message={busyLabel} />
      <div aria-hidden={locked ? true : undefined} className={`grid min-w-0 grid-cols-1 gap-3.5 ${columns} ${blurred}`}>
        {children}
      </div>
      {locked}
    </div>
  );
}
