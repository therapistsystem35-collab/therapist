import type { ReactNode } from 'react';

/** Product UI drawing — clinic work, not billing. */
const ART_SRC = '/Images/spin-images/appointment.webp';

/**
 * Tall art spotlight for portal sidebars. Same photo/drawing language as
 * PlanBanner, washed with card + a soft primary tint so it follows the portal theme.
 */
export function ArtCard({ title, subtitle }: { title: ReactNode; subtitle?: ReactNode }) {
  return (
    <article className="relative isolate overflow-hidden rounded-xl border border-border bg-card shadow-card">
      <img
        src={ART_SRC}
        alt=""
        decoding="async"
        className="pointer-events-none absolute inset-0 -z-20 h-full w-full object-cover object-top opacity-95 dark:opacity-45"
      />
      <div
        className="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-t from-card from-30% via-card/85 to-primary/18 dark:from-card dark:from-35% dark:via-card/90 dark:to-primary/25"
        aria-hidden="true"
      />
      <div className="relative grid min-h-52 content-end gap-1.5 p-4 pt-16">
        <h2 className="text-section-title leading-snug text-foreground">{title}</h2>
        {subtitle !== undefined && subtitle !== null && subtitle !== '' ? (
          <p className="text-sm leading-snug text-muted-foreground">{subtitle}</p>
        ) : null}
      </div>
    </article>
  );
}
