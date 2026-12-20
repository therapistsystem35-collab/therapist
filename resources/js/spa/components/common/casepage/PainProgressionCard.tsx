import { chartReadings, spacedTicks } from '@/components/common/casepage/chartReadings';
import { useMemo, type ReactNode } from 'react';
import type { ChartConfiguration } from 'chart.js';
import { ChartJs } from '@/components/common/canvas/charts/ChartJs';
import { cssVar } from '@/lib/theme/cssVar';
import { useDocumentTheme } from '@/lib/theme/useDocumentTheme';

/** One session with pain data (PainProgressionService::buildChartPayload). */
export type PainChartPoint = { label: string; ordinal: number; before: number | null; after: number | null; progression: string | null };

type Palette = Record<'before' | 'after' | 'beforeSoft' | 'afterSoft' | 'grid' | 'tick' | 'tickSoft' | 'muted' | 'tooltipBg' | 'tooltipText' | 'tooltipBorder', string>;

/** The chart tokens of the current theme (styles/chart-palette.css); read when the chart is built, so a theme switch re-reads them. */
function readPalette(): Palette {
  return {
    before: cssVar('--chart-pain-before'),
    after: cssVar('--chart-pain-after'),
    beforeSoft: cssVar('--chart-pain-before-soft'),
    afterSoft: cssVar('--chart-pain-after-soft'),
    grid: cssVar('--chart-grid'),
    tick: cssVar('--field-label-foreground'),
    tickSoft: cssVar('--chart-tick-soft'),
    muted: cssVar('--chart-text-muted'),
    tooltipBg: cssVar('--chart-tooltip-bg'),
    tooltipText: cssVar('--chart-tooltip-text'),
    tooltipBorder: cssVar('--chart-tooltip-border'),
  };
}

function series(label: string, data: Array<number | null>, color: string, soft: string, shape: { borderDash?: number[]; pointStyle: 'circle' | 'rectRot'; pointRadius: number }) {
  return {
    ...shape,
    clip: 8,
    label,
    data,
    borderColor: color,
    backgroundColor: soft,
    pointBackgroundColor: color,
    pointBorderColor: color,
    pointHoverBackgroundColor: color,
    pointHoverBorderColor: color,
    pointHoverRadius: 5,
    pointHitRadius: 12,
    tension: 0,
    spanGaps: false,
    borderWidth: 2,
  };
}

/** `date` reprints a server date label ("Nov 21") in the app locale; left out, labels are shown as sent. */
type PainChartLabels = { before: string; after: string; progression: (value: string) => string; date?: (label: string) => string };

export function painChartConfig(points: PainChartPoint[], labels: PainChartLabels, palette: Palette): ChartConfiguration<'line'> {
  return {
    type: 'line',
    plugins: [chartReadings('', palette.tick)],
    data: {
      labels: points.map((point) => (point.ordinal ? `#${point.ordinal}` : (labels.date?.(point.label) ?? point.label))),
      datasets: [
        series(labels.before, points.map((point) => point.before), palette.before, palette.beforeSoft, { pointStyle: 'circle', pointRadius: 3.5 }),
        series(labels.after, points.map((point) => point.after), palette.after, palette.afterSoft, { borderDash: [5, 4], pointStyle: 'rectRot', pointRadius: 3.5 }),
      ],
    },
    options: {
      animation: false,
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      layout: { padding: { top: 24, right: 12, bottom: 0, left: 6 } },
      scales: {
        y: {
          beginAtZero: true,
          min: 0,
          max: 10,
          ticks: { stepSize: 1, padding: 8, color: palette.tick, font: { size: 12, weight: 500 } },
          grid: { color: palette.grid, lineWidth: 1, drawTicks: false },
          border: { display: false },
        },
        x: {
          afterBuildTicks: (axis) => {
            const ticks = axis.ticks;
            axis.ticks = spacedTicks(ticks.map((tick) => tick.value), axis.width, points.every((p) => p.ordinal) ? 44 : 96)
              .map((value) => ({ value }));
          },
          grid: { display: false },
          border: { display: false },
          ticks: { maxRotation: 0, autoSkip: false, color: palette.tick, font: { size: 12, weight: 600 }, padding: 16 },
        },
      },
      plugins: {
        legend: {
          display: true,
          position: 'top',
          align: 'start',
          labels: { boxWidth: 8, boxHeight: 8, padding: 18, usePointStyle: true, color: palette.muted, font: { size: 12, weight: 500 } },
        },
        tooltip: {
          enabled: true,
          position: 'nearest',
          caretPadding: 8,
          padding: { top: 10, right: 12, bottom: 10, left: 12 },
          cornerRadius: 8,
          usePointStyle: true,
          boxWidth: 8,
          boxHeight: 8,
          boxPadding: 4,
          backgroundColor: palette.tooltipBg,
          titleColor: palette.tooltipText,
          bodyColor: palette.muted,
          borderColor: palette.tooltipBorder,
          borderWidth: 1,
          titleFont: { size: 12, weight: 600 },
          bodyFont: { size: 12, weight: 500 },
          callbacks: {
            title: (items) => {
              const item = items[0];
              const point = item ? points[item.dataIndex] : undefined;
              return point ? (labels.date?.(point.label) ?? point.label) : (item?.label ?? '');
            },
            afterBody: (items) => {
              const item = items[0];
              const progression = item ? points[item.dataIndex]?.progression : null;
              return progression ? labels.progression(progression) : undefined;
            },
          },
        },
      },
    },
  };
}

/**
 * The pain trend block (Filament .pcd-pain-chart-card): an optional one-line `summary` ("Pain 7 to 0 across 7
 * sessions"), then the before / after chart (232px tall, or with `fill` at least 232px and growing to its parent's height; full width of
 * its parent: Chart.js is responsive with no fixed aspect ratio, and it is absolutely positioned in its box so the canvas
 * never feeds back into the box's size) or the `empty` state when there are fewer than two points to draw. It has
 * no outer margin or title, so it sits inside a card that names it.
 */
export function PainProgressionCard({
  summary,
  chartLabel,
  points,
  hasChart,
  labels,
  empty,
  fill = false,
}: {
  summary?: ReactNode;
  chartLabel: string;
  points: PainChartPoint[];
  hasChart: boolean;
  labels: PainChartLabels;
  empty: ReactNode;
  fill?: boolean;
}) {
  const theme = useDocumentTheme();
  // The palette is read from the document's tokens; `theme` is the dependency that re-reads it on a theme switch.
  const config = useMemo(
    () => painChartConfig(points, labels, readPalette()),
    // eslint-disable-next-line react-hooks/exhaustive-deps -- labels is rebuilt each render; its strings only change with the locale
    [points, theme, labels.before, labels.after],
  );
  const hasSummary = summary !== undefined && summary !== null && summary !== false && summary !== '';

  return (
    <div className={fill ? 'flex w-full min-w-0 flex-1 flex-col' : 'w-full min-w-0'}>
      {hasSummary ? <p className="m-0 mb-3 rounded-md bg-band px-3 py-2 text-sm font-medium leading-relaxed text-foreground tabular-nums">{summary}</p> : null}
      {hasChart ? (
        <div className={fill ? 'relative min-h-[272px] w-full min-w-0 flex-1' : 'relative h-[272px] w-full min-w-0'}>
          <div className="absolute inset-x-0 top-1 bottom-1.5">
            <ChartJs lazy config={config} role="img" aria-label={chartLabel} />
          </div>
        </div>
      ) : (
        empty
      )}
    </div>
  );
}
