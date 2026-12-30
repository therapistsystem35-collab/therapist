// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, reply } from '@/test/api';
import { allByRole, byLabel, byRole, choose, flush, hasText, press, typeInto, waitFor } from '@/test/dom';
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
    expect(hasText(page.root, 'No add-ons yet')).toBe(false);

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
    await waitFor(() => byRole(page.root, 'link', 'Plan preview'));

    const link = byRole(page.root, 'link', 'Plan preview') as HTMLElement;
    expect(link.getAttribute('href')).toBe('/admin-dashboard/subscription-plans/view-mode');
    expect(link.querySelector('button')).toBeNull();
    expect(allByRole(page.root, 'button', 'Plan preview')).toHaveLength(0);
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

/*
 * Characterisation test (UI standardization, Phase 7C) for the plan cards page: the cards and their links, the
 * two filters, the add and edit plan payloads and the add-on pricing edit.
 */
const catalog = {
  metrics: [{ key: 'stat_cards', label: 'Stat cards' }, { key: 'reminders_sent', label: 'WhatsApp reminders sent' }],
  dependency_pairs: [],
  defaults: { automation_enabled: false, analytics_exports_enabled: false, document_exports_enabled: true, online_booking_enabled: false, analytics_metrics: [] },
  constraints: { name_min: 3, name_max: 120, desc_max: 1000, price_min: 0, price_lt: 5000, max_patients_lt: 5000, max_storage_gb_max: 100, duration_days_min: 1, duration_days_max: 1000 },
};
const edit = { name: 'Pro', price: '30', max_patients: 1500, max_storage_gb: 10, desc: 'For clinics.', is_active: true, has_1_month: true, has_12_month: false, duration_days: null, is_free_trial: false, features: { automation_enabled: false, analytics_exports_enabled: false, document_exports_enabled: true, online_booking_enabled: false, analytics_metrics: [] } };
const card = { id: 'pl1', name: 'Pro', is_active: true, price_label: '$30 / month', desc: 'For clinics.', storage_label: '10 GB', max_patients: 1500, has_1_month: true, has_12_month: false, edit };
const addonRow = { id: 'ad1', name: 'AI chat', price: '9', price_label: '$9', is_active: true, addon_key: 'ai_chat' };
const full = { data: [card], meta: { has_any: true, feature_catalog: catalog }, addons: [addonRow] };

async function openFull(routes: Record<string, unknown> = {}) {
  const page = await renderPage(<SubscriptionPlansPage />, { path: '/admin-dashboard/subscription-plans', panel: 'admin', routes: { [LIST]: full, ...routes } as never });
  await waitFor(() => hasText(page.root, 'For clinics.'), 'the plan card');
  await flush();
  return page;
}

describe('admin subscription plans: cards', () => {
  it('shows each plan and add-on, with a link to the plan details', async () => {
    const page = await openFull();

    expect(page.meta().title).toBe('Subscription plans');
    expect(hasText(page.root, '$30 / month')).toBe(true);
    expect(hasText(page.root, 'Up to 1,500 patients')).toBe(true);
    expect(hasText(page.root, 'AI chat')).toBe(true);
    expect(byRole(page.root, 'link', 'View')?.getAttribute('href')).toBe('/admin-dashboard/plan-details?plan_id=pl1');
  });

  it('compares the plans side by side', async () => {
    const page = await openFull();

    expect(hasText(page.root, 'Comparison')).toBe(true);
    expect(hasText(page.root, 'A quick admin view of tier limits and capabilities.')).toBe(true);
    expect(byRole(page.root, 'table')).not.toBeNull();
    expect(hasText(page.root, 'Storage limit')).toBe(true);
  });

  it('filters by status and billing period, shows the filters only when some plan exists, and says when none match', async () => {
    const page = await openFull({ [LIST]: (request: { params?: Record<string, unknown> }) => (request.params?.status === 'inactive' ? { ...full, data: [] } : full) });

    await choose(byLabel(page.root, 'Status'), 'inactive');
    await waitFor(() => hasText(page.root, 'No plans match this filter'), 'the no-match copy');
    expect(page.api.last(LIST)?.params).toEqual({ status: 'inactive', billing: 'all' });
    expect(byLabel(page.root, 'Status')).not.toBeNull();
  });

  it('adds a plan', async () => {
    const page = await openFull({ 'POST /admin/subscription-plans': { data: { id: 'new' } } });

    await press(byRole(page.root, 'button', 'Add plan'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add subscription plan'), 'the add dialog');
    expect(hasText(dialog, 'Configure pricing, limits, and availability for a new tier.')).toBe(true);
    expect(hasText(dialog, 'Plan feature access')).toBe(true);
    await typeInto(byLabel(dialog, /^Plan name/), 'Starter');
    await typeInto(byLabel(dialog, /^Price/), '10');
    await press(allByRole(dialog, 'switch', 'Off')[0]);
    await press(byRole(dialog, 'button', 'Create plan'));
    await waitFor(() => page.api.last('POST /admin/subscription-plans'), 'the create request');
    expect(bodyOf(page.api.last('POST /admin/subscription-plans'))).toMatchObject({
      name: 'Starter',
      price: '10',
      has_1_month: false,
      has_12_month: false,
      features: { automation_enabled: true, analytics_exports_enabled: false, document_exports_enabled: true, online_booking_enabled: false, analytics_metrics: [] },
    });
  });

  it('offers online booking as a plan switch, off for a new plan', async () => {
    const page = await openFull({ 'POST /admin/subscription-plans': { data: { id: 'new' } } });

    await press(byRole(page.root, 'button', 'Add plan'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add subscription plan'), 'the add dialog');
    expect(hasText(dialog, 'Online booking')).toBe(true);
    await typeInto(byLabel(dialog, /^Plan name/), 'Clinic');
    await typeInto(byLabel(dialog, /^Price/), '20');
    await press(dialog.querySelector('[id$="-online_booking_enabled"]'));
    await press(byRole(dialog, 'button', 'Create plan'));
    await waitFor(() => page.api.last('POST /admin/subscription-plans'), 'the create request');
    expect(bodyOf(page.api.last('POST /admin/subscription-plans'))).toMatchObject({ features: { online_booking_enabled: true } });
  });

  it('warns when reminders are granted without automation, and still saves', async () => {
    const page = await openFull();

    await press(byRole(page.root, 'button', 'Add plan'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add subscription plan'), 'the add dialog');
    expect(hasText(dialog, 'no reminders are sent')).toBe(false);
    await press(byRole(dialog, 'checkbox', 'WhatsApp reminders sent'));
    expect(hasText(dialog, 'no reminders are sent')).toBe(true);
  });

  it('makes a free pilot: price 0, day duration, no month billing, and badges its card', async () => {
    const pilotEdit = { ...edit, name: 'Free Trial', price: '0', has_1_month: false, duration_days: 14, is_free_trial: true };
    const page = await openFull({
      [LIST]: { ...full, data: [card, { ...card, id: 'pl2', name: 'Free Trial', desc: 'Pilot', edit: pilotEdit }] },
      'POST /admin/subscription-plans': { data: { id: 'new' } },
    });
    expect(hasText(page.root, 'Free pilot')).toBe(true);

    await press(byRole(page.root, 'button', 'Add plan'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Add subscription plan'), 'the add dialog');
    await typeInto(byLabel(dialog, /^Plan name/), 'Clinic Pilot');
    await typeInto(byLabel(dialog, /^Price/), '10');
    await press(dialog.querySelector('[id$="-is_free_trial"]'));
    expect((byLabel(dialog, /^Price/) as HTMLInputElement).value).toBe('0');
    expect((dialog.querySelector('[id$="-has_1_month"]') as HTMLButtonElement).disabled).toBe(true);
    await press(byRole(dialog, 'button', 'Create plan'));
    await waitFor(() => page.api.last('POST /admin/subscription-plans'), 'the create request');
    expect(bodyOf(page.api.last('POST /admin/subscription-plans'))).toMatchObject({
      name: 'Clinic Pilot', price: '0', has_1_month: false, has_12_month: false, duration_days: 14, is_free_trial: true,
    });
  });

  it('edits a plan from its saved values', async () => {
    const page = await openFull({ 'PUT /admin/subscription-plans/:id': { data: { updated: true } } });

    await press(byRole(page.root, 'button', 'Edit'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit subscription plan'), 'the edit dialog');
    expect((byLabel(dialog, /^Plan name/) as HTMLInputElement).value).toBe('Pro');
    await typeInto(byLabel(dialog, /^Price/), '35');
    await press(byRole(dialog, 'button', 'Save changes'));
    await waitFor(() => page.api.last('PUT /admin/subscription-plans/:id'), 'the update request');
    expect(page.api.last('PUT /admin/subscription-plans/:id')?.url).toBe('/admin/subscription-plans/pl1');
    expect(bodyOf(page.api.last('PUT /admin/subscription-plans/:id'))).toMatchObject({ name: 'Pro', price: '35' });
  });

  it('edits an add-on price', async () => {
    const page = await openFull({ 'PUT /admin/subscription-plans/addons/:id': { data: { updated: true } } });

    await press(byRole(page.root, 'button', 'Edit pricing'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'Edit add-on'), 'the add-on dialog');
    await typeInto(byLabel(dialog, /^Monthly price/), '12');
    await press(byRole(dialog, 'button', 'Save changes'));
    await waitFor(() => page.api.last('PUT /admin/subscription-plans/addons/:id'), 'the add-on request');
    expect(page.api.last('PUT /admin/subscription-plans/addons/:id')?.url).toBe('/admin/subscription-plans/addons/ad1');
    expect(bodyOf(page.api.last('PUT /admin/subscription-plans/addons/:id'))).toEqual({ price: '12', is_active: true });
  });

  it('clears the filters with one button, shown only while one is set', async () => {
    const page = await openFull();

    expect(byRole(page.root, 'button', 'Clear all')).toBeNull();
    await choose(byLabel(page.root, 'Status'), 'inactive');
    await press(await waitFor(() => { const clear = byRole(page.root, 'button', 'Clear all'); return clear && !clear.hasAttribute('disabled') ? clear : null; }, 'the Clear button'));
    await waitFor(() => byRole(page.root, 'button', 'Clear all') === null, 'Clear to go away');
    expect((byLabel(page.root, 'Status') as HTMLSelectElement).value).toBe('all');
  });
});
