// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply } from '@/test/api';
import { allByRole, byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PlanDetailsPage } from './PlanDetails';
import { SubscriptionPlansPage } from './SubscriptionPlans';

const LIST = 'GET /admin/subscription-plans';
const DETAILS = 'GET /admin/subscription-plans/:id/details';

describe('admin subscription plans: a failed load', () => {
  it('shows a retryable error, not "no plans yet", when the list fails', async () => {
    const page = await renderPage(<SubscriptionPlansPage />, { path: '/admin-dashboard/subscription-plans', panel: 'admin', routes: { [LIST]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'No subscription plans yet')).toBe(false);
    expect(hasText(page.root, 'No add-ons configured')).toBe(false);

    page.api.on(LIST, { data: [], meta: { has_any: false }, addons: [] });
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'No subscription plans yet'));
    expect(byRole(page.root, 'alert')).toBeNull();
  });

  it('still says there are no plans when the list is simply empty', async () => {
    const page = await renderPage(<SubscriptionPlansPage />, { path: '/admin-dashboard/subscription-plans', panel: 'admin', routes: { [LIST]: { data: [], meta: { has_any: false }, addons: [] } } });

    await waitFor(() => hasText(page.root, 'No subscription plans yet'));
    expect(byRole(page.root, 'alert')).toBeNull();
  });

  it('links to view mode with one link, not a link around a button', async () => {
    const page = await renderPage(<SubscriptionPlansPage />, { path: '/admin-dashboard/subscription-plans', panel: 'admin', routes: { [LIST]: { data: [], meta: { has_any: false }, addons: [] } } });
    await waitFor(() => byRole(page.root, 'link', 'View mode'));

    const link = byRole(page.root, 'link', 'View mode') as HTMLElement;
    expect(link.getAttribute('href')).toBe('/admin-dashboard/subscription-plans/view-mode');
    expect(link.querySelector('button')).toBeNull();
    expect(allByRole(page.root, 'button', 'View mode')).toHaveLength(0);
  });
});

describe('admin plan details: a failed load', () => {
  const url = '/admin-dashboard/plan-details?plan_id=p1';

  it('says the plan was not found only for a 404', async () => {
    const page = await renderPage(<PlanDetailsPage />, { path: url, panel: 'admin', routes: { [DETAILS]: reply(404, {}) } });

    await waitFor(() => hasText(page.root, 'Plan not found'));
    expect(byRole(page.root, 'alert')).toBeNull();
  });

  it('shows a retryable error for any other failure, instead of "plan not found"', async () => {
    const page = await renderPage(<PlanDetailsPage />, { path: url, panel: 'admin', routes: { [DETAILS]: reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(hasText(page.root, 'Plan not found')).toBe(false);
    await press(byRole(page.root, 'button', 'Try again'));
    expect(page.api.calls(DETAILS).length).toBeGreaterThanOrEqual(2);
  });

  it('says the plan was not found, and asks nothing, without a plan id', async () => {
    const page = await renderPage(<PlanDetailsPage />, { path: '/admin-dashboard/plan-details', panel: 'admin', routes: {} });

    expect(hasText(page.root, 'Plan not found')).toBe(true);
    expect(page.api.requests).toEqual([]);
  });
});
