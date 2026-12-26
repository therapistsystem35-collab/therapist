import type { ReactNode } from 'react';

/**
 * A checkout's order summary in one bordered card: a tinted header (a small label, the item's name, an optional
 * description and badge), the item's facts (`children`, e.g. a DescriptionList), then a tinted total row with an
 * optional struck-through old amount.
 */
export function OrderSummaryCard({
  label,
  name,
  description,
  badge,
  totalLabel,
  total,
  totalWas,
  children,
}: {
  label: ReactNode;
  name: ReactNode;
  description?: ReactNode;
  badge?: ReactNode;
  totalLabel: ReactNode;
  total: ReactNode;
  /** The amount before a discount, shown struck through before `total`. */
  totalWas?: ReactNode;
  children?: ReactNode;
}) {
  return (
    <section className="overflow-hidden rounded-xl border border-border bg-card">
      <div className="flex items-start justify-between gap-3 bg-muted/50 px-4 py-3.5">
        <div className="min-w-0">
          <p className="m-0 text-label text-muted-foreground">{label}</p>
          <p className="m-0 mt-0.5 text-base font-semibold text-foreground">{name}</p>
          {description ? <p dir="auto" className="m-0 mt-1 break-words text-sm leading-snug text-muted-foreground">{description}</p> : null}
        </div>
        {badge ? <span className="shrink-0">{badge}</span> : null}
      </div>
      {children ? <div className="border-t border-border px-4 py-3.5">{children}</div> : null}
      <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 border-t border-border bg-muted/50 px-4 py-3">
        <span className="text-sm font-medium text-foreground">{totalLabel}</span>
        <span className="flex items-baseline gap-2 tabular-nums">
          {totalWas ? <s className="text-sm text-muted-foreground">{totalWas}</s> : null}
          <strong className="text-lg font-semibold text-foreground">{total}</strong>
        </span>
      </div>
    </section>
  );
}
