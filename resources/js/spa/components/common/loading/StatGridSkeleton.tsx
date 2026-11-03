import { StatGrid } from '@/components/common/StatCard';
import { StatCardSkeleton } from './StatCardSkeleton';

/** A row of summary-card placeholders, in the same StatGrid the loaded cards use. */
export function StatGridSkeleton({ count = 4 }: { count?: number }) {
  return (
    <div role="status" aria-live="polite">
      <StatGrid>
        {Array.from({ length: Math.max(0, Math.trunc(count)) }, (_, index) => (
          <StatCardSkeleton key={index} />
        ))}
      </StatGrid>
      <span className="sr-only">Loading summary…</span>
    </div>
  );
}
