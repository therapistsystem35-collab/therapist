import { t } from '@/lib/i18n/t';
import type { ChartConfiguration, ScriptableContext } from 'chart.js';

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
  grid: { color: 'rgba(0,0,0,0.06)', drawTicks: false },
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
  const styles = page ? window.getComputedStyle(page) : null;
  const read = (name: string, fallback: string) => styles?.getPropertyValue(name).trim() || fallback;

  return {
    volume: read('--chart-volume', '#1a6b9e'),
    volumeMuted: read('--chart-volume-muted', 'rgba(26, 107, 158, 0.42)'),
    volumeFill: read('--chart-volume-fill', 'rgba(26, 107, 158, 0.10)'),
    closed: read('--chart-closed', '#639922'),
    completed: read('--chart-status-completed', '#639922'),
    missed: read('--chart-status-missed', '#e24b4a'),
    cancelled: read('--chart-status-cancelled', '#cbd5e1'),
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

const INCOME_PALETTE = ['#1a6b9e', '#155a7f', '#f59e0b', '#e07b54', '#8b5cf6', '#ec4899', '#14b8a6', '#6366f1', '#f97316', '#84cc16'];

export function incomeSeriesChart(series: { label: string; income: number; expense: number }[]): ChartConfiguration {
  return {
    type: 'line',
    data: {
      labels: series.map((row) => row.label),
      datasets: [
        {
          label: t('physio.analysis_charts.revenue'),
          data: series.map((row) => Number(row.income) || 0),
          borderColor: '#1a6b9e',
          backgroundColor: 'rgba(26, 107, 158, 0.10)',
          fill: true,
          tension: 0.35,
          pointRadius: series.length <= 12 ? 4 : 2,
          borderWidth: 2,
        },
        {
          label: t('physio.analysis_charts.expenses'),
          data: series.map((row) => Number(row.expense) || 0),
          borderColor: '#e07b54',
          backgroundColor: 'rgba(224,123,84,0.08)',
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
      plugins,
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
        backgroundColor: rows.map((_, index) => INCOME_PALETTE[index % INCOME_PALETTE.length]),
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false }, title: { display: false } },
    },
  };
}
