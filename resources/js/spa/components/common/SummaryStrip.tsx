import type { ReactNode } from 'react';
import { Skeleton } from '@/components/ui/skeleton';

export interface SummaryItem {
  label: ReactNode;
  value: ReactNode;
  /** When set, the tile acts as a filter control (Enter/Space activate). */
  onSelect?: () => void;
  selected?: boolean;
}

export interface SummaryStripProps {
  /** Names the list for a screen reader: "Caseload summary". */
  label: string;
  items: SummaryItem[];
  /** The numbers are not here yet: each value shows a placeholder, never a zero. */
  loading?: boolean;
}

/**
 * The numbers above a list as one quiet line ("Patients 42 · Open cases 17"), in place of a row of stat cards.
 * Dashboards and analytics keep their `StatCard`s; a list page that only needs the totals uses this.
 * Optional `onSelect` turns a tile into a clickable filter (leads pipeline cards).
 */
export function SummaryStrip({ label, items, loading = false }: SummaryStripProps) {
  return (
    <div role="group" aria-label={label} aria-busy={loading ? true : undefined} className="m-0 flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm">
      {items.map((item, index) => {
        const value = loading ? <Skeleton className="h-4 w-8 self-center" aria-hidden="true" /> : <strong className="font-semibold text-foreground">{item.value}</strong>;
        const inner = (
          <>
            <span className="text-muted-foreground">{item.label}</span>
            {value}
          </>
        );

        if (item.onSelect) {
          return (
            <span key={index} className="inline-flex items-baseline gap-1.5 not-first:before:me-3 not-first:before:text-muted-foreground not-first:before:content-['·']">
              <button
                type="button"
                className={`inline-flex items-baseline gap-1.5 rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring ${item.selected ? 'underline decoration-primary decoration-2 underline-offset-4' : 'hover:underline hover:underline-offset-4'}`}
                aria-pressed={item.selected === true}
                onClick={item.onSelect}
              >
                {inner}
              </button>
            </span>
          );
        }

        return (
          <span key={index} className="inline-flex items-baseline gap-1.5 not-first:before:me-3 not-first:before:text-muted-foreground not-first:before:content-['·']">
            {inner}
          </span>
        );
      })}
    </div>
  );
}
