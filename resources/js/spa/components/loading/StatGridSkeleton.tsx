import { cn } from '../../lib/cn';
import { StatCardSkeleton } from './StatCardSkeleton';

/** StatGridSkeleton — React port of resources/views/components/loading/stat-grid-skeleton.blade.php. */
export function StatGridSkeleton({ count = 4, className }: { count?: number; className?: string }) {
  return (
    <div className={cn('tl-stat-skeleton-grid', className)} role="status" aria-live="polite">
      {Array.from({ length: Math.max(0, Math.trunc(count)) }, (_, index) => (
        <StatCardSkeleton key={index} />
      ))}
      <span className="sr-only">Loading summary…</span>
    </div>
  );
}
