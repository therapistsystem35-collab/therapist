import type { ReactNode } from 'react';

/**
 * One full-width card of the Booking tab (Filament .bkset__card): 1rem radius, 1.25rem by 1.5rem inside, a one-line header
 * (title and its (i) on the start side, the card's main control on the end side, wrapping on a phone) and the body below it.
 * `id` is the anchor the page status links to.
 */
export function BookingCard({ id, title, tip, headerActions, children }: { id?: string; title: ReactNode; tip?: ReactNode; headerActions?: ReactNode; children?: ReactNode }) {
  return (
    <section id={id} className="flex min-w-0 scroll-mt-4 flex-col gap-4 rounded-2xl border border-border bg-card px-6 py-5 shadow-[0_1px_2px_rgba(15,23,42,0.04)]">
      <header className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2.5">
        <span className="inline-flex min-w-0 items-center gap-1.5">
          <h2 className="text-body-lg leading-[1.3] font-[650] tracking-[-0.01em] text-foreground">{title}</h2>
          {tip}
        </span>
        {headerActions}
      </header>
      {children !== undefined && children !== null ? <div className="flex min-w-0 flex-col gap-4">{children}</div> : null}
    </section>
  );
}

/** A muted line (an empty list, a reason). */
export function BookingNote({ children }: { children?: ReactNode }) {
  return <p className="text-small leading-[1.45] text-muted-foreground">{children}</p>;
}

/** An inline error under a control. */
export function BookingError({ children }: { children?: ReactNode }) {
  return (
    <p role="alert" className="text-small text-destructive">
      {children}
    </p>
  );
}
