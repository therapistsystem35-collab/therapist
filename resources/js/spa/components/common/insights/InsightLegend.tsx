import { Fragment, type ReactNode } from 'react';

/** Swatch colours by chart token. The classes are spelled out so Tailwind generates them (as canvas/charts/parts.tsx does). */
const SWATCH = {
  volume: 'bg-(--chart-volume)',
  closed: 'bg-(--chart-closed)',
  completed: 'bg-(--chart-status-completed)',
  missed: 'bg-(--chart-status-missed)',
  cancelled: 'bg-(--chart-status-cancelled)',
  expense: 'bg-(--chart-expense)',
  'series-0': 'bg-(--chart-series-0)',
  'series-1': 'bg-(--chart-series-1)',
  'series-2': 'bg-(--chart-series-2)',
  'series-3': 'bg-(--chart-series-3)',
  'series-4': 'bg-(--chart-series-4)',
  'series-5': 'bg-(--chart-series-5)',
  'series-6': 'bg-(--chart-series-6)',
  'series-7': 'bg-(--chart-series-7)',
  'series-8': 'bg-(--chart-series-8)',
  'series-9': 'bg-(--chart-series-9)',
} as const;

export type InsightSwatch = keyof typeof SWATCH;

export interface InsightLegendItem {
  swatch: InsightSwatch;
  label: string;
  /** A bold figure after the label. Pass "–" while the data is pending, so the legend does not rewrap. */
  count?: ReactNode;
}

/** A one-line legend: a 10px swatch, a label and an optional count per item, separated by "·". */
export function InsightLegend({ items, spacing = 'default' }: { items: InsightLegendItem[]; spacing?: 'default' | 'tight' }) {
  return (
    <p className={`m-0 mb-2.5 flex flex-wrap items-center text-xs text-muted-foreground ${spacing === 'tight' ? 'gap-x-2.5 gap-y-1.5' : 'gap-x-3.5 gap-y-1.5'}`}>
      {items.map((item, index) => (
        <Fragment key={`${item.swatch}-${item.label}`}>
          {index > 0 ? (
            <span aria-hidden="true" className="text-border">
              ·
            </span>
          ) : null}
          <span className="inline-flex items-center gap-1.5">
            <span aria-hidden="true" className={`size-2.5 shrink-0 rounded-xs ${SWATCH[item.swatch]}`} />
            {item.label}
            {item.count !== undefined ? <span className="ms-0.5 font-semibold text-foreground">{item.count}</span> : null}
          </span>
        </Fragment>
      ))}
    </p>
  );
}
