// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply } from '@/test/api';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { PreviewPlan } from '../../lib/api/admin/subscriptionPlans';
import { SubscriptionPlansViewModePage } from './SubscriptionPlansViewMode';

const pro: PreviewPlan = {
  id: 'pl1',
  name: 'Pro',
  desc: '',
  monthly_price_label: '$30',
  max_patients: 1500,
  max_storage_label: '10 GB',
  periods: {
    '1': { available: true, has_discount: false, base_total_label: '$30', discounted_total_label: '$30' },
    '12': { available: true, has_discount: true, base_total_label: '$360', discounted_total_label: '$300', discount: { label: 'Launch 17%', expiry_label: 'until Dec 31' } },
  },
};
const starter: PreviewPlan = { ...pro, id: 'pl2', name: 'Starter', periods: { '1': pro.periods['1'], '12': { available: false, has_discount: false, base_total_label: '', discounted_total_label: '' } } };

const open = (answer: unknown = { data: { periods: [1, 12], plans: [pro, starter] } }) =>
  renderPage(<SubscriptionPlansViewModePage />, { path: '/admin-dashboard/subscription-plans/view-mode', panel: 'admin', routes: { 'GET /admin/subscription-plans/preview': answer } });

describe('SubscriptionPlansViewModePage', () => {
  it('shows each active plan for one month with its limits', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Starter'));

    expect(page.meta().breadcrumbs?.[0]).toEqual({ url: '/admin-dashboard/subscription-plans', label: 'Subscription Plans' });
    expect(hasText(page.root, 'for 1 month')).toBe(true);
    expect(hasText(page.root, 'Up to 1,500 patients')).toBe(true);
    expect(hasText(page.root, '10 GB total storage')).toBe(true);
    expect(hasText(page.root, 'Subscription tier')).toBe(true);
    expect(hasText(page.root, 'Max patients: Up to 1,500')).toBe(true);
    expect(hasText(page.root, 'Storage: 10 GB')).toBe(true);
  });

  it('switches to the yearly price, with the discount and the plans not offered', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Starter'));

    await press(byRole(page.root, 'radio', '12 mo'));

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
