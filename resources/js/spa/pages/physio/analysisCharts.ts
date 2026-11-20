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
  grid: string;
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
  peak_index?: number;
};

const axisGrid = { display: false };
const xAxis = { grid: axisGrid, border: { display: false } };
const plugins = { legend: { display: false }, title: { display: false } };

/** The Y axis of every chart: from zero, no border, the analysis grid colour, 6px tick padding. */
const yAxisFor = (palette: Palette) => ({
  beginAtZero: true,
  border: { display: false },
  grid: { color: palette.grid, drawTicks: false },
  ticks: { padding: 6 },
});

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
    grid: read('--chart-grid-strong'),
  };
}

export function statusChart(series: StatusSeries, palette: Palette): ChartConfiguration {
  const sparse = series.sparse === true;

  return {
    type: 'bar',
    data: {
      labels: series.labels ?? [],
      datasets: [
        { ...bar(t('physio.analysis_charts.completed'), series.completed, palette.completed, sparse), stack: 'status' },
        { ...bar(t('physio.analysis_charts.missed'), series.missed, palette.missed, sparse), stack: 'status' },
        { ...bar(t('physio.analysis_charts.cancelled'), series.cancelled, palette.cancelled, sparse), stack: 'status' },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      plugins,
      scales: {
        x: { ...xAxis, stacked: true },
        y: { ...yAxisFor(palette), stacked: true },
      },
    },
  };
}

/** Booking lead time: one volume-coloured series, named for the tooltip. */
export function leadTimeChart(series: CountSeries, palette: Palette): ChartConfiguration {
  return {
    type: 'bar',
    data: {
      labels: series.labels ?? [],
      datasets: [bar(t('physio.analysis_charts.bookings'), series.counts, palette.volume, false)],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins,
      scales: { x: xAxis, y: yAxisFor(palette) },
    },
  };
}

/** The unique tallest bar at full strength, the rest muted (a tie, or no appointments, marks none). */
function peakColor(palette: Palette) {
  return (ctx: ScriptableContext<'bar'>) => {
    const data = (ctx.chart.data.datasets[0]?.data ?? []) as number[];
    const value = ctx.parsed?.y ?? 0;
    const max = data.length > 0 ? Math.max(...data) : 0;
    const maxCount = data.filter((item) => item === max).length;

    return value === max && maxCount === 1 && max > 0 ? palette.volume : palette.volumeMuted;
  };
}

function peakBars(series: CountSeries, palette: Palette, topPadding: number): ChartConfiguration {
  return {
    type: 'bar',
    data: {
      labels: series.labels ?? [],
      datasets: [{
        data: numbers(series.counts),
        backgroundColor: peakColor(palette),
        borderRadius: 3,
        borderSkipped: false,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      ...(topPadding > 0 ? { layout: { padding: { top: topPadding } } } : {}),
      plugins,
      scales: { x: xAxis, y: yAxisFor(palette) },
    },
  };
}

/** Peak appointment hours. The top padding leaves room for the "Peak" label that PeakBarChart draws. */
export function peakChart(series: CountSeries, palette: Palette): ChartConfiguration {
  return peakBars(series, palette, 18);
}

/** Busiest days of the week: the same peak colouring, no label. */
export function busiestChart(series: CountSeries, palette: Palette): ChartConfiguration {
  return peakBars(series, palette, 0);
}

/** The bar PeakBarChart marks with "Peak": the API's `peak_index`, or -1 for none. */
export function peakIndexOf(series: CountSeries): number {
  return series.peak_index ?? -1;
}

export function openedClosedChart(series: CountSeries, palette: Palette): ChartConfiguration {
  const sparse = series.sparse === true;

  return {
    type: 'bar',
    data: {
      labels: series.labels ?? [],
      datasets: [
        bar(t('physio.analysis_charts.opened'), series.opened, palette.volume, sparse),
        bar(t('physio.analysis_charts.closed'), series.closed, palette.closed, sparse),
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins,
      scales: { x: xAxis, y: yAxisFor(palette) },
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
      scales: { x: xAxis, y: yAxisFor(palette) },
    },
  };
}
