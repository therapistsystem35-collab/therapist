import type { ReactNode } from 'react';

/** A chart in a card. Props: title, actions, children (the chart canvas). */
export function ChartCard({ title, actions, children }: { title: ReactNode; actions?: ReactNode; children?: ReactNode }) {
  return (
    <section className="overflow-hidden rounded-lg border border-border bg-card shadow-card">
      <div className="flex flex-wrap items-center gap-3 border-b border-border px-4 py-3">
        <h2 className="min-w-0 flex-1 text-section-title font-semibold">{title}</h2>
        {actions !== undefined && actions !== null ? <div className="flex flex-wrap items-center gap-2">{actions}</div> : null}
      </div>
      <div className="p-4">{children}</div>
    </section>
  );
}
