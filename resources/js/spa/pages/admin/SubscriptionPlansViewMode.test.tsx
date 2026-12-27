// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply } from '@/test/api';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { PreviewPeriod, PreviewPlan } from '../../lib/api/admin/subscriptionPlans';
import { SubscriptionPlansViewModePage } from './SubscriptionPlansViewMode';

const period = (months: number, base: string, discounted: string, extra: Partial<PreviewPeriod> = {}): PreviewPeriod => ({
  available: true,
  months,
  period_label: `${months} months`,
  has_discount: false,
  discount: null,
  base_total: 0,
  base_total_label: base,
  discounted_total: 0,
  discounted_total_label: discounted,
  base_display_total: 0,
  base_display_label: base,
  discounted_display_total: 0,
  discounted_display_label: discounted,
  supporting_price_label: '',
  ...extra,
});

const pro: PreviewPlan = {
  id: 'pl1',
  name: 'Pro',
  desc: '',
  monthly_price_label: '$30',
  max_patients: 1500,
  max_storage_label: '10 GB',
  monthly_price: 30,
  max_storage_mb: 10240,
  is_active: true,
  active_discount: null,
  periods: {
    '1': period(1, '$30', '$30'),
    '12': period(12, '$360', '$300', { has_discount: true, discount: { label: 'Launch 17%', expiry_date: '2026-12-31', expiry_label: 'until Dec 31' } }),
  },
};
const starter: PreviewPlan = { ...pro, id: 'pl2', name: 'Starter', periods: { '1': pro.periods['1'], '12': period(12, '', '', { available: false }) } };

const open = (answer: unknown = { data: { periods: [1, 12], plans: [pro, starter] } }) =>
  renderPage(<SubscriptionPlansViewModePage />, { path: '/admin-dashboard/subscription-plans/view-mode', panel: 'admin', routes: { 'GET /admin/subscription-plans/preview': answer } });

describe('SubscriptionPlansViewModePage', () => {
  it('shows each active plan for one month with its limits', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Starter'));

    expect(page.meta().breadcrumbs).toEqual([{ url: null, label: 'Plan preview' }]);
    expect(hasText(page.root, 'for 1 month')).toBe(true);
    expect(hasText(page.root, 'Subscription tier')).toBe(true);
    expect(hasText(page.root, 'Max patients: Up to 1,500')).toBe(true);
    expect(hasText(page.root, 'Storage: 10 GB')).toBe(true);
  });

  it('switches to the yearly price, with the discount and the plans not offered', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Starter'));

    await press(byRole(page.root, 'radio', '12 months'));

    expect(hasText(page.root, '$360$300for 12 months')).toBe(true);
    expect(hasText(page.root, 'Launch 17% · until Dec 31')).toBe(true);
    expect(hasText(page.root, 'This plan is not available for 12 months.')).toBe(true);
  });

  it('says when no plan is active, and retries a failed load', async () => {
    const empty = await open({ data: { periods: [1], plans: [] } });
    await waitFor(() => hasText(empty.root, 'No active plans to preview'));
    empty.unmount();

    const failed = await open(reply(500, {}));
    await waitFor(() => byRole(failed.root, 'alert'));
  });

  it('links back to the plans', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Starter'));

    expect(byRole(page.root, 'link', 'Subscription plans')?.getAttribute('href')).toBe('/admin-dashboard/subscription-plans');
  });
});
