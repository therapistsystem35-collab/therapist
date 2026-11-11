import { describe, expect, it } from 'vitest';
import { activityChart, peakChart, type Palette } from './analysisCharts';

const palette: Palette = {
  volume: 'volume',
  volumeMuted: 'volume-muted',
  volumeFill: 'volume-fill',
  closed: 'closed',
  completed: 'completed',
  missed: 'missed',
  cancelled: 'cancelled',
};

/** Runs the scriptable bar color for every bar, the way Chart.js does while drawing. */
function barColors(counts: number[]): string[] {
  const config = peakChart({ labels: counts.map((_, hour) => `${hour}:00`), counts }, palette);
  const dataset = config.data.datasets[0];
  const color = dataset.backgroundColor as (ctx: unknown) => string;
  const chart = { data: { datasets: [{ data: dataset.data }] } };

  return counts.map((value) => color({ chart, parsed: { y: value } }));
}

describe('peak appointment hours chart', () => {
  it('highlights the single busiest hour with the volume color and mutes the rest', () => {
    expect(barColors([1, 4, 2])).toEqual(['volume-muted', 'volume', 'volume-muted']);
  });

  it('highlights nothing when the busiest hour is tied', () => {
    expect(barColors([3, 1, 3])).toEqual(['volume-muted', 'volume-muted', 'volume-muted']);
  });

  it('highlights nothing when there were no appointments', () => {
    expect(barColors([0, 0, 0])).toEqual(['volume-muted', 'volume-muted', 'volume-muted']);
  });

  it('marks the peak through bar colors, not a drawn label', () => {
    const config = peakChart({ labels: ['9:00'], counts: [2] }, palette);

    expect(config.type).toBe('bar');
    expect(config.plugins ?? []).toEqual([]);
  });
});

describe('morning appointment activity chart', () => {
  it('plots the cumulative series as a filled line and marks the peak hour', () => {
    const config = activityChart({
      labels: ['8am', '9am', '10am', '11am', '12pm'],
      counts: [1, 0, 4, 2, 0],
      cumulative: [1, 1, 5, 7, 7],
      peak_index: 2,
    }, palette);
    const dataset = config.data.datasets[0] as {
      data: number[];
      pointBackgroundColor: string[];
      pointRadius: number[];
    };

    expect(config.type).toBe('line');
    expect(dataset.data).toEqual([1, 1, 5, 7, 7]);
    expect(dataset.pointBackgroundColor).toEqual(['volume', 'transparent', 'missed', 'volume', 'transparent']);
    expect(dataset.pointRadius).toEqual([3, 2, 5, 3, 4]);
  });
});
