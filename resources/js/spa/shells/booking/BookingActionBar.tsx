import type { ReactNode } from 'react';
import { bookingActionBarClass } from '@/lib/booking/classes';

/**
 * A step's main action. On a phone it stays at the bottom of the screen (above the home indicator);
 * from tablet it sits in the page.
 */
export function BookingActionBar({ children }: { children: ReactNode }) {
  return (
    <div className={bookingActionBarClass} data-booking-actionbar>
      {children}
    </div>
  );
}
