import { Meter } from '@/components/common/Meter';

export interface PainMetric {
  key: string;
  /** "Session change" (shown uppercase). */
  label: string;
  /** The figure ("2.4"), or null while below the minimum sample. */
  value: string | null;
  /** "points". */
  unit: string;
  /** What reads in place of a missing figure ("Not enough sessions yet"). */
  pending: string;
  /** "20 sessions (a figure needs 5)". */
  meta: string;
}

/** The two tinted tiles of the pain card (Filament's `analytics-pain-card__pair`): they stack below a 22rem container. */
export function PainChangeTiles({ metrics }: { metrics: PainMetric[] }) {
  return (
    <div className="mt-4">
      <div className="grid grid-cols-1 gap-3 @min-[22rem]:grid-cols-2">
        {metrics.map((metric) => (
          <div key={metric.key} className="min-w-0 rounded-sm bg-primary-soft px-3 py-2.5">
            <p className="m-0 text-[11px] font-semibold tracking-[0.04em] text-muted-foreground uppercase">{metric.label}</p>
            {metric.value !== null ? (
              <p className="m-0 mt-1 text-2xl leading-tight font-bold text-foreground">
                {metric.value} <span className="ms-0.5 text-xs font-medium text-muted-foreground">{metric.unit}</span>
              </p>
            ) : (
              <p className="m-0 mt-1 text-[13px] leading-snug font-semibold text-foreground">{metric.pending}</p>
            )}
            <p className="m-0 mt-1 text-[11px] text-muted-foreground">{metric.meta}</p>
          </div>
        ))}
      </div>
    </div>
  );
}

export interface PainBar {
  key: string;
  label: string;
  /** 0 to 100. */
  percent: number;
  /** The figure, or "—". */
  value: string;
  tone: 'volume' | 'closed';
}

/** The comparison bars under the tiles, pinned to the bottom of the card: a label, an 8px bar and the figure. */
export function PainChangeBars({ label, bars }: { label: string; bars: PainBar[] }) {
  return (
    <div role="group" aria-label={label} className="mt-auto grid gap-2.5 pt-[18px]">
      {bars.map((bar) => (
        <div key={bar.key} className="grid grid-cols-[56px_minmax(0,1fr)_36px] items-center gap-2.5 text-xs text-muted-foreground">
          <span>{bar.label}</span>
          <Meter value={bar.percent} label={bar.label} tone={bar.tone} />
          <strong className="text-end text-[13px] text-foreground">{bar.value}</strong>
        </div>
      ))}
    </div>
  );
}
