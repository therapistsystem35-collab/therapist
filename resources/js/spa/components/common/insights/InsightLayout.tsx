import type { ReactNode } from 'react';
import { SectionOverlay } from '@/components/common/loading/SectionOverlay';

/**
 * The container the insight rows measure (Filament's responsive layer queries the panel's content width, not the
 * viewport). `busy` covers it with the skeleton overlay while the data refetches; `busyLabel` is the screen reader text.
 */
export function InsightRegion({ busy = false, busyLabel, measure = true, children }: { busy?: boolean; busyLabel?: string; measure?: boolean; children: ReactNode }) {
  return (
    <div className={`${measure ? '@container ' : ''}relative flex min-w-0 flex-col gap-3.5`}>
      <SectionOverlay show={busy} variant="skeleton" message={busyLabel} />
      {children}
    </div>
  );
}

/**
 * The page column of the Analytics page. Filament's responsive layer queries the width of the whole panel, so the insight
 * components (rows, stat grid, bar lists, tables, heatmap) all measure this one container, and the touch-target sizes
 * read it by its name `insight`. Same layout as `Page`. Wrap a page's header, toolbar and insights in it.
 */
export function InsightPage({ children }: { children: ReactNode }) {
  return <div className="@container/insight flex min-w-0 flex-1 flex-col gap-6">{children}</div>;
}

/** The header buttons: full width and 44px tall below a 40rem page container, like Filament's `analytics-page__header-actions`. */
export function InsightHeaderActions({ children }: { children: ReactNode }) {
  return <div className="flex flex-wrap gap-2 @max-[39.9375rem]/insight:w-full @max-[39.9375rem]/insight:[&>*]:min-h-11 @max-[39.9375rem]/insight:[&>*]:flex-1">{children}</div>;
}

const ROW = {
  wide: 'grid-cols-1 @min-[52rem]:grid-cols-[minmax(0,65fr)_minmax(0,35fr)]',
  equal: 'grid-cols-1 @min-[52rem]:grid-cols-2',
  single: 'grid-cols-1',
  income: 'grid-cols-1 @min-[52rem]:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]',
} as const;

/**
 * A row of cards. `wide` is 65/35, `equal` is 50/50, `income` is 3fr/2fr, `single` is one column. They sit side by
 * side from a 52rem container width and stack below it.
 */
export function InsightRow({ layout = 'equal', children }: { layout?: keyof typeof ROW; children: ReactNode }) {
  return (
    <div className="min-w-0">
      <div className={`grid min-w-0 gap-3.5 ${ROW[layout]}`}>{children}</div>
    </div>
  );
}

const SLOT_HEIGHT = { 170: 'h-[170px]', 180: 'h-[180px]', 190: 'h-[190px]', 200: 'h-[200px]', 220: 'h-[220px]', 240: 'h-[240px]', 250: 'h-[250px]' } as const;

export type ChartSlotHeight = keyof typeof SLOT_HEIGHT;

/**
 * Heights that step with the viewport, as the income statement's charts do: `income-series` is 220px, 240px from 1280px, 190px
 * below 1024px and 170px below 400px; `income-donut` is 180px, 200px from 1280px, 180px below 1024px and 160px below 400px.
 */
const SLOT_PRESET = {
  'income-series': 'h-[220px] min-[1280px]:h-[240px] max-lg:h-[190px] max-[399px]:h-[170px]',
  'income-donut': 'h-[180px] min-[1280px]:h-[200px] max-lg:h-[180px] max-[399px]:h-[160px]',
} as const;

const SLOT_MIN_HEIGHT: Record<ChartSlotHeight, string> = {
  170: 'min-h-[170px]',
  180: 'min-h-[180px]',
  190: 'min-h-[190px]',
  200: 'min-h-[200px]',
  220: 'min-h-[220px]',
  240: 'min-h-[240px]',
  250: 'min-h-[250px]',
};

/**
 * A relative box of reserved height for a chart or its empty state, so the card keeps its size before and after the chart paints.
 * `grow`: `height` becomes the minimum and the box stretches to the bottom of its card, when a taller card beside it sets the row height.
 */
export function ChartSlot({ height = 220, preset, grow = false, children }: { height?: ChartSlotHeight; preset?: keyof typeof SLOT_PRESET; grow?: boolean; children: ReactNode }) {
  const size = preset ? SLOT_PRESET[preset] : grow ? `flex-1 ${SLOT_MIN_HEIGHT[height]}` : SLOT_HEIGHT[height];
  return <div className={`relative w-full min-w-0 touch-pan-y [&>canvas]:block [&>canvas]:size-full ${size}`}>{children}</div>;
}
