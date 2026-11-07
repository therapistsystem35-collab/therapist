// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, reply, type Handler, type RecordedRequest } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { DiscountRow, PlanDetails } from '../../lib/api/admin/subscriptionPlans';
import { PlanDetailsPage } from './PlanDetails';

const PLAN = '/admin/subscription-plans/pl1';

const discount = (id: string, extra: Partial<DiscountRow> = {}): DiscountRow => ({
  id,
  type: 'percentage',
  type_label: 'Percentage',
  value: '10%',
  is_active: false,
  status_label: 'Inactive',
  billing_periods: '12 months',
  expiry_date: 'Dec 31, 2026',
  is_expired: false,
  created_at: 'Nov 1, 2026',
  ...extra,
});

function details(extra: Partial<PlanDetails> = {}, meta: Partial<PlanDetails['meta']> = {}): { data: PlanDetails } {
  return {
    data: {
      id: 'pl1',
      name: 'Pro',
      price_label: '$30 / month',
      is_active: true,
      max_patients: 1500,
      storage_label: '10 GB',
      billing_periods: '1 month, 12 months',
      desc: 'For busy clinics.',
      can_delete: false,
      edit: { name: 'Pro', price: '30', max_patients: 1500, max_storage_gb: 10, desc: 'For busy clinics.', is_active: true, has_1_month: true, has_12_month: true, duration_days: null, features: {} },
      subscriptions: [{ therapist_name: 'Dr. Maya Saab', therapist_email: 'maya@example.test', plan_name: 'Pro', total_price: '$30', discount: '—', created_at: 'Oct 1, 2026', cancelled_at: '—', notes: 'Paid by bank transfer' }],
      discounts: [discount('d1')],
      meta: { discount_total: 1, has_active_discount: false, discount_types: [{ value: 'percentage', label: 'Percentage' }, { value: 'fixed', label: 'Fixed' }], subscriptions: { total: 1, per_page: 10, current_page: 1, has_more: false }, ...meta },
      ...extra,
    },
  };
}

const open = (routes: Record<string, Handler> = {}, search = '?plan_id=pl1') =>
  renderPage(<PlanDetailsPage />, { path: `/admin-dashboard/plan-details${search}`, panel: 'admin', routes: { [`GET ${PLAN}/details`]: details(), ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => hasText(page.root, 'General information'), 'the plan');
  return page;
}

describe('PlanDetailsPage', () => {
  it('shows the plan, its subscriptions and discounts, and keeps delete off while it is in use', async () => {
    const page = await loaded();

    expect(page.meta().title).toBe('Pro');
    expect(hasText(page.root, 'Max patients1,500')).toBe(true);
    expect(hasText(page.root, 'For busy clinics.')).toBe(true);
    expect(hasText(page.root, 'Dr. Maya Saab')).toBe(true);
    const remove = byRole(page.root, 'button', 'Delete');
    expect(remove?.hasAttribute('disabled')).toBe(true);
    expect(remove?.getAttribute('title')).toBe('Remove or reassign all subscriptions before deleting this plan.');
  });

  it('shows the full subscription with its notes', async () => {
    const page = await loaded();

    await press(allByRole(page.root, 'button', /^View full subscription details/)[0]);
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Subscription/));
    expect(hasText(dialog, 'Paid by bank transfer')).toBe(true);
  });

  it('edits the plan from its saved values', async () => {
    const page = await loaded({ [`PUT ${PLAN}`]: { data: { updated: true } } });

    await press(byRole(page.root, 'button', 'Edit'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Edit plan/));
    await typeInto(byLabel(dialog, /^Price/), '35');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => page.api.calls(`PUT ${PLAN}`).length === 1);
    expect(bodyOf(page.api.last(`PUT ${PLAN}`))).toMatchObject({ name: 'Pro', price: '35', has_12_month: true });
  });

  it('adds a discount', async () => {
    const page = await loaded({ [`POST ${PLAN}/discounts`]: { data: { id: 'd2' } } });

    await press(byRole(page.root, 'button', 'Add discount'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /Add discount/));
    await choose(byLabel(dialog, /^Type/), 'fixed');
    await typeInto(byLabel(dialog, /^Value/), '5');
    await press(byRole(dialog, 'checkbox', '12 months'));
    await press(byRole(dialog, 'button', 'Add discount'));

    await waitFor(() => page.api.calls(`POST ${PLAN}/discounts`).length === 1);
    expect(bodyOf(page.api.last(`POST ${PLAN}/discounts`))).toEqual({ discount_type: 'fixed', discount_value: '5', is_active: true, expiry_date: '', has_1_month: true, has_12_month: true });
  });

  it('activates a discount after confirming', async () => {
    const page = await loaded({ [`PATCH ${PLAN}/discounts/d1`]: { data: { updated: true } } });

    await press(allByRole(page.root, 'switch', 'Off')[0]);
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Activate the discount Percentage · 10%')).toBe(true);
    await press(byRole(dialog, 'button', 'Confirm'));

    await waitFor(() => page.api.calls(`PATCH ${PLAN}/discounts/d1`).length === 1);
    expect(bodyOf(page.api.last(`PATCH ${PLAN}/discounts/d1`))).toEqual({ is_active: true });
  });

  it('will not activate a second discount, or an expired one', async () => {
    const page = await loaded({
      [`GET ${PLAN}/details`]: details({ discounts: [discount('d1', { is_active: true, status_label: 'Active' }), discount('d2')] }, { has_active_discount: true, discount_total: 2 }),
    });
    expect(byRole(page.root, 'button', 'Add discount')?.hasAttribute('disabled')).toBe(true);

    await press(allByRole(page.root, 'switch', 'Off')[0]);
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Another discount is already active for this plan. Deactivate it first.')).toBe(true);
    expect(byRole(dialog, 'button', 'Confirm')?.hasAttribute('disabled')).toBe(true);
    page.unmount();

    const expired = await loaded({ [`GET ${PLAN}/details`]: details({ discounts: [discount('d3', { is_expired: true })] }) });
    await press(allByRole(expired.root, 'switch', 'Off')[0]);
    const expiredDialog = await waitFor(() => byRole(expired.root, 'alertdialog'));
    expect(hasText(expiredDialog, 'This discount has expired.')).toBe(true);
    expect(byRole(expiredDialog, 'button', 'Confirm')?.hasAttribute('disabled')).toBe(true);
  });

  it('filters the discounts, with copy for no discounts at all and none matching', async () => {
    const page = await loaded({ [`GET ${PLAN}/details`]: (request: RecordedRequest) => (request.params?.status === 'active' ? details({ discounts: [] }) : details()) });

    await choose(byLabel(page.root, 'Status'), 'active');
    await waitFor(() => hasText(page.root, 'No discounts match the current filters'));
    expect(page.api.last(`GET ${PLAN}/details`)?.params).toEqual({ type: 'all', status: 'active', subscriptions_page: 1 });
  });

  it('deletes an unused plan and goes back to the plans', async () => {
    const page = await loaded({ [`GET ${PLAN}/details`]: details({ can_delete: true, subscriptions: [] }), [`DELETE ${PLAN}`]: { data: { deleted: true } } });
    expect(hasText(page.root, 'No subscriptions use this plan yet.')).toBe(true);

    await press(byRole(page.root, 'button', 'Delete'));
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog')), 'button', 'Delete plan'));

    await waitFor(() => page.location().pathname === '/admin-dashboard/subscription-plans', 'the plans list');
  });

  it('says the plan is not there, and retries other failures', async () => {
    const missing = await open({ [`GET ${PLAN}/details`]: reply(404, {}) });
    await waitFor(() => hasText(missing.root, 'Plan not found'));
    missing.unmount();

    const failed = await open({ [`GET ${PLAN}/details`]: reply(500, {}) });
    await waitFor(() => byRole(failed.root, 'alert'));
  });

  it('links back to the plans and shows whether the plan is active', async () => {
    const page = await loaded();

    expect(byRole(page.root, 'link', 'Subscription plans')?.getAttribute('href')).toBe('/admin-dashboard/subscription-plans');
    expect(hasText(page.root, 'Active')).toBe(true);
  });

  it('clears the discount filters with one button, shown only while one is set', async () => {
    const page = await loaded();

    expect(byRole(page.root, 'button', 'Clear')).toBeNull();
    await choose(byLabel(page.root, 'Status'), 'active');
    await waitFor(() => page.api.last(`GET ${PLAN}/details`)?.params?.status === 'active', 'the filtered request');
    await press(await waitFor(() => { const clear = byRole(page.root, 'button', 'Clear'); return clear && !clear.hasAttribute('disabled') ? clear : null; }, 'the Clear button'));
    await waitFor(() => byRole(page.root, 'button', 'Clear') === null, 'Clear to go away');
    expect((byLabel(page.root, 'Status') as HTMLSelectElement).value).toBe('all');
  });
});
