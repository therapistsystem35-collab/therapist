import type { ReactNode } from 'react';

/**
 * The income statement's row of three finance StatCards (Filament's `is-stat-grid`): three columns with a 16px gap (20px
 * from 1280px); two below 1024px with the last card spanning the row; one below 640px.
 */
export function FinanceStatGrid({ children }: { children: ReactNode }) {
  return (
    <div
      data-slot="finance-stat-grid"
      className="grid min-w-0 grid-cols-3 gap-4 max-lg:grid-cols-2 max-lg:gap-3 max-lg:[&>:last-child]:col-span-2 max-sm:grid-cols-1 max-sm:[&>:last-child]:col-span-1 min-[1280px]:gap-5"
    >
      {children}
    </div>
  );
}
