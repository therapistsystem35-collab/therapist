// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { funnelText, niceCeil, sliceToken, sparkValues, whatsappChart } from './analyticsCharts';
import type { FunnelStep, WhatsAppSeries } from '@/lib/api/admin/analytics';

const STEPS: FunnelStep[] = [
  { label: 'Leads', value: 100, conversion: null, of_first: null },
  { label: 'Signed up', value: 40, conversion: 40, of_first: 40 },
  { label: 'Paying', value: 10, conversion: 25, of_first: 10 },
];

describe('niceCeil', () => {
  it('rounds up to a round axis limit', () => {
    expect(niceCeil(110)).toBe(200);
    expect(niceCeil(2300)).toBe(2500);
    expect(niceCeil(1)).toBe(1);
  });
});

describe('sparkValues', () => {
  const spark = { labels: ['a', 'b', 'c'], values: [1, null, 2] };

  it('draws the running total of an event metric', () => {
    expect(sparkValues({ spark })).toEqual([1, 1, 3]);
  });

  it('draws the level of a state metric', () => {
    expect(sparkValues({ kind: 'state', spark })).toEqual([1, 0, 2]);
  });
});

describe('funnelText', () => {
  it('shows only the count on the first step', () => {
    expect(funnelText(STEPS, 0, false)).toBe('100');
  });

  it('keeps the count and conversion on a narrow chart', () => {
    expect(funnelText(STEPS, 2, true)).toBe('10  ·  25%');
  });

  it('adds the share of the first step from the third step on', () => {
    expect(funnelText(STEPS, 1, false)).not.toContain('leads');
    expect(funnelText(STEPS, 2, false)).toContain('leads');
  });
});

describe('sliceToken', () => {
  it('maps the server color names to chart tokens', () => {
    expect(sliceToken('teal-soft')).toBe('--chart-teal-soft');
    expect(sliceToken('red')).toBe('--chart-danger');
  });
});

describe('whatsappChart', () => {
  const series: WhatsAppSeries = {
    empty: false,
    labels: ['Mon'],
    unit: 'day',
    delivery_tracked: false,
    stats: { success_rate: null, total: 0, failed: 0 },
    groups: { all: { sent: [1], delivered: [null], failed: [0] }, activation: { sent: [9], delivered: [null], failed: [0] } },
  };

  it('leaves out the delivered series when receipts are not tracked', () => {
    expect(whatsappChart(series, 'all').data.datasets).toHaveLength(2);
    expect(whatsappChart({ ...series, delivery_tracked: true }, 'all').data.datasets).toHaveLength(3);
  });

  it('draws the chosen group and falls back to all', () => {
    expect(whatsappChart(series, 'activation').data.datasets[0].data).toEqual([9]);
    expect(whatsappChart(series, 'gone').data.datasets[0].data).toEqual([1]);
  });
});
