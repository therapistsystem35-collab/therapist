import type { ReactNode } from 'react';

export type SectionTone = 'plain' | 'tint' | 'solid';

const TONE: Record<SectionTone, string> = {
  plain: '',
  tint: 'bg-primary/5',
  solid: 'bg-primary text-site-on-solid',
};

/**
 * One marketing section (`.tl-section` + `.tl-section__heading`): optional kicker and heading,
 * then the content. `id` is the in-page anchor; the heading labels the section.
 */
export function Section({
  id,
  kicker,
  heading,
  lead,
  tone = 'plain',
  width = 'wide',
  children,
}: {
  id: string;
  kicker?: ReactNode;
  heading?: ReactNode;
  lead?: ReactNode;
  tone?: SectionTone;
  width?: 'wide' | 'prose';
  children?: ReactNode;
}) {
  const headingId = `${id}-heading`;

  return (
    <section id={id} aria-labelledby={heading !== undefined ? headingId : undefined} className={`py-section ${TONE[tone]}`}>
      <div className={`mx-auto grid gap-10 ${width === 'prose' ? 'w-[min(100%_-_2.5rem,46rem)]' : 'w-[min(100%_-_2.5rem,72rem)]'}`}>
        {heading !== undefined ? (
          <div className="mx-auto grid max-w-3xl gap-3 text-center">
            {kicker !== undefined ? <p className={`text-label font-semibold uppercase tracking-widest ${tone === 'solid' ? 'text-site-on-solid/80' : 'text-primary'}`}>{kicker}</p> : null}
            <h2 id={headingId} className="text-display-sm font-bold tracking-tight">{heading}</h2>
            {lead !== undefined ? <p className={`text-lead ${tone === 'solid' ? 'text-site-on-solid/85' : 'text-muted-foreground'}`}>{lead}</p> : null}
          </div>
        ) : null}
        {children}
      </div>
    </section>
  );
}
