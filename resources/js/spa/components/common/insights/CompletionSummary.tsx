import { TrendingDownIcon, TrendingUpIcon } from '@/components/common/icons';
import { ProgressRing } from '@/components/common/insights/ProgressRing';

const TREND = {
  up: 'bg-status-success text-status-success-foreground',
  down: 'bg-status-danger text-status-danger-foreground',
  flat: 'bg-muted text-muted-foreground',
} as const;

/**
 * The body of the Case completion card (Filament's `analytics-case-completion-body`): the period, the ring with the
 * rate, "5 of 8 cases closed" and a trend chip (green with an arrow up, red with an arrow down, or grey). Centred,
 * filling the card. `value` is the rate 0 to 100; every string arrives translated.
 */
export function CompletionSummary({
  period,
  value,
  rate,
  caption,
  counts,
  trend,
  trendText,
}: {
  period?: string;
  value: number;
  rate: string;
  caption: string;
  counts: string;
  trend: 'up' | 'down' | 'flat';
  trendText: string;
}) {
  return (
    <div className="flex flex-1 flex-col items-center justify-center gap-2.5 pt-3 pb-1 text-center">
      {period ? <p dir="auto" className="m-0 text-xs text-muted-foreground">{period}</p> : null}
      <ProgressRing value={value} label={rate} caption={caption} />
      <p className="m-0 text-sm font-medium text-foreground">{counts}</p>
      <span className={`inline-flex w-fit items-center gap-1 rounded-full px-2 py-1 text-xs leading-tight font-medium ${TREND[trend]}`}>
        {trend === 'up' ? <TrendingUpIcon aria-hidden="true" className="size-3.5 shrink-0" /> : null}
        {trend === 'down' ? <TrendingDownIcon aria-hidden="true" className="size-3.5 shrink-0" /> : null}
        <span dir="auto">{trendText}</span>
      </span>
    </div>
  );
}
