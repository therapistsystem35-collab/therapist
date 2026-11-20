import { Link } from 'react-router-dom';
import { Meter, type MeterTone } from '@/components/common/Meter';

export interface BarListItem {
  key: string;
  label: string;
  /** An in-app path: the label becomes a link. */
  to?: string;
  /** 0 to 100: the width of the bar. */
  percent: number;
  /** The bold figure at the end ("12×"). */
  value: string;
  /** The small line under it ("3 patients"). */
  sub?: string;
}

/**
 * A ranked list of bars (Exercise library usage, Body areas): a label (optionally a link), a 10px bar and a bold value with
 * a sub-line. The bar is hidden below a 40rem container width, where the label and number carry the row.
 * `tone` is the bar colour: `volume` (exercise usage and body areas) or `closed`.
 */
export function BarList({ items, tone = 'volume' }: { items: BarListItem[]; tone?: Extract<MeterTone, 'volume' | 'closed'> }) {
  return (
    <div className="mt-3">
      <ul className="m-0 flex list-none flex-col gap-2 p-0">
        {items.map((item) => (
          <li key={item.key} className="grid min-h-8 grid-cols-[minmax(0,1fr)_auto] items-center gap-2 @min-[40rem]:grid-cols-[minmax(5rem,9rem)_minmax(0,1fr)_auto] @min-[40rem]:gap-2.5 @min-[52rem]:grid-cols-[minmax(6rem,11rem)_minmax(0,1fr)_auto]">
            <span className="min-w-0 text-[13px] text-foreground @max-[39.9375rem]:whitespace-normal @min-[40rem]:truncate">
              {item.to ? (
                <Link to={item.to} className="text-inherit no-underline hover:underline focus-visible:rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary">
                  {item.label}
                </Link>
              ) : (
                item.label
              )}
            </span>
            <span className="@max-[39.9375rem]:hidden">
              <Meter value={item.percent} label={item.label} tone={tone} size="lg" />
            </span>
            <span className="text-end text-[13px] font-semibold whitespace-nowrap text-foreground">
              {item.value}
              {item.sub ? <span className="block text-[0.6875rem] font-normal text-muted-foreground">{item.sub}</span> : null}
            </span>
          </li>
        ))}
      </ul>
    </div>
  );
}
