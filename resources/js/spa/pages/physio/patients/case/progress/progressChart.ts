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
    tick: cssVar('--chart-tick'),
    muted: cssVar('--chart-text-muted'),
    tooltipBg: cssVar('--chart-tooltip-bg'),
    tooltipText: cssVar('--chart-tooltip-text'),
    tooltipBorder: cssVar('--chart-tooltip-border'),
  };
}

export type ProgressLine = { joint: string; jointLabel: string; jointIndex: number; column: string; columnLabel: string; dashed: boolean };

/** The lines to draw: each chosen joint on each chosen side. Colour and shape follow the joint's place in the series, so they stay put as chips are toggled. */
export function progressLines(series: ProgressSeries, joints: string[], sides: string[]): ProgressLine[] {
  return series.rows.flatMap((row, jointIndex) =>
    joints.includes(row.key)
      ? series.columns
          .map((column, columnIndex) => ({ joint: row.key, jointLabel: row.label, jointIndex, column: column.key, columnLabel: column.label, dashed: columnIndex > 0 }))
          .filter((line) => sides.includes(line.column))
      : [],
  );
}

/** The value as the chart and tables print it: "95°" or "4/5". */
export const withUnit = (value: number, unit: string): string => `${value}${unit}`;

/** Lines over the form dates (`labels`), null = not recorded = a gap, never a zero. */
export function progressChartConfig(series: ProgressSeries, lines: ProgressLine[], labels: string[], palette: ProgressPalette, locale: string): ChartConfiguration<'line'> {
  const strength = series.max - series.min <= 10;

  return {
    type: 'line',
    data: {
      labels,
      datasets: lines.map((line) => {
        const color = palette.chart[line.jointIndex % palette.chart.length] ?? palette.tick;
        return {
          label: `${line.jointLabel} · ${line.columnLabel}`,
          data: series.entries.map((entry) => entry.values[line.joint]?.[line.column] ?? null),
          borderColor: color,
          backgroundColor: color,
          pointBackgroundColor: color,
          pointBorderColor: color,
          pointStyle: jointShape(line.jointIndex),
          pointRadius: 4,
          pointHoverRadius: 6,
          pointHitRadius: 12,
          borderDash: line.dashed ? [5, 4] : [],
          borderWidth: 2,
          tension: 0.2,
          spanGaps: false,
          clip: 8,
        };
      }),
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      locale,
      interaction: { mode: 'nearest', intersect: true },
      layout: { padding: { top: 6, right: 8, bottom: 0, left: 6 } },
      scales: {
        y: {
          min: series.min,
          max: series.max,
          ticks: { ...(strength ? { stepSize: 1 } : {}), padding: 8, color: palette.tick, font: { size: 11, weight: 500 }, callback: (value) => withUnit(Number(value), series.unit) },
          grid: { color: palette.grid, lineWidth: 1, drawTicks: false },
          border: { display: false },
        },
        x: {
          grid: { display: false },
          border: { display: false },
          ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 8, color: palette.tick, font: { size: 11, weight: 600 }, padding: 6 },
        },
      },
      plugins: {
        // The legend is real text under the chart (ProgressLegend).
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
          bodyColor: palette.muted,
          borderColor: palette.tooltipBorder,
          borderWidth: 1,
          titleFont: { size: 12, weight: 600 },
          bodyFont: { size: 12, weight: 500 },
          callbacks: { label: (item) => `${item.dataset.label ?? ''}: ${item.parsed.y === null ? '' : withUnit(item.parsed.y, series.unit)}` },
        },
      },
    },
  };
}
