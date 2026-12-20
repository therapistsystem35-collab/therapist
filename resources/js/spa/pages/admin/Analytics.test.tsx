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
  it('asks for the metadata with the default filters, then only the sections of the open tab', async () => {
    const page = await open();

    expect(page.api.calls(META)).toHaveLength(1);
    expect(page.api.last(META)?.params).toEqual(base);
    await waitFor(() => page.api.calls(SECTION).length === 2, 'the overview sections');
    expect(page.api.calls(SECTION).map((request) => request.url).sort()).toEqual([
      '/admin/analytics/sections/kpi_primary',
      '/admin/analytics/sections/kpi_secondary',
    ]);
    expect(page.api.calls(SECTION).every((request) => JSON.stringify(request.params) === JSON.stringify(base))).toBe(true);
    expect(page.meta().title).toBe('Analytics');

    await press(byRole(page.root, 'tab', 'Revenue'));
    await waitFor(() => page.api.calls(SECTION).length === 3, 'the revenue section');
    expect(page.api.last(SECTION)?.url).toBe('/admin/analytics/sections/revenue');
    expect(page.location().search).toBe('?tab=revenue');
  });

  it('explains revenue metrics and bridge rows even when the API omits a hint', async () => {
    const names = { mrr: 'MRR', arr: 'ARR', net_new_mrr: 'Net new MRR', paying: 'Paying therapists', arpu: 'ARPU', nrr: 'Net revenue retention', revenue_churn: 'Revenue churn', trial_conversion: 'Trial to paid' };
    const revenue = {
      cards: Object.entries(names).map(([key, label]) => ({ key, label, value: 0, previous: null })),
      movements: { empty: true, totals: { new: 0, expansion: 0, reactivation: 0, contraction: 0, churn: 0 }, counts: { new: 0, reactivation: 0, churn: 0 } },
      retention: { opening_mrr: 0, paying_open: 0, nrr: null, grr: null, logo_churn: null },
      trial: { started: 0, rate: null }, cash: { amount: 0, refunded: 0 },
      plan_mix: { rows: [] }, cohorts: { rows: [], columns: [] },
    };
    const page = await open({ [SECTION]: (request: { url: string }) => request.url.endsWith('/revenue') ? { data: revenue } : sectionAnswer(request) });
    await press(byRole(page.root, 'tab', 'Revenue'));
    await waitFor(() => byRole(page.root, 'button', 'About MRR'));
    for (const label of [...Object.values(names), 'MRR movements', 'MRR bridge', 'Churn']) {
      expect(byRole(page.root, 'button', 'About ' + label), label).not.toBeNull();
    }
    await press(byRole(page.root, 'button', 'About MRR'));
    expect(byRole(page.root, 'tooltip')?.textContent).toContain('Monthly recurring revenue');
  });

  it('shows the summary, with the cache age behind an info button, and a tab for every group', async () => {
    const page = await open();

    await waitFor(() => hasText(page.root, 'Last 30 days'));
    expect(byRole(page.root, 'button', 'About the refresh time')).not.toBeNull();
    const tabs = allByRole(page.root, 'tab').map((tab) => tab.textContent);
    expect(tabs).toEqual(['Overview', 'Revenue', 'Growth & engagement', 'Usage', 'Therapists']);
    expect(byRole(page.root, 'tab', 'Overview')?.getAttribute('aria-selected')).toBe('true');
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
    await waitFor(() => page.api.calls(SECTION).length === 2);

    await press(byRole(page.root, 'radio', '7 days'));

    await waitFor(() => page.api.calls(META).length === 2, 'a second metadata request');
    expect(page.api.last(META)?.params).toEqual({ ...base, period: '7_days' });
    await waitFor(() => page.api.calls(SECTION).length === 4, 'the open tab again');
  });

  it('applies the plan and comparison choices at once, with no Apply button', async () => {
    const page = await open();
    expect(byRole(page.root, 'button', 'Apply')).toBeNull();

    await choose(byLabel(page.root, 'All plans') ?? byRole(page.root, 'combobox'), 'pl1');
    await waitFor(() => page.api.last(META)?.params?.plan === 'pl1', 'the plan request');
    await press(byRole(page.root, 'checkbox', 'Compare with previous'));

    await waitFor(() => page.api.last(META)?.params?.compare === 0, 'the comparison request');
    expect(page.api.last(META)?.params).toEqual({ ...base, plan: 'pl1', compare: 0 });
  });

  it('opens the custom range without asking for anything until the range is applied', async () => {
    const page = await open();
    await waitFor(() => page.api.calls(SECTION).length === 2);

    await press(byRole(page.root, 'radio', 'Custom'));

    expect(byRole(page.root, 'radio', 'Custom')?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(page.root, 'button', 'Apply')?.hasAttribute('disabled')).toBe(true);
    expect(page.api.calls(META)).toHaveLength(1);

    await press(byRole(page.root, 'button', 'Clear dates'));
    expect(byRole(page.root, 'radio', '30 days')?.getAttribute('aria-checked')).toBe('true');
    expect(page.api.calls(META)).toHaveLength(1);
  });

  it('clears every filter at once, back to the last 30 days', async () => {
    const page = await open();
    expect(byRole(page.root, 'button', 'Clear all')).toBeNull();

    await press(byRole(page.root, 'radio', '7 days'));
    await waitFor(() => page.api.last(META)?.params?.period === '7_days');
    await press(byRole(page.root, 'checkbox', 'Compare with previous'));
    await waitFor(() => page.api.last(META)?.params?.compare === 0);

    await press(byRole(page.root, 'button', 'Clear all'));
    await waitFor(() => page.api.last(META)?.params?.period === '30_days');
    expect(page.api.last(META)?.params).toEqual(base);
  });

  it('keeps the plan choices while the metadata reloads for a new filter', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await open();
    page.api.on(META, () => new Promise((resolve) => { release = resolve; }));

    await press(byRole(page.root, 'radio', '7 days'));
    await waitFor(() => page.api.calls(META).length === 2);

    expect((byLabel(page.root, 'All plans') ?? byRole(page.root, 'combobox'))?.querySelector('option[value="pl1"]')).not.toBeNull();
    release(meta());
  });
});

describe('admin analytics: subscription status', () => {
  const growth = {
    data: {
      status: { empty: false, total: 20, cancelled: 2, slices: [{ key: 'active', label: 'Active', color: 'teal', value: 10, percent: 50, filters: ['expiring'] }] },
    },
  };

  it('selects a status slice and clears it on a second press', async () => {
    const page = await open({
      [META]: meta({ sections: ['kpi_primary', 'growth'] }),
      [SECTION]: (request: { url: string }) => (request.url.endsWith('/growth') ? growth : sectionAnswer(request)),
    });
    await press(byRole(page.root, 'tab', 'Growth & engagement'));
    const slice = await waitFor(() => byRole(page.root, 'button', /^Active/), 'the status legend');

    expect(slice.getAttribute('aria-pressed')).toBeNull();
    await press(slice);
    expect(byRole(page.root, 'button', /^Active/)?.getAttribute('aria-pressed')).toBe('true');
    await press(byRole(page.root, 'button', /^Active/));
    expect(byRole(page.root, 'button', /^Active/)?.getAttribute('aria-pressed')).toBeNull();
    expect(hasText(page.root, '2 cancelled in this period')).toBe(true);
  });

  it('offers to show the filtered therapists, which opens that tab', async () => {
    const page = await open({
      [META]: meta({ sections: ['kpi_primary', 'growth', 'attention'] }),
      [SECTION]: (request: { url: string }) => (request.url.endsWith('/growth') ? growth : sectionAnswer(request)),
    });
    await press(byRole(page.root, 'tab', 'Growth & engagement'));
    await press(await waitFor(() => byRole(page.root, 'button', /^Active/), 'the status legend'));

    await press(byRole(page.root, 'button', 'Show in Therapists'));
    expect(byRole(page.root, 'tab', 'Therapists')?.getAttribute('aria-selected')).toBe('true');
  });
});

describe('admin analytics: parity details', () => {
  it('shows the note beside the change, "N failed" as text, and the plan filter label', async () => {
    const withNote = { data: { cards: [{ ...kpi.data.cards[0], note: 'Tracking started Sep 27, 2026.', secondary: { tone: 'negative', text: '3 failed' } }] } };
    const page = await open({ [SECTION]: (request: { url: string }) => (request.url.includes('kpi_') ? withNote : { data: null }) });

    expect(hasText(page.root, 'Tracking started Sep 27, 2026.')).toBe(true);
    expect(hasText(page.root, '+5%')).toBe(true);
    expect(hasText(page.root, '3 failed')).toBe(true);
    expect(hasText(page.root, 'Current plan')).toBe(true);
  });

  it('lists the top therapists with column headers and tones the attention reasons', async () => {
    const top = { data: { metrics: { sessions: { label: 'Sessions', rows: [{ therapist_id: 'e1', name: 'Dr. Maya', plan: 'Pro', value: 12 }] } } } };
    const attention = { data: { total: 2, rows: [
      { therapist_id: 'e1', name: 'Dr. Maya', plan: 'Pro', reason: 'in_grace', reason_label: 'In grace', reasons: ['in_grace'], extra: [], last_seen: null, ends_at: null },
      { therapist_id: 'e2', name: 'Dr. Lina', plan: 'Pro', reason: 'reminders_failing', reason_label: 'Reminders failing', reasons: ['reminders_failing'], extra: [], last_seen: null, ends_at: null },
    ] } };
    const page = await open({
      [META]: meta({ sections: ['kpi_primary', 'top', 'attention'] }),
      [SECTION]: (request: { url: string }) => (request.url.endsWith('/top') ? top : request.url.endsWith('/attention') ? attention : sectionAnswer(request)),
    });
    await press(byRole(page.root, 'tab', 'Therapists'));
    await waitFor(() => hasText(page.root, 'Reminders failing'), 'the attention rows');

    expect([...page.root.querySelectorAll('th')].map((cell) => cell.textContent)).toEqual(expect.arrayContaining(['#', 'Therapist', 'Plan', 'Sessions']));
    const badge = (label: string) => [...page.root.querySelectorAll('*')].find((el) => el.children.length === 0 && el.textContent === label);
    expect(badge('In grace')?.className).toMatch(/warning/);
    expect(badge('Reminders failing')?.className).toMatch(/destructive|danger/);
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
