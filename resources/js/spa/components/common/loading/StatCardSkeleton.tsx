const bar = 'animate-pulse rounded-control bg-[color-mix(in_srgb,var(--muted-foreground)_25%,var(--background))]';

/** Placeholder for one summary card. */
export function StatCardSkeleton() {
  return (
    <article className="flex items-center gap-3 rounded-card border border-border bg-surface p-4 shadow-card" aria-hidden="true">
      <div className={`size-10 shrink-0 ${bar}`} />
      <div className="flex min-w-0 flex-1 flex-col gap-2">
        <div className={`h-3 w-1/2 ${bar}`} />
        <div className={`h-5 w-2/3 ${bar}`} />
        <div className={`h-3 w-1/3 ${bar}`} />
      </div>
    </article>
  );
}
