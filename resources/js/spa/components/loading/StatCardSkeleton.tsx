import { cn } from '../../lib/cn';

/** StatCardSkeleton — React port of resources/views/components/loading/stat-card-skeleton.blade.php. */
export function StatCardSkeleton({ className }: { className?: string }) {
  return (
    <article className={cn('tl-stat-skeleton-card', className)} aria-hidden="true">
      <div className="tl-stat-skeleton-card__icon" />
      <div className="tl-stat-skeleton-card__body">
        <div className="tl-loading-skeleton__line tl-stat-skeleton-card__label" />
        <div className="tl-loading-skeleton__line tl-stat-skeleton-card__value" />
        <div className="tl-loading-skeleton__line tl-stat-skeleton-card__sub tl-loading-skeleton__line--short" />
      </div>
    </article>
  );
}
