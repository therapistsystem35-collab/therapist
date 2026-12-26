import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { bookingActionBarClass } from '@/lib/booking/classes';

/**
 * A step's main action. On a phone it stays at the bottom of the screen (above the home indicator);
 * from tablet it sits in the page.
 */
export function BookingActionBar({ children, sticky = true }: { children: ReactNode; sticky?: boolean }) {
  return (
    <div className={cn(bookingActionBarClass, !sticky && 'static')} data-booking-actionbar>
      {children}
    </div>
  );
}
