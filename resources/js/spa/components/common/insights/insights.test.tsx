// @vitest-environment jsdom
import type { ChartConfiguration } from 'chart.js';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { byRole, hasText, press } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { BarList } from './BarList';
import { HeatmapTable, type HeatmapRow } from './HeatmapTable';
import { InsightCard } from './InsightCard';
import { ChartSlot, InsightRegion, InsightRow } from './InsightLayout';
import { InsightLegend } from './InsightLegend';
import { InsightStatGrid } from './InsightStatGrid';
import { InsightBanner, InsightSectionHeading, InsightSummary } from './InsightSummary';
import { ProgressRing } from './ProgressRing';

const built: ChartConfiguration[] = [];

class FakeChart {
  static defaults = { color: '', borderColor: '', font: { family: '' } };

  constructor(_canvas: HTMLCanvasElement, config: ChartConfiguration) {
    built.push(config);
  }

  destroy() {}
}

vi.mock('@/components/common/canvas/charts/loadChart', () => ({ loadChart: () => Promise.resolve(FakeChart) }));

afterEach(() => {
  built.length = 0;
});

describe('InsightCard', () => {
  it('is a named section with an eyebrow, a title, a tip that opens on click, and its slots in order', async () => {
    const page = await renderPage(
      <InsightCard
        eyebrow="Demand by hour"
        title="Peak appointment hours"
        tip={{ label: 'About peak appointment hours', text: 'Busiest start times, excluding cancelled appointments.' }}
        headerEnd={<span>End slot</span>}
        legend={<span>Legend slot</span>}
        summary={<span>Summary slot</span>}
        minHeight="chart"
      >
        <span>Body</span>
      </InsightCard>,
      { panel: 'physio' },
    );

    expect(byRole(page.root, 'region', 'Peak appointment hours')).not.toBeNull();
    expect(byRole(page.root, 'heading', 'Peak appointment hours')).not.toBeNull();
    expect(hasText(page.root, 'Demand by hour')).toBe(true);
    const text = page.root.textContent ?? '';
    expect(text.indexOf('Legend slot')).toBeLessThan(text.indexOf('Summary slot'));
    expect(text.indexOf('Summary slot')).toBeLessThan(text.indexOf('Body'));

    await press(byRole(page.root, 'button', 'About peak appointment hours'));
    expect(byRole(page.root, 'tooltip')?.textContent).toBe('Busiest start times, excluding cancelled appointments.');
  });

  it('works without an eyebrow or tip, and reserves the roomy income padding on request', async () => {
    const page = await renderPage(
      <InsightCard title="Revenue vs Expenses" density="roomy">
        Body
      </InsightCard>,
      { panel: 'physio' },
    );

    expect(byRole(page.root, 'region', 'Revenue vs Expenses')?.className).toContain('px-6');
    expect(byRole(page.root, 'button')).toBeNull();
  });
});

describe('InsightLegend, InsightSummary, InsightBanner and InsightSectionHeading', () => {
  it('prints swatch labels with counts and "·" separators', async () => {
    const page = await renderPage(
      <InsightLegend items={[{ swatch: 'completed', label: 'Completed', count: 12 }, { swatch: 'missed', label: 'Missed', count: '–' }, { swatch: 'cancelled', label: 'Cancelled' }]} />,
      { panel: 'physio' },
    );

    expect(page.root.textContent).toBe('Completed12·Missed–·Cancelled');
    expect(page.root.querySelector('.bg-\\(--chart-status-completed\\)')).not.toBeNull();
  });

  it('keeps a pending summary invisible and aria-hidden, and shows a ready one', async () => {
    const pending = await renderPage(<InsightSummary pending />, { panel: 'physio' });
    expect(pending.root.querySelector('p')?.getAttribute('aria-hidden')).toBe('true');
    pending.unmount();

    const ready = await renderPage(
      <InsightSummary>
        <strong>20%</strong> overall
      </InsightSummary>,
      { panel: 'physio' },
    );
    expect(ready.root.textContent).toBe('20% overall');
  });

  it('writes the key insight as a bold lead, a dash and the message, and a section heading', async () => {
    const page = await renderPage(
      <>
        <InsightBanner label="Key insight">Fridays are your busiest day.</InsightBanner>
        <InsightSectionHeading>For reference</InsightSectionHeading>
      </>,
      { panel: 'physio' },
    );

    expect(hasText(page.root, 'Key insight — Fridays are your busiest day.')).toBe(true);
    expect(byRole(page.root, 'heading', 'For reference')).not.toBeNull();
  });
});

describe('InsightRegion, InsightRow, ChartSlot and InsightStatGrid', () => {
  it('shows the skeleton overlay only while busy', async () => {
    const idle = await renderPage(<InsightRegion busyLabel="Loading">Content</InsightRegion>, { panel: 'physio' });
    expect(byRole(idle.root, 'status')).toBeNull();
    idle.unmount();

    const busy = await renderPage(
      <InsightRegion busy busyLabel="Loading">
        Content
      </InsightRegion>,
      { panel: 'physio' },
    );
    expect(byRole(busy.root, 'status')).not.toBeNull();
    expect(hasText(busy.root, 'Content')).toBe(true);
  });

  it('lays rows out wide, equal, single and income, and reserves chart heights', async () => {
    const page = await renderPage(
      <>
        <InsightRow layout="wide">
          <span data-row="wide" />
        </InsightRow>
        <InsightRow>
          <span data-row="equal" />
        </InsightRow>
        <InsightRow layout="single">
          <span data-row="single" />
        </InsightRow>
        <InsightRow layout="income">
          <span data-row="income" />
        </InsightRow>
        <ChartSlot height={200}>
          <canvas data-chart />
        </ChartSlot>
      </>,
      { panel: 'physio' },
    );
    const gridOf = (name: string) => page.root.querySelector(`[data-row="${name}"]`)?.parentElement?.className ?? '';

    expect(gridOf('wide')).toContain('65fr');
    expect(gridOf('equal')).toContain('@min-[52rem]:grid-cols-2');
    expect(gridOf('single')).not.toContain('@min-');
    expect(gridOf('income')).toContain('3fr');
    expect(page.root.querySelector('[data-chart]')?.parentElement?.className).toContain('h-[200px]');
  });

  it('lets a growing chart slot fill its card, keeping its height as the minimum', async () => {
    const page = await renderPage(
      <ChartSlot height={220} grow>
        <canvas data-chart />
      </ChartSlot>,
      { panel: 'physio' },
    );
    const classes = (page.root.querySelector('[data-chart]')?.parentElement?.className ?? '').split(/\s+/);

    expect(classes).toContain('flex-1');
    expect(classes).toContain('min-h-[220px]');
    expect(classes).not.toContain('h-[220px]');
  });

  it('spreads five stat cards in five columns, and blurs the cards under a lock', async () => {
    const page = await renderPage(
      <>
        <InsightStatGrid five>
          <span data-card />
        </InsightStatGrid>
        <InsightStatGrid locked={<div role="status" aria-label="Not included in your plan" />}>
          <span data-locked-card />
        </InsightStatGrid>
      </>,
      { panel: 'physio' },
    );

    expect(page.root.querySelector('[data-card]')?.parentElement?.className).toContain('grid-cols-5');
    const blurred = page.root.querySelector('[data-locked-card]')?.parentElement;
    expect(blurred?.className).toContain('blur-[3px]');
    expect(blurred?.getAttribute('aria-hidden')).toBe('true');
    expect(byRole(page.root, 'status', 'Not included in your plan')).not.toBeNull();
  });
});

describe('BarList', () => {
  it('lists rows with a link, a named bar, a value and a sub-line', async () => {
    const page = await renderPage(
      <BarList
        items={[
          { key: 'a', label: 'Wall slides', to: '/physio-dashboard/exercise-details?exercise=3', percent: 80, value: '12×', sub: '3 patients' },
          { key: 'b', label: 'Neck', percent: 40, value: '4', sub: 'cases' },
        ]}
      />,
      { panel: 'physio', path: '/physio-dashboard/analysis' },
    );

    expect(byRole(page.root, 'link', 'Wall slides')?.getAttribute('href')).toBe('/physio-dashboard/exercise-details?exercise=3');
    expect(byRole(page.root, 'progressbar', 'Wall slides')?.getAttribute('aria-valuenow')).toBe('80');
    expect(byRole(page.root, 'link', 'Neck')).toBeNull();
    expect(hasText(page.root, '12×')).toBe(true);
    expect(hasText(page.root, '3 patients')).toBe(true);
  });
});

describe('ProgressRing', () => {
  it('prints the label and caption and builds a doughnut filled to the value', async () => {
    const page = await renderPage(<ProgressRing value={62.5} label="62.5%" caption="Completion rate" />, { panel: 'physio' });

    expect(hasText(page.root, '62.5%')).toBe(true);
    expect(hasText(page.root, 'Completion rate')).toBe(true);
    expect(built).toHaveLength(1);
    expect(built[0].type).toBe('doughnut');
    expect(built[0].data.datasets[0].data).toEqual([62.5, 37.5]);
    expect(page.root.querySelector('canvas')?.getAttribute('aria-hidden')).toBe('true');
  });

  it('clamps the value into 0 to 100', async () => {
    const page = await renderPage(<ProgressRing value={140} label="100%" caption="Rate" />, { panel: 'physio' });

    expect(page.root.textContent).toContain('100%');
    expect(built[0].data.datasets[0].data).toEqual([100, 0]);
  });
});

describe('HeatmapTable', () => {
  const rows: HeatmapRow[] = [
    {
      day: 'Mon',
      cells: [
        { level: 3, sparse: false, text: '25%', title: '3 missed of 12', label: 'Mon 9am: 3 missed of 12, 25% no-show' },
        { level: 0, sparse: true, text: null, title: '1 missed of 2 — too few for a rate', label: 'Mon 10am: 1 missed of 2, too few for a rate' },
      ],
      total: { text: '—', sparse: true, title: '14 completed or missed this day', label: 'Mon total: 14 completed or missed, too few for a rate' },
    },
  ];

  it('draws an accessible table with a caption, hour columns, a total column, cell names and a colour key', async () => {
    const page = await renderPage(
      <HeatmapTable caption="No-show rate by weekday and start hour" dayHeading="Day" hours={['9am', '10am']} rows={rows} legend={{ label: 'No-show rate', low: 'Low', high: 'High', aria: 'No-show rate color scale' }} />,
      { panel: 'physio' },
    );

    expect(page.root.querySelector('caption')?.textContent).toBe('No-show rate by weekday and start hour');
    expect(page.root.querySelectorAll('thead th')).toHaveLength(4);
    const cells = page.root.querySelectorAll('tbody td');
    expect(cells[0].getAttribute('aria-label')).toBe('Mon 9am: 3 missed of 12, 25% no-show');
    expect(cells[0].getAttribute('title')).toBe('3 missed of 12');
    expect(cells[0].textContent).toBe('25%');
    expect(cells[0].className).toContain('--chart-noshow-3');
    expect(cells[1].className).toContain('repeating-linear-gradient');
    expect(cells[2].textContent).toBe('—');
    expect(byRole(page.root, 'group', 'No-show rate color scale')).not.toBeNull();
    expect(hasText(page.root, 'Low')).toBe(true);
    expect(hasText(page.root, 'High')).toBe(true);
  });
});
