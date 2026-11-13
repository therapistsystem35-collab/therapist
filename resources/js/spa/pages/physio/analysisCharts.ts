import { t } from '@/lib/i18n/t';
import type { ChartConfiguration, ScriptableContext } from 'chart.js';
import { cssVar, withHexAlpha } from '../../lib/theme/cssVar';

export type Palette = {
  volume: string;
  volumeMuted: string;
  volumeFill: string;
  closed: string;
  completed: string;
  missed: string;
  cancelled: string;
};

type StatusSeries = {
  labels?: string[];
  completed?: number[];
  missed?: number[];
  cancelled?: number[];
  sparse?: boolean;
};

type CountSeries = {
  labels?: string[];
  counts?: number[];
  opened?: number[];
  closed?: number[];
  sent?: number[];
  sparse?: boolean;
};

const axisGrid = { display: false };
const yAxis = {
  beginAtZero: true,
  border: { display: false },
  grid: { drawTicks: false },
  ticks: { padding: 6 },
};
const xAxis = { grid: axisGrid, border: { display: false } };
const plugins = { legend: { display: false }, title: { display: false } };

function numbers(values?: number[]): number[] {
  return (values ?? []).map((value) => Number(value) || 0);
}

function bar(label: string, values: number[] | undefined, color: string, sparse: boolean) {
  const dataset: {
    label: string;
    data: number[];
    backgroundColor: string;
    borderRadius: number;
    borderSkipped: false;
    stack?: string;
    maxBarThickness?: number;
  } = {
    label,
    data: numbers(values),
    backgroundColor: color,
    borderRadius: 3,
    borderSkipped: false,
  };

  if (sparse) {
    dataset.maxBarThickness = 48;
  }

  return dataset;
}

export function readPalette(page: Element | null): Palette {
  const read = (name: string) => cssVar(name, page);
  const volume = read('--chart-volume');

  return {
    volume,
    volumeMuted: withHexAlpha(volume, 0.42),
    volumeFill: withHexAlpha(volume, 0.1),
    closed: read('--chart-closed'),
    completed: read('--chart-status-completed'),
    missed: read('--chart-status-missed'),
    cancelled: read('--chart-status-cancelled'),
  };
}

export function statusChart(series: StatusSeries, palette: Palette): ChartConfiguration {
  const sparse = series.sparse === true;

  return {
    type: 'bar',
    data: {
      labels: series.labels ?? [],
      datasets: [
        { ...bar('Completed', series.completed, palette.completed, sparse), stack: 'status' },
        { ...bar('Missed', series.missed, palette.missed, sparse), stack: 'status' },
        { ...bar('Cancelled', series.cancelled, palette.cancelled, sparse), stack: 'status' },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins,
      scales: {
        x: { ...xAxis, stacked: true },
        y: { ...yAxis, stacked: true },
      },
    },
  };
}

export function countChart(label: string, series: CountSeries, color: string): ChartConfiguration {
  return {
    type: 'bar',
    data: {
      labels: series.labels ?? [],
      datasets: [bar(label, series.counts, color, false)],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins,
      scales: { x: xAxis, y: yAxis },
    },
  };
}

export function peakChart(series: CountSeries, palette: Palette): ChartConfiguration {
  const counts = numbers(series.counts);

  return {
    type: 'bar',
    data: {
      labels: series.labels ?? [],
      datasets: [{
        data: counts,
        backgroundColor: (ctx: ScriptableContext<'bar'>) => {
          const data = (ctx.chart.data.datasets[0]?.data ?? []) as number[];
          const value = ctx.parsed?.y ?? 0;
          const max = data.length > 0 ? Math.max(...data) : 0;
          const maxCount = data.filter((item) => item === max).length;

          return value === max && maxCount === 1 && max > 0 ? palette.volume : palette.volumeMuted;
        },
        borderRadius: 3,
        borderSkipped: false,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      layout: { padding: { top: 18 } },
      plugins,
      scales: { x: xAxis, y: yAxis },
    },
  };
}

export function openedClosedChart(series: CountSeries, palette: Palette): ChartConfiguration {
  const sparse = series.sparse === true;

  return {
    type: 'bar',
    data: {
      labels: series.labels ?? [],
      datasets: [
        bar('Opened', series.opened, palette.volume, sparse),
        bar('Closed', series.closed, palette.closed, sparse),
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins,
      scales: { x: xAxis, y: yAxis },
    },
  };
}

export function remindersChart(series: CountSeries, palette: Palette): ChartConfiguration {
  return {
    type: 'line',
    data: {
      labels: series.labels ?? [],
      datasets: [{
        label: t('physio.analysis_charts.reminders_sent'),
        data: numbers(series.sent),
        borderColor: palette.volume,
        backgroundColor: palette.volumeFill,
        fill: true,
        tension: 0.4,
        pointRadius: 3,
        borderWidth: 2,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins,
      scales: { x: xAxis, y: yAxis },
    },
  };
}

type ActivitySeries = {
  labels?: string[];
  counts?: number[];
  cumulative?: number[];
  peak_index?: number;
};

/** Cumulative morning appointments (8am–12pm), activity-timeline style. */
export function activityChart(series: ActivitySeries, palette: Palette): ChartConfiguration {
  const counts = numbers(series.counts);
  const cumulative = numbers(series.cumulative);
  const peakIndex = series.peak_index ?? -1;
  const lastIndex = Math.max(cumulative.length - 1, 0);

  return {
    type: 'line',
    data: {
      labels: series.labels ?? [],
      datasets: [{
        label: t('physio.analysis_charts.cumulative_appointments'),
        data: cumulative,
        borderColor: palette.volume,
        backgroundColor: palette.volumeFill,
        fill: true,
        tension: 0.35,
        borderWidth: 2,
        pointRadius: counts.map((count, index) => {
          if (index === peakIndex && count > 0) return 5;
          if (index === lastIndex && cumulative[index]! > 0) return 4;
          return count > 0 ? 3 : 2;
        }),
        pointHoverRadius: 6,
        pointBackgroundColor: counts.map((count, index) => {
          if (index === peakIndex && count > 0) return palette.missed;
          return count > 0 ? palette.volume : 'transparent';
        }),
        pointBorderColor: counts.map((count, index) => {
          if (index === peakIndex && count > 0) return palette.missed;
          return palette.volume;
        }),
        pointBorderWidth: 2,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      layout: { padding: { top: 8, right: 8 } },
      plugins,
      scales: {
        x: xAxis,
        y: { ...yAxis, ticks: { ...yAxis.ticks, precision: 0 } },
      },
    },
  };
}

const INCOME_EXTRA_COLORS = ['#f59e0b', '#f97316', '#8b5cf6', '#d946ef', '#14b8a6', '#6366f1', '#0ea5e9', '#84cc16'];

function incomeColors(): string[] {
  return [cssVar('--brand'), cssVar('--brand-deep'), ...INCOME_EXTRA_COLORS];
}

const incomeLegend = { position: 'bottom' as const, labels: { boxWidth: 10, padding: 10, font: { size: 11 } } };

export function incomeSeriesChart(series: { label: string; income: number; expense: number }[]): ChartConfiguration {
  return {
    type: 'line',
    data: {
      labels: series.map((row) => row.label),
      datasets: [
        {
          label: t('physio.analysis_charts.revenue'),
          data: series.map((row) => Number(row.income) || 0),
          borderColor: cssVar('--brand'),
          backgroundColor: withHexAlpha(cssVar('--brand'), 0.1),
          fill: true,
          tension: 0.35,
          pointRadius: series.length <= 12 ? 4 : 2,
          borderWidth: 2,
        },
        {
          label: t('physio.analysis_charts.expenses'),
          data: series.map((row) => Number(row.expense) || 0),
          borderColor: cssVar('--chart-amber'),
          backgroundColor: withHexAlpha(cssVar('--chart-amber'), 0.08),
          fill: true,
          tension: 0.35,
          pointRadius: series.length <= 12 ? 4 : 2,
          borderWidth: 2,
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins: { legend: incomeLegend, title: { display: false } },
      scales: { x: xAxis, y: yAxis },
    },
  };
}

export function incomeBreakdownChart(rows: { category: string; total: number }[]): ChartConfiguration {
  return {
    type: 'doughnut',
    data: {
      labels: rows.map((row) => row.category),
      datasets: [{
        data: rows.map((row) => Number(row.total) || 0),
        backgroundColor: rows.map((_, index) => incomeColors()[index % (INCOME_EXTRA_COLORS.length + 2)]),
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: incomeLegend, title: { display: false } },
    },
  };
}
