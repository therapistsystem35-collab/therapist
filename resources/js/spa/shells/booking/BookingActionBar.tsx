import type { ReactNode } from 'react';

/**
 * A step's main action. On a phone it stays at the bottom of the screen (above the home indicator);
 * from tablet it sits in the page.
 */
export function BookingActionBar({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <div className={'tlb-actionbar' + (className ? ' ' + className : '')} data-booking-actionbar>
      {children}
    </div>
  );
}
