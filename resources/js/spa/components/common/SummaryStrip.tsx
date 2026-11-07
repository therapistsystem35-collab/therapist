import type { ReactNode } from 'react';
import { Skeleton } from '@/components/ui/skeleton';

export interface SummaryItem {
  label: ReactNode;
  value: ReactNode;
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
 */
export function SummaryStrip({ label, items, loading = false }: SummaryStripProps) {
  return (
    <dl aria-label={label} aria-busy={loading ? true : undefined} className="m-0 flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm">
      {items.map((item, index) => (
        <div key={index} className="inline-flex items-baseline gap-1.5 not-first:before:me-3 not-first:before:text-muted-foreground not-first:before:content-['·']">
          <dt className="text-muted-foreground">{item.label}</dt>
          <dd className="m-0">{loading ? <Skeleton className="h-4 w-8 self-center" aria-hidden="true" /> : <strong className="font-semibold text-foreground">{item.value}</strong>}</dd>
        </div>
      ))}
    </dl>
  );
}
