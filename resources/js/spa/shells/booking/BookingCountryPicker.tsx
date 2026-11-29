import type { ReactNode } from 'react';
import { cn } from '@/lib/cn';

/**
 * The slot left of the phone box: holds the country button, or the open list in its place. The open list is the
 * shared FlagSearchableSelect; its trigger wears the closed button's face through the tlb-country--picker rule
 * (booking-public.css), because the kit button takes no className.
 */
export function BookingCountryPicker({ picking, children }: { picking: boolean; children: ReactNode }) {
  return (
    <div className={cn('relative flex flex-none', picking && 'tlb-country--picker')} data-country-picker>
      {children}
    </div>
  );
}
