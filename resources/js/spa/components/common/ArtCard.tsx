import type { ReactNode } from 'react';

const ART_SRC = '/Images/subscription-plan-banner.jpg';

/**
 * Compact art spotlight for portal sidebars. Same photo-art language as
 * PlanBanner, washed with primary so the drawing reads as brand, not content.
 */
export function ArtCard({ title, subtitle }: { title: ReactNode; subtitle?: ReactNode }) {
  return (
    <article className="relative isolate overflow-hidden rounded-xl border border-border bg-card shadow-card">
      <img
        src={ART_SRC}
        alt=""
        decoding="async"
        className="pointer-events-none absolute inset-0 -z-20 h-full w-full object-cover object-[70%_center] opacity-95 dark:opacity-50"
      />
      <div
        className="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-t from-primary from-15% via-primary/80 to-primary/25 dark:from-primary dark:from-20% dark:via-primary/75 dark:to-primary/30"
        aria-hidden="true"
      />
      <div className="relative grid min-h-28 content-end gap-1 p-4 text-primary-foreground">
        <h2 className="text-section-title leading-snug">{title}</h2>
        {subtitle !== undefined && subtitle !== null && subtitle !== '' ? (
          <p className="text-sm leading-snug text-primary-foreground/85">{subtitle}</p>
        ) : null}
      </div>
    </article>
  );
}
