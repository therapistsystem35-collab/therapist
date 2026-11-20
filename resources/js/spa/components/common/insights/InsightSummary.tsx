import type { ReactNode } from 'react';

/**
 * The one-line summary under a card title ("62% overall · 3 missed of 12"). `<strong>` inside it reads in the text
 * colour. `pending` keeps the line's height as an invisible placeholder until the figures arrive, so the card does
 * not grow.
 */
export function InsightSummary({ children, pending = false }: { children?: ReactNode; pending?: boolean }) {
  if (pending) {
    return (
      <p aria-hidden="true" className="m-0 mb-2.5 text-[13px] invisible">
        &nbsp;
      </p>
    );
  }

  return <p className="m-0 mb-2.5 text-[13px] text-muted-foreground [&_strong]:font-semibold [&_strong]:text-foreground">{children}</p>;
}

/** A page-level key insight: a bordered band with a primary dot and a message. `label` is the bold lead ("Key insight"). */
export function InsightBanner({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div className="flex items-start gap-2.5 rounded-sm border border-border bg-band px-4 py-2.5">
      <span aria-hidden="true" className="mt-[5px] size-2 shrink-0 rounded-full bg-primary-ink" />
      <p className="m-0 text-[13px] leading-normal text-foreground">
        <strong className="font-semibold">{label}</strong> — {children}
      </p>
    </div>
  );
}

/** A small uppercase section heading over a group of cards ("For reference"), under a top rule. */
export function InsightSectionHeading({ children }: { children: ReactNode }) {
  return <h2 className="m-0 border-t border-border pt-6 text-[13px] font-semibold uppercase tracking-[0.06em] text-muted-foreground">{children}</h2>;
}
