import type { ChartConfiguration } from 'chart.js';
import { ChartJs } from './ChartJs';

/** Swatch colours by position, spelled out so Tailwind generates them (the `--chart-series-*` tokens, in order). */
const SERIES_SWATCH = [
  'bg-(--chart-series-0)',
  'bg-(--chart-series-1)',
  'bg-(--chart-series-2)',
  'bg-(--chart-series-3)',
  'bg-(--chart-series-4)',
  'bg-(--chart-series-5)',
  'bg-(--chart-series-6)',
  'bg-(--chart-series-7)',
  'bg-(--chart-series-8)',
  'bg-(--chart-series-9)',
] as const;

export interface DonutPanelItem {
  label: string;
  /** Already formatted (the amount in the display currency). */
  value: string;
}

/**
 * A doughnut chart with its total in the hole and a legend list under it (the income statement's Expense Breakdown):
 * 180px chart, the `centerLabel` over the `centerValue`, then one row per slice with its colour, name and amount, scrolling
 * past 180px. The legend is two columns below 1024px and one below 640px. Colours follow the slice index, as the chart's do.
 */
export function DonutPanel({
  config,
  label,
  centerLabel,
  centerValue,
  items,
}: {
  config: ChartConfiguration;
  /** The chart's accessible name. */
  label: string;
  centerLabel: string;
  centerValue: string;
  items: DonutPanelItem[];
}) {
  return (
    <>
      <div className="relative mx-auto h-[180px] w-full min-w-0 max-w-[260px] min-[1280px]:h-[200px] max-lg:h-[180px] max-[399px]:h-[160px] touch-pan-y [&>canvas]:block [&>canvas]:size-full">
        <ChartJs config={config} role="img" aria-label={label} />
        <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
          <span className="text-[10px] font-medium text-muted-foreground">{centerLabel}</span>
          <span className="text-base font-bold text-foreground tabular-nums">{centerValue}</span>
        </div>
      </div>
      <ul className="m-0 mt-3 grid max-h-[180px] list-none gap-x-4 gap-y-1.5 overflow-y-auto p-0 max-lg:grid-cols-2 max-sm:grid-cols-1">
        {items.map((item, index) => (
          <li key={`${item.label}-${index}`} className="flex min-w-0 items-center gap-2 text-xs">
            <span aria-hidden="true" className={`size-2.5 shrink-0 rounded-xs ${SERIES_SWATCH[index % SERIES_SWATCH.length]}`} />
            <span className="min-w-0 flex-1 truncate text-foreground">{item.label}</span>
            <span className="shrink-0 font-semibold text-foreground tabular-nums">{item.value}</span>
          </li>
        ))}
      </ul>
    </>
  );
}
