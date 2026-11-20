import type { ReactNode } from 'react';

/** The card around a calendar: the page's toolbar in a header strip, then the grid. */
export function CalendarFrame({ toolbar, children }: { toolbar: ReactNode; children: ReactNode }) {
  return (
    <section className="overflow-hidden rounded-xl border border-border bg-card shadow-card">
      <div className="border-b border-border px-4 py-3">{toolbar}</div>
      <div>{children}</div>
    </section>
  );
}
