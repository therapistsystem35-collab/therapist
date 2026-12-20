// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { busiestChart, leadTimeChart, openedClosedChart, peakChart, peakIndexOf, remindersChart, statusChart, type Palette } from './analysisCharts';

const palette: Palette = {
  volume: 'volume',
  volumeMuted: 'volume-muted',
  volumeFill: 'volume-fill',
  closed: 'closed',
  completed: 'completed',
  missed: 'missed',
  cancelled: 'cancelled',
  grid: 'grid',
};

type BarDataset = { label?: string; data: number[]; backgroundColor: unknown; maxBarThickness?: number; stack?: string };
const datasets = (config: { data: { datasets: unknown[] } }) => config.data.datasets as BarDataset[];
const yScale = (config: { options?: { scales?: unknown } }) => ((config.options ?? {}).scales as { y: { grid: { color: string }; beginAtZero: boolean } }).y;

/** Runs the scriptable bar color for every bar, the way Chart.js does while drawing. */
function barColors(build: typeof peakChart, counts: number[]): string[] {
  const config = build({ labels: counts.map((_, hour) => `${hour}:00`), counts }, palette);
  const dataset = config.data.datasets[0];
  const color = dataset.backgroundColor as (ctx: unknown) => string;
  const chart = { data: { datasets: [{ data: dataset.data }] } };

  return counts.map((value) => color({ chart, parsed: { y: value } }));
}

describe.each([
  ['peak appointment hours', peakChart],
  ['busiest days', busiestChart],
])('%s chart', (_name, build) => {
  it('highlights the single busiest bar with the volume color and mutes the rest', () => {
    expect(barColors(build, [1, 4, 2])).toEqual(['volume-muted', 'volume', 'volume-muted']);
  });

  it('highlights nothing when the busiest bar is tied', () => {
    expect(barColors(build, [3, 1, 3])).toEqual(['volume-muted', 'volume-muted', 'volume-muted']);
  });

  it('highlights nothing when there were no appointments', () => {
    expect(barColors(build, [0, 0, 0])).toEqual(['volume-muted', 'volume-muted', 'volume-muted']);
  });

  it('is a bar chart on the analysis grid colour, with no drawn label', () => {
    const config = build({ labels: ['9:00'], counts: [2] }, palette);

    expect(config.type).toBe('bar');
    expect(config.plugins ?? []).toEqual([]);
    expect(yScale(config).grid.color).toBe('grid');
    expect(yScale(config).beginAtZero).toBe(true);
  });
});

describe('the Peak label', () => {
  it('leaves room above the peak hours bars, and none above the busiest days', () => {
    expect(peakChart({ counts: [1] }, palette).options?.layout).toEqual({ padding: { top: 18 } });
    expect(busiestChart({ counts: [1] }, palette).options?.layout).toBeUndefined();
  });

  it('takes the marked bar from the API peak_index, and none when it is missing', () => {
    expect(peakIndexOf({ peak_index: 3 })).toBe(3);
    expect(peakIndexOf({ peak_index: -1 })).toBe(-1);
    expect(peakIndexOf({})).toBe(-1);
  });
});

describe('translated dataset labels', () => {
  it('names the status stack Completed, Missed and Cancelled, and thins sparse bars', () => {
    const config = statusChart({ labels: ['Oct'], completed: [3], missed: [1], cancelled: [0], sparse: true }, palette);

    expect(datasets(config).map((dataset) => dataset.label)).toEqual(['Completed', 'Missed', 'Cancelled']);
    expect(datasets(config).map((dataset) => dataset.backgroundColor)).toEqual(['completed', 'missed', 'cancelled']);
    expect(datasets(config).every((dataset) => dataset.stack === 'status' && dataset.maxBarThickness === 48)).toBe(true);
    expect(yScale(config).grid.color).toBe('grid');
  });

  it('names the cases series Opened and Closed', () => {
    const config = openedClosedChart({ labels: ['Oct'], opened: [4], closed: [2] }, palette);

    expect(datasets(config).map((dataset) => dataset.label)).toEqual(['Opened', 'Closed']);
    expect(datasets(config).map((dataset) => dataset.backgroundColor)).toEqual(['volume', 'closed']);
  });

  it('names the lead time series Bookings and the reminders line Reminders sent', () => {
    expect(datasets(leadTimeChart({ labels: ['Same day'], counts: [5] }, palette))[0].label).toBe('Bookings');
    expect(datasets(remindersChart({ labels: ['Oct 1'], sent: [2] }, palette))[0].label).toBe('Reminders sent');
  });
});
