const TONE = {
  primary: 'bg-primary',
  success: 'bg-status-success-dot',
} as const;

export interface InsightSplitPart {
  label: string;
  value: number;
  tone: keyof typeof TONE;
}

/**
 * A titled section with one big figure and, when it is above 0, a bar split between its parts plus a legend with
 * each part's count (the Online booking block of the physio analysis page). Below 640px the figure sits above the bar.
 * `summary` is the bar's spoken text; `empty` is shown instead of the bar when `total` is 0. Every string arrives translated.
 */
export function InsightSplit({
  id,
  title,
  totalLabel,
  total,
  parts,
  summary,
  empty,
}: {
  id: string;
  title: string;
  totalLabel: string;
  total: number;
  parts: InsightSplitPart[];
  summary: string;
  empty: string;
}) {
  return (
    <section aria-labelledby={id} className="grid min-w-0 gap-3.5">
      <h2 id={id} className="m-0 text-sm font-semibold text-foreground">
        {title}
      </h2>
      <div className="grid min-w-0 items-center gap-4 sm:grid-cols-[minmax(9rem,0.7fr)_minmax(0,1.3fr)] sm:gap-8">
        <div className="grid gap-1">
          <p className="m-0 text-sm text-muted-foreground">{totalLabel}</p>
          <p className="m-0 text-3xl leading-none font-semibold text-foreground tabular-nums">{total}</p>
        </div>
        {total > 0 ? (
          <div className="grid min-w-0 gap-3">
            <div role="img" aria-label={summary} className="flex h-4 min-w-0 overflow-hidden rounded-full bg-muted">
              {parts.map((part) =>
                part.value > 0 ? <span key={part.label} className={`h-full ${TONE[part.tone]}`} style={{ width: `${(part.value / total) * 100}%` }} /> : null,
              )}
            </div>
            <div className="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
              {parts.map((part) => (
                <div key={part.label} className="flex min-w-0 items-center gap-2">
                  <span aria-hidden="true" className={`size-2.5 shrink-0 rounded-full ${TONE[part.tone]}`} />
                  <span className="min-w-0 truncate text-muted-foreground">{part.label}</span>
                  <span className="ms-auto font-semibold text-foreground tabular-nums">{part.value}</span>
                </div>
              ))}
            </div>
          </div>
        ) : (
          <p className="m-0 text-sm text-muted-foreground">{empty}</p>
        )}
      </div>
    </section>
  );
}
