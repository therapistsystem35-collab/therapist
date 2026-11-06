// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { reply } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { AnalyticsPage } from './Analytics';

/*
 * Characterisation test (UI standardization, Phase 0) for admin Analytics: the metadata request, the
 * per-section loading, and when filters take effect (a preset period at once, everything else on Apply).
 * jsdom has no canvas, so the Chart.js wrapper is replaced by a labelled placeholder; charts are not under test.
 */

vi.mock('@/components/common/canvas/charts/ChartJs', () => ({
  ChartJs: ({ role, 'aria-label': label }: { role?: string; 'aria-label'?: string }) => <div role={role} aria-label={label} data-chart="" />,
}));

const META = 'GET /admin/analytics';
const SECTION = 'GET /admin/analytics/sections/:key';

const meta = (extra: Record<string, unknown> = {}) => ({
  data: {
    summary: 'Last 30 days',
    cache: { label: 'Updated 2 min ago' },
    plans: [{ id: 'pl1', name: 'Pro' }],
    selected_therapist: '',
    sections: ['kpi_primary', 'kpi_secondary', 'revenue'],
    ...extra,
  },
});

const kpi = {
  data: {
    cards: [
      { key: 'therapists', label: 'Therapists', value: 42, suffix: '', change: { direction: 'up', label: '+5%' }, previous: 40, spark: null, trend_from: null, note: null, secondary: null },
    ],
  },
};

/** The KPI sections get cards; the others stay empty (their own layouts are not under test here). */
const sectionAnswer = (request: { url: string }) => (request.url.includes('kpi_') ? kpi : { data: null });

async function open(routes: Record<string, unknown> = {}) {
  const page = await renderPage(<AnalyticsPage />, {
    path: '/admin-dashboard/analytics',
    panel: 'admin',
    routes: {
      [META]: meta(),
      [SECTION]: sectionAnswer,
      'POST /admin-dashboard/exports/analytics': { status: 'queued', title: 'Export queued.' },
      ...routes,
    } as never,
  });
  await waitFor(() => hasText(page.root, '42'), 'the first KPI card');
  return page;
}

const base = { period: '30_days', date_from: '', date_to: '', compare: 1, plan: undefined, therapist: undefined };

describe('admin analytics: loading', () => {
  it('asks for the metadata with the default filters, then each section the metadata lists', async () => {
    const page = await open();

    expect(page.api.calls(META)).toHaveLength(1);
    expect(page.api.last(META)?.params).toEqual(base);
    await waitFor(() => page.api.calls(SECTION).length === 3, 'all three sections');
    expect(page.api.calls(SECTION).map((request) => request.url).sort()).toEqual([
      '/admin/analytics/sections/kpi_primary',
      '/admin/analytics/sections/kpi_secondary',
      '/admin/analytics/sections/revenue',
    ]);
    expect(page.api.calls(SECTION).every((request) => JSON.stringify(request.params) === JSON.stringify(base))).toBe(true);
    expect(page.meta().title).toBe('Analytics');
  });

  it('shows the summary and cache age from the metadata, and a link for every section', async () => {
    const page = await open();

    await waitFor(() => hasText(page.root, 'Last 30 days · Updated 2 min ago'));
    const nav = byRole(page.root, 'navigation', 'Analytics sections');
    expect(nav).not.toBeNull();
    expect(allByRole(nav as HTMLElement, 'link').map((link) => link.getAttribute('href'))).toEqual([
      '#aa-overview', '#aa-revenue', '#aa-growth', '#aa-engagement', '#aa-sessions', '#aa-channels', '#aa-therapists',
    ]);
  });

  it('shows a retryable error when the metadata fails, and loads again on retry', async () => {
    const page = await renderPage(<AnalyticsPage />, { path: '/admin-dashboard/analytics', panel: 'admin', routes: { [META]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    page.api.on(META, meta());
    page.api.on(SECTION, sectionAnswer);
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, '42'));
    expect(page.api.calls(META)).toHaveLength(2);
  });

  it('shows the server message, not the error screen, when the filters are rejected', async () => {
    const page = await renderPage(<AnalyticsPage />, { path: '/admin-dashboard/analytics', panel: 'admin', routes: { [META]: reply(422, { message: 'The date range is too long.' }) } });

    await waitFor(() => hasText(page.root, 'The date range is too long.'));
  });
});

describe('admin analytics: filters', () => {
  it('applies a preset period at once and reloads every section for it', async () => {
    const page = await open();
    await waitFor(() => page.api.calls(SECTION).length === 3);

    await press(byRole(page.root, 'radio', '7 days'));

    await waitFor(() => page.api.calls(META).length === 2, 'a second metadata request');
    expect(page.api.last(META)?.params).toEqual({ ...base, period: '7_days' });
    await waitFor(() => page.api.calls(SECTION).length === 6, 'the sections again');
  });

  it('holds the plan and comparison choices until Apply is pressed', async () => {
    const page = await open();

    await choose(byLabel(page.root, 'All plans') ?? byRole(page.root, 'combobox'), 'pl1');
    await press(byRole(page.root, 'checkbox', 'Compare with previous'));
    expect(page.api.calls(META)).toHaveLength(1);

    await press(byRole(page.root, 'button', 'Apply'));

    await waitFor(() => page.api.calls(META).length === 2, 'the filtered request');
    expect(page.api.last(META)?.params).toEqual({ ...base, plan: 'pl1', compare: 0 });
  });
});

describe('admin analytics: export', () => {
  it('queues the export with the applied filters as the export route expects them', async () => {
    const page = await open();

    await press(byRole(page.root, 'button', 'Export'));

    await waitFor(() => page.api.last('POST /admin-dashboard/exports/analytics'));
    expect(page.api.last('POST /admin-dashboard/exports/analytics')?.data).toEqual({ period: '30_days', compare: '1' });
  });
});
