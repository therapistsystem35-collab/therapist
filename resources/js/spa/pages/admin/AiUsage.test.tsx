// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reply, type RecordedRequest } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { AiUsage, AiUsageRequestRow } from '../../lib/api/admin/aiUsage';
import { toast } from '../../lib/toast/toast';
import { AiUsagePage } from './AiUsage';

vi.mock('@/components/common/canvas/charts/ChartJs', () => ({ ChartJs: () => <div data-chart="" /> }));
vi.mock('../../lib/toast/toast', () => ({ toast: vi.fn() }));

const LIST = 'GET /admin/ai-usage';

const request = (id: string, extra: Partial<AiUsageRequestRow> = {}): AiUsageRequestRow => ({
  id,
  created_at: 'Nov 5, 10:00',
  created_at_full: '2026-11-05 10:00:00',
  therapist_name: 'Dr. Maya Saab',
  label: 'request_1',
  label_display: 'Clinical tools',
  status: 'success',
  status_display: 'Success',
  model: 'gpt-4o-mini',
  prompt_tokens: 1200,
  completion_tokens: 300,
  total_tokens: 1500,
  duration_ms: 2100,
  duration_label: '2.1 s',
  ...extra,
});

function usage(extra: Partial<AiUsage['data']> = {}, total = 2): AiUsage {
  const hasData = (extra.requests ?? [request('r1')]).length > 0;
  return {
    data: {
      summary: { request_count: 2, success_count: 1, failed_count: 1, prompt_tokens: 2400, completion_tokens: 600, total_tokens: 3000, therapist_count: 1, request_trend: '+50%', request_trend_up: true, token_trend: '-10%', token_trend_up: false },
      charts: {
        daily_tokens: { has_data: hasData, labels: ['Nov 5'], prompt: [2400], completion: [600], total: [3000], requests: [2] },
        label_split: { has_data: hasData, donut_data: [{ label: 'Clinical tools', value: 3000, color: 'var(--chart-1)' }] },
      },
      requests: [request('r1'), request('r2', { status: 'failed', status_display: 'Failed', total_tokens: 1500 })],
      has_any_requests: true,
      cache: { seconds: 300, label: 'Cached for 5 minutes' },
      filters: { period: 'monthly', date_from: '', date_to: '', label: 'all', status: 'all', has_active_filters: false },
      period_label: 'This month',
      ...extra,
    },
    meta: { total, per_page: 20, current_page: 1, last_page: Math.max(1, Math.ceil(total / 20)) },
  };
}

const open = (answer: unknown = usage()) => renderPage(<AiUsagePage />, { path: '/admin-dashboard/ai-usage', panel: 'admin', routes: { [LIST]: answer } });

async function loaded(answer?: unknown) {
  const page = await open(answer);
  await waitFor(() => hasText(page.root, 'gpt-4o-mini'), 'the requests');
  return page;
}

/** The range's date pickers are named by their field label ("From", "To"). */
async function pickDay(root: HTMLElement, field: 'From' | 'To', index: number) {
  const label = Array.from(root.querySelectorAll('label')).find((element) => element.textContent?.trim() === field);
  await press(label ? root.ownerDocument.getElementById(label.htmlFor) : null);
  const calendar = await waitFor(() => byRole(root, 'dialog'), 'the calendar');
  await press(allByRole(calendar, 'button', /\d{4}$/)[index]);
}

beforeEach(() => vi.mocked(toast).mockClear());

describe('AiUsagePage', () => {
  it('shows the summary, the charts and the requests for this month', async () => {
    const page = await loaded();

    expect(page.api.calls(LIST)[0].params).toEqual({ period: 'monthly', date_from: '', date_to: '', label: 'all', status: 'all', page: 1 });
    expect(hasText(page.root, 'Total tokens3,000-10%')).toBe(true);
    expect(hasText(page.root, 'Successful11 failed')).toBe(true);
    expect(page.root.querySelectorAll('[data-chart]')).toHaveLength(3);
    expect(hasText(page.root, '2 requests')).toBe(true);
    expect(hasText(page.root, 'Refreshes every 5 minutes')).toBe(true);
    expect(hasText(page.root, 'Showing This month')).toBe(true);
  });

  it('filters by request type and status from the first page', async () => {
    const page = await loaded();

    await choose(byLabel(page.root, 'Request'), 'request_2');
    await waitFor(() => page.api.last(LIST)?.params?.label === 'request_2');
    await choose(byLabel(page.root, 'Status'), 'failed');

    await waitFor(() => page.api.last(LIST)?.params?.status === 'failed');
    expect(page.api.last(LIST)?.params).toMatchObject({ label: 'request_2', status: 'failed', page: 1 });
  });

  it('applies a custom range only on Apply, and clears it back to this month', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'radio', 'Custom'));
    expect(byRole(page.root, 'button', 'Apply')?.hasAttribute('disabled')).toBe(true);
    await pickDay(page.root, 'From', 0);
    await pickDay(page.root, 'To', 6);
    await press(byRole(page.root, 'button', 'Apply'));

    await waitFor(() => /^\d{4}-\d{2}-\d{2}$/.test(String(page.api.last(LIST)?.params?.date_from)), 'the custom range');
    expect(page.api.last(LIST)?.params?.date_to).toMatch(/^\d{4}-\d{2}-\d{2}$/);

    await press(byRole(page.root, 'button', 'Clear dates'));
    await waitFor(() => page.api.last(LIST)?.params?.date_from === '');
    expect(page.api.last(LIST)?.params?.period).toBe('monthly');
    expect(byRole(page.root, 'radio', 'Monthly')?.getAttribute('aria-checked')).toBe('true');
  });

  it('keeps Apply off until both dates are set, and sends no half range', async () => {
    const page = await loaded();
    const before = page.api.calls(LIST).length;

    await press(byRole(page.root, 'radio', 'Custom'));
    const afterCustom = page.api.calls(LIST).length;
    await pickDay(page.root, 'From', 6);

    expect(byRole(page.root, 'button', 'Apply')?.hasAttribute('disabled')).toBe(true);
    expect(vi.mocked(toast)).not.toHaveBeenCalled();
    expect(page.api.calls(LIST).slice(before).every((call: RecordedRequest) => call.params?.date_from === '')).toBe(true);
    expect(page.api.calls(LIST).length).toBe(afterCustom);
  });

  it('clears every filter at once, back to this month', async () => {
    const page = await loaded();
    expect(byRole(page.root, 'button', 'Clear all')).toBeNull();

    await choose(byLabel(page.root, 'Status'), 'failed');
    await waitFor(() => page.api.last(LIST)?.params?.status === 'failed');
    await press(byRole(page.root, 'radio', 'Weekly'));
    await waitFor(() => page.api.last(LIST)?.params?.period === 'weekly');

    await press(byRole(page.root, 'button', 'Clear all'));
    await waitFor(() => page.api.last(LIST)?.params?.period === 'monthly');
    expect(page.api.last(LIST)?.params).toMatchObject({ label: 'all', status: 'all', date_from: '', page: 1 });
  });

  it('keeps the rows on screen while a new filter loads', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await loaded();
    page.api.on(LIST, () => new Promise((resolve) => { release = resolve; }));

    await choose(byLabel(page.root, 'Status'), 'failed');
    await waitFor(() => page.api.last(LIST)?.params?.status === 'failed');

    expect(hasText(page.root, 'gpt-4o-mini')).toBe(true);
    expect(page.root.querySelector('[data-slot="table-overlay"]')).not.toBeNull();
    release(usage());
  });

  it('pages through the requests', async () => {
    const page = await loaded(usage({}, 45));

    await press(byRole(page.root, 'button', 'Next'));

    await waitFor(() => page.api.last(LIST)?.params?.page === 2);
  });

  it('tells a fresh install from a filtered period with no requests', async () => {
    const fresh = await open(usage({ requests: [], has_any_requests: false }, 0));
    await waitFor(() => hasText(fresh.root, 'No AI requests yet'));
    expect(hasText(fresh.root, 'No token history yet')).toBe(false);
    expect(allByRole(fresh.root, 'heading').filter((heading) => heading.textContent === 'No AI requests yet')).toHaveLength(1);
    fresh.unmount();

    const filtered = await open(usage({ requests: [], filters: { period: 'weekly', date_from: '', date_to: '', label: 'all', status: 'all', has_active_filters: true } }, 0));
    await waitFor(() => hasText(filtered.root, 'No tokens in this period'));
    expect(allByRole(filtered.root, 'heading').some((heading) => heading.textContent === 'No requests in this period')).toBe(true);
  });

  it('offers a retry when the usage cannot load', async () => {
    const page = await open(reply(500, {}));

    await waitFor(() => byRole(page.root, 'alert'));
    expect(byRole(page.root, 'button', /Try again|Retry/)).not.toBeNull();
  });
});
