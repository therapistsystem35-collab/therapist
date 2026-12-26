// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import type { TooltipItem } from 'chart.js';
import { incomeBreakdownChart, incomeSeriesChart } from './incomeCharts';

const rows = [
  { label: 'Nov', income: 100, expense: 40 },
  { label: 'Dec', income: 120, expense: 50 },
];

describe('income statement charts', () => {
  it('draws revenue and expenses as filled lines with the legend off and a fixed hover radius', () => {
    const config = incomeSeriesChart(rows);

    expect(config.type).toBe('line');
    expect(config.data.datasets).toHaveLength(2);
    expect(config.data.datasets[0]).toMatchObject({ fill: true, tension: 0.35, borderWidth: 2, pointRadius: 4, pointHoverRadius: 6 });
    expect(config.options?.plugins?.legend).toMatchObject({ display: false });
    expect(config.options?.scales?.x).toBeDefined();
    expect(config.options?.maintainAspectRatio).toBe(false);
  });

  it('uses smaller points past twelve periods', () => {
    const many = Array.from({ length: 13 }, (_, index) => ({ label: `P${index}`, income: 1, expense: 1 }));

    expect(incomeSeriesChart(many).data.datasets[0]).toMatchObject({ pointRadius: 2 });
  });

  it('formats ticks and tooltips as USD or LBP', () => {
    const usd = incomeSeriesChart(rows, { currency: 'USD', lbpRate: 89500 });
    const lbp = incomeSeriesChart(rows, { currency: 'LBP', lbpRate: 89500 });
    const tick = (config: typeof usd) => {
      const scale = config.options?.scales?.y as unknown as { ticks: { callback: (value: number) => string } };
      return scale.ticks.callback(2);
    };
    const tooltip = (config: typeof usd) => {
      const label = config.options?.plugins?.tooltip?.callbacks?.label as (item: TooltipItem<'line'>) => string;
      return label({ dataset: { label: 'Revenue' }, parsed: { y: 2 }, raw: 2 } as unknown as TooltipItem<'line'>);
    };

    expect(tick(usd)).toBe('$2.00');
    expect(tick(lbp)).toBe('179,000 L.L');
    expect(tooltip(usd)).toBe(' Revenue: $2.00');
    expect(tooltip(lbp)).toBe(' Revenue: 179,000 L.L');
  });

  it('draws the expense breakdown as a 68% doughnut with the legend off', () => {
    const config = incomeBreakdownChart([
      { category: 'Rent', total: 400 },
      { category: 'Supplies', total: 80 },
    ]);

    expect(config.type).toBe('doughnut');
    expect(config.data.labels).toEqual(['Rent', 'Supplies']);
    expect(config.data.datasets[0]).toMatchObject({ borderWidth: 2, hoverOffset: 4 });
    expect((config.options as { cutout?: string }).cutout).toBe('68%');
    expect(config.options?.plugins?.legend).toMatchObject({ display: false });
    expect(config.options?.maintainAspectRatio).toBe(false);
  });
});
