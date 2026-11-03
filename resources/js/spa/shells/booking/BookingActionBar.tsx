import type { ReactNode } from 'react';

/**
 * A step's main action. On a phone it stays at the bottom of the screen (above the home indicator);
 * from tablet it sits in the page.
 */
export function BookingActionBar({ children }: { children: ReactNode }) {
  return (
    <div
      className="sticky bottom-0 z-10 -mx-4 flex flex-col gap-2 border-t border-border bg-card px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:p-0"
      data-booking-actionbar
    >
      {children}
    </div>
  );
}
