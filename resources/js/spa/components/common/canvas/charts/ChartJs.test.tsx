// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import type { ChartConfiguration } from 'chart.js';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { ChartJs } from './ChartJs';

const TOKENS: Record<string, Record<string, string>> = {
  colored: { '--chart-tick': 'light-tick', '--chart-grid': 'light-grid' },
  dark: { '--chart-tick': 'dark-tick', '--chart-grid': 'dark-grid' },
};

const built: { color: string; borderColor: string }[] = [];
let destroyed = 0;

class FakeChart {
  static defaults = { color: '', borderColor: '' };

  constructor() {
    built.push({ ...FakeChart.defaults });
  }

  destroy() {
    destroyed++;
  }
}

vi.mock('./loadChart', () => ({ loadChart: () => Promise.resolve(FakeChart) }));
vi.mock('@/lib/theme/cssVar', () => ({
  cssVar: (name: string) => TOKENS[document.documentElement.getAttribute('data-theme') ?? 'colored']?.[name] ?? '',
}));

const config = { type: 'bar', data: { labels: [], datasets: [] } } as ChartConfiguration;
let cleanup: (() => void) | null = null;

afterEach(() => {
  cleanup?.();
  cleanup = null;
  built.length = 0;
  destroyed = 0;
  document.documentElement.removeAttribute('data-theme');
});

async function settle(): Promise<void> {
  await act(async () => {
    await new Promise((resolve) => setTimeout(resolve, 0));
  });
}

describe('ChartJs', () => {
  it('rebuilds the chart with the new theme colors when html[data-theme] switches', async () => {
    (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
    document.documentElement.setAttribute('data-theme', 'colored');
    const container = document.createElement('div');
    document.body.append(container);
    const root = createRoot(container);
    cleanup = () => {
      root.unmount();
      container.remove();
    };

    await act(async () => root.render(<ChartJs config={config} />));
    await settle();
    expect(built).toEqual([{ color: 'light-tick', borderColor: 'light-grid' }]);

    document.documentElement.setAttribute('data-theme', 'dark');
    await settle();
    await settle();

    expect(destroyed).toBe(1);
    expect(built).toEqual([
      { color: 'light-tick', borderColor: 'light-grid' },
      { color: 'dark-tick', borderColor: 'dark-grid' },
    ]);
  });
});
