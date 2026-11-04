import { describe, expect, it } from 'vitest';
import { peakChart, type Palette } from './analysisCharts';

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
