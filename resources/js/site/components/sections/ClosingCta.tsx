import type { ReactNode } from 'react';

/** The page-end call to action (public/partials/closing-cta): heading, lead, actions on a solid fill. */
export function ClosingCta({
  id = 'get-started',
  heading,
  lead,
  actions,
}: {
  id?: string;
  heading: ReactNode;
  lead?: ReactNode;
  actions: ReactNode;
}) {
  const headingId = `${id}-heading`;

  return (
    <section id={id} aria-labelledby={headingId} className="py-section">
      <div className="mx-auto grid w-[min(100%_-_2.5rem,60rem)] justify-items-center gap-5 rounded-2xl bg-site-navy p-section-sm text-center text-site-on-solid shadow-elevated">
        <h2 id={headingId} className="text-display-sm font-bold tracking-tight">{heading}</h2>
        {lead !== undefined ? <p className="max-w-2xl text-lead text-site-on-solid/85">{lead}</p> : null}
        <div className="flex flex-wrap justify-center gap-3">{actions}</div>
      </div>
    </section>
  );
}
