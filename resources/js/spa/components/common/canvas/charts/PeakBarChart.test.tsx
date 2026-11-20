// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import type { Chart, ChartConfiguration } from 'chart.js';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { PeakBarChart, placePeakLabel } from './PeakBarChart';

const built: ChartConfiguration[] = [];

class FakeChart {
  static defaults = { color: '', borderColor: '', font: { family: '' } };

  constructor(_canvas: HTMLCanvasElement, config: ChartConfiguration) {
    built.push(config);
  }

  destroy() {}
}

vi.mock('./loadChart', () => ({ loadChart: () => Promise.resolve(FakeChart) }));

const config = { type: 'bar', data: { labels: ['9am', '10am'], datasets: [{ data: [2, 5] }] } } as ChartConfiguration;
let cleanup: (() => void) | null = null;

afterEach(() => {
  cleanup?.();
  cleanup = null;
  built.length = 0;
});

async function mount(peakIndex: number): Promise<HTMLElement> {
  (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  const container = document.createElement('div');
  document.body.append(container);
  const root = createRoot(container);
  cleanup = () => {
    root.unmount();
    container.remove();
  };
  await act(async () => {
    root.render(<PeakBarChart config={config} peakIndex={peakIndex} label="Peak" lazy={false} />);
    await new Promise((resolve) => setTimeout(resolve, 0));
  });

  return container;
}

function chartWith(bar: { x: number; y: number } | undefined): Chart {
  return { canvas: { offsetLeft: 10, offsetTop: 4 }, getDatasetMeta: () => ({ data: [bar, bar] }) } as unknown as Chart;
}

describe('PeakBarChart', () => {
  it('hands Chart.js the page config plus a peak-label plugin, and draws a hidden left-to-right "Peak" label', async () => {
    const container = await mount(1);
    const label = container.querySelector('span');

    expect(built).toHaveLength(1);
    expect(built[0].plugins?.some((plugin) => plugin.id === 'peakLabel')).toBe(true);
    expect(built[0].data).toBe(config.data);
    expect(label?.textContent).toBe('Peak');
    expect(label?.getAttribute('dir')).toBe('ltr');
    expect(label?.hidden).toBe(true);
  });

  it('shows the label above the peak bar after a draw, and hides it again when there is no bar', async () => {
    const container = await mount(1);
    const label = container.querySelector('span') as HTMLElement;
    const plugin = built[0].plugins?.find((entry) => entry.id === 'peakLabel') as unknown as { afterDatasetsDraw: (chart: Chart) => void };
    const draw = (chart: Chart) => plugin.afterDatasetsDraw(chart);

    draw(chartWith({ x: 50, y: 30 }));
    expect(label.hidden).toBe(false);
    expect(label.style.left).toBe('60px');
    expect(label.style.top).toBe('26px');

    draw(chartWith(undefined));
    expect(label.hidden).toBe(true);
  });

  it('marks no bar when the peak index is negative', () => {
    const label = document.createElement('span');

    placePeakLabel(label, chartWith({ x: 1, y: 1 }), -1);
    expect(label.hidden).toBe(true);
    expect(() => placePeakLabel(null, chartWith({ x: 1, y: 1 }), 0)).not.toThrow();
  });
});
