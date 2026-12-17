import { chartReadings, spacedTicks } from '@/components/common/casepage/chartReadings';
import type { ChartConfiguration } from 'chart.js';
import type { ProgressSeries } from '@/lib/api/physio/caseProgress';
import { cssVar } from '@/lib/theme/cssVar';
import { jointShape } from './progressModel';

export interface ProgressPalette {
  /** `--chart-1` … `--chart-5`. */
  chart: string[];
  grid: string;
  tick: string;
  muted: string;
  tooltipBg: string;
  tooltipText: string;
  tooltipBorder: string;
}

/** The chart tokens of the current theme (styles/chart-palette.css, tokens.css); read when the chart is built. */
export function readProgressPalette(): ProgressPalette {
  return {
    chart: [1, 2, 3, 4, 5].map((n) => cssVar(`--chart-${n}`)),
    grid: cssVar('--chart-grid'),
    tick: cssVar('--field-label-foreground'),
    muted: cssVar('--chart-text-muted'),
    tooltipBg: cssVar('--chart-tooltip-bg'),
    tooltipText: cssVar('--chart-tooltip-text'),
    tooltipBorder: cssVar('--chart-tooltip-border'),
  };
}

export type ProgressLine = {
  joint: string;
  jointLabel: string;
  jointIndex: number;
  column: string;
  columnLabel: string;
  dashed: boolean;
};

/** The lines to draw: each chosen joint on each chosen side. Colour and shape follow the side, so they stay put as chips are toggled. */
export function progressLines(series: ProgressSeries, joints: string[], sides: string[]): ProgressLine[] {
  return series.rows.flatMap((row, jointIndex) =>
    joints.includes(row.key)
      ? series.columns
          .map((column, columnIndex) => ({
            joint: row.key,
            jointLabel: row.label,
            jointIndex,
            column: column.key,
            columnLabel: column.label,
            dashed: columnIndex > 0,
          }))
          .filter((line) => sides.includes(line.column))
      : [],
  );
}

/** The value as the chart and tables print it: "95°" or "4/5". */
export const withUnit = (value: number, unit: string): string => `${value}${unit}`;

/** Lines over the form dates (`labels`), null = not recorded = a gap, never a zero. */
export function progressChartConfig(
  series: ProgressSeries,
  lines: ProgressLine[],
  labels: string[],
  palette: ProgressPalette,
  locale: string,
): ChartConfiguration<'line'> {
  const strength = series.unit === '/5';
  const times = series.entries.map((entry) => Date.parse(entry.filled_at));
  const values = lines.flatMap((line) =>
    series.entries.map((entry) => entry.values[line.joint]?.[line.column]).filter((v): v is number => v != null),
  );
  const low = Math.min(...values);
  const high = Math.max(...values);
  const padding = Math.max(2, Math.ceil((high - low) * 0.1));
  const fixed = strength || values.length === 0;

  return {
    type: 'line',
    plugins: [chartReadings(series.unit, palette.tick)],
    data: {
      datasets: lines.map((line) => {
        const color = palette.chart[(line.dashed ? 2 : 0) % palette.chart.length] ?? palette.tick;
        return {
          label: `${line.jointLabel} · ${line.columnLabel}`,
          data: series.entries.map((entry, index) => ({
            x: times[index],
            y: entry.values[line.joint]?.[line.column] ?? Number.NaN,
          })),
          borderColor: color,
          backgroundColor: color,
          pointBackgroundColor: color,
          pointBorderColor: color,
          pointStyle: jointShape(line.dashed ? 1 : 0),
          pointRadius: line.dashed ? 4 : 5,
          order: line.dashed ? 0 : 1,
          pointHoverRadius: 6,
          pointHitRadius: 12,
          borderDash: line.dashed ? [6, 4] : [],
          borderWidth: 2,
          tension: 0,
          spanGaps: false,
          clip: 8,
        };
      }),
    },
    options: {
      animation: false,
      responsive: true,
      maintainAspectRatio: false,
      locale,
      interaction: { mode: 'index', axis: 'x', intersect: false },
      layout: { padding: { top: 24, right: 12, bottom: 0, left: 6 } },
      scales: {
        y: {
          min: fixed ? series.min : Math.max(series.min, low - padding),
          max: fixed ? series.max : Math.min(series.max, high + padding),
          ticks: {
            ...(strength ? { stepSize: 1 } : { maxTicksLimit: 7, includeBounds: false }),
            padding: 8,
            color: palette.tick,
            font: { size: 12, weight: 500 },
            callback: (value) => withUnit(Number(value), series.unit),
          },
          grid: {
            color: palette.grid,
            lineWidth: 1,
            drawTicks: false,
          },
          border: { display: false },
        },
        x: {
          type: 'linear',
          min: times[0],
          max: times.at(-1),
          afterBuildTicks: (axis) => {
            axis.ticks = spacedTicks(times, axis.width, series.entries[0]?.date === series.entries.at(-1)?.date ? 110 : 64).map((value) => ({
              value,
            }));
          },
          grid: { color: palette.grid, drawTicks: false },
          border: { display: false },
          ticks: {
            maxRotation: 0,
            autoSkip: false,
            callback: (value) =>
              new Intl.DateTimeFormat(locale, {
                day: 'numeric',
                month: 'short',
                timeZone: 'UTC',
                ...(series.entries[0]?.date === series.entries.at(-1)?.date
                  ? {
                      hour: '2-digit',
                      minute: '2-digit',
                      timeZone: undefined,
                    }
                  : {}),
                ...(series.entries[0]?.date.slice(0, 4) !== series.entries.at(-1)?.date.slice(0, 4) ? { year: '2-digit' } : {}),
              }).format(
                series.entries[0]?.date === series.entries.at(-1)?.date
                  ? Number(value)
                  : Date.parse(series.entries[times.indexOf(Number(value))].date),
              ),
            color: palette.tick,
            font: { size: 12, weight: 600 },
            padding: 14,
          },
        },
      },
      plugins: {
        // The legend is real text above the chart (ProgressLegend).
        legend: { display: false },
        tooltip: {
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
          bodyColor: palette.tooltipText,
          borderColor: palette.tooltipBorder,
          borderWidth: 1,
          titleFont: { size: 12, weight: 600 },
          bodyFont: { size: 12, weight: 500 },
          callbacks: {
            title: (items) => labels[items[0]?.dataIndex] ?? '',
            label: (item) => `${item.dataset.label ?? ''}: ${item.parsed.y === null ? '' : withUnit(item.parsed.y, series.unit)}`,
          },
        },
      },
    },
  };
}
