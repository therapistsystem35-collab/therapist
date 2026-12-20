// @vitest-environment jsdom
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import type { ChartConfiguration } from 'chart.js';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { DonutPanel } from './DonutPanel';

// jsdom has no canvas; the chart wrapper has its own tests.
vi.mock('./ChartJs', () => ({ ChartJs: () => <canvas data-chart="" /> }));

let cleanup: (() => void) | null = null;

afterEach(() => {
  cleanup?.();
  cleanup = null;
});

async function mount(): Promise<HTMLElement> {
  (globalThis as { IS_REACT_ACT_ENVIRONMENT?: boolean }).IS_REACT_ACT_ENVIRONMENT = true;
  const container = document.createElement('div');
  document.body.append(container);
  const root = createRoot(container);
  cleanup = () => {
    root.unmount();
    container.remove();
  };
  await act(async () => {
    root.render(
      <DonutPanel
        config={{ type: 'doughnut', data: { labels: [], datasets: [] } } as ChartConfiguration}
        label="Expense Breakdown"
        centerLabel="Total Expenses"
        centerValue="$480.00"
        items={[{ label: 'Rent', value: '$400.00' }, { label: 'Supplies', value: '$80.00' }]}
      />,
    );
  });
  return container;
}

describe('DonutPanel', () => {
  it('shows the total in the hole', async () => {
    const root = await mount();

    expect(root.textContent).toContain('Total Expenses');
    expect(root.textContent).toContain('$480.00');
  });

  it('lists each slice with its amount, coloured by position', async () => {
    const root = await mount();
    const rows = [...root.querySelectorAll('li')];

    expect(rows.map((row) => row.textContent)).toEqual(['Rent$400.00', 'Supplies$80.00']);
    expect(rows[0].firstElementChild?.className).toContain('--chart-series-0');
    expect(rows[1].firstElementChild?.className).toContain('--chart-series-1');
  });
});
