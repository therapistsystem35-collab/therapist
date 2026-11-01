import { StatCardSkeleton } from './StatCardSkeleton';

/** A row of summary-card placeholders. */
export function StatGridSkeleton({ count = 4 }: { count?: number }) {
  return (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4" role="status" aria-live="polite">
      {Array.from({ length: Math.max(0, Math.trunc(count)) }, (_, index) => (
        <StatCardSkeleton key={index} />
      ))}
      <span className="sr-only">Loading summary…</span>
    </div>
  );
}
