import type { ReactNode } from 'react';

export interface ClinicalRecordStage {
  key: string;
  number: ReactNode;
  title: ReactNode;
  copy: ReactNode;
  /** The stage drawing (decorative, `currentColor` strokes). */
  art?: ReactNode;
}

/**
 * The "scattered notes become one record" closer (public/partials/clinical-record):
 * a heading, then numbered stages side by side, each with its static drawing.
 */
export function ClinicalRecordShowcase({
  id = 'clinical-record',
  heading,
  lead,
  stages,
}: {
  id?: string;
  heading: ReactNode;
  lead?: ReactNode;
  stages: ClinicalRecordStage[];
}) {
  const headingId = `${id}-heading`;

  return (
    <section id={id} aria-labelledby={headingId} className="py-section">
      <div className="mx-auto grid w-[min(100%_-_2.5rem,72rem)] gap-10">
        <header className="mx-auto grid max-w-3xl gap-3 text-center">
          <h2 id={headingId} className="text-display-sm font-bold tracking-tight">{heading}</h2>
          {lead !== undefined ? <p className="text-lead text-muted-foreground">{lead}</p> : null}
        </header>

        <div className="grid gap-6 md:grid-cols-3">
          {stages.map((stage) => (
            <article key={stage.key} className="grid content-start gap-3 rounded-xl border border-border bg-card p-section-sm shadow-card">
              <p className="text-label font-semibold tracking-widest text-primary">{stage.number}</p>
              <h3 className="text-lg font-semibold">{stage.title}</h3>
              <p className="text-control text-muted-foreground">{stage.copy}</p>
              {stage.art !== undefined ? (
                <div className="mt-2 text-primary" aria-hidden="true">
                  {stage.art}
                </div>
              ) : null}
            </article>
          ))}
        </div>
      </div>
    </section>
  );
}
