import type { ReactNode } from 'react';

/** The slot left of the phone box: holds the country button, or the open list in its place. */
export function BookingCountryPicker({ picking, children }: { picking: boolean; children: ReactNode }) {
  return (
    <div className={'tlb-country relative flex flex-none' + (picking ? ' tlb-country--picker' : '')} data-country-picker>
      {children}
    </div>
  );
}
