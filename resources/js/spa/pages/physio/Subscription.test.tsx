// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, invalid, reply, type Handler, type RecordedRequest } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, waitFor, waitForGone } from '@/test/dom';
import { mockMedia } from '@/test/media';
import { renderPage } from '@/test/renderPage';
import type { PlanPeriod, SubscriptionHistoryRow, SubscriptionOverview, SubscriptionPlan } from '../../lib/api/physio/subscription';
import { SubscriptionPage } from './Subscription';

const BASE = '/physio/subscription';

const period = (months: number, total: string, display: string, extra: Partial<PlanPeriod> = {}): PlanPeriod => ({
  available: true,
  months,
  period_label: months === 1 ? '1 month' : `${months} months`,
  has_discount: false,
  discount: null,
  base_total: 0,
  base_total_label: total,
  discounted_total: 0,
  discounted_total_label: total,
  base_display_total: 0,
  base_display_label: display,
  discounted_display_total: 0,
  discounted_display_label: display,
  supporting_price_label: '',
  ...extra,
});

const plan = (id: string, name: string, extra: Partial<SubscriptionPlan> = {}): SubscriptionPlan => ({
  id,
  name,
  desc: '',
  tier: 'other',
  monthly_price: 30,
  monthly_price_label: '$30',
  max_patients: 100,
  max_storage_mb: 10240,
  max_storage_label: '10 GB',
  is_active: true,
  is_current: false,
  adds_to_current_end: false,
  // The server computes these; the page only shows them.
  new_ends_at: { '1': '2027-01-19T10:00:00+02:00', '12': '2027-12-15T10:00:00+02:00' },
  periods: { '1': period(1, '$30', '$30'), '12': period(12, '$300', '$25') },
  active_discount: null,
  features: [{ text: 'Unlimited exercises', tone: 'ok' }],
  ...extra,
});

const starter = plan('pl1', 'Starter', { tier: 'starter', is_current: true, adds_to_current_end: true });
const pro = plan('pl2', 'Pro', { tier: 'basic', periods: { '1': period(1, '$50', '$50'), '12': period(12, '', '', { available: false }) } });

function overview(extra: Partial<SubscriptionOverview> = {}, account: Partial<SubscriptionOverview['account']> = {}): { data: SubscriptionOverview } {
  return {
    data: {
      plans_purchase_enabled: true,
      subscribe_locked: false,
      subscribe_locked_message: '',
      account: {
        has_active_subscription: true,
        subscription_ends_at: '2026-12-01T10:00:00+00:00',
        subscription_ends_at_label: 'Dec 1, 2026',
        days_remaining: 24,
        can_cancel_subscription: true,
        is_cancelled_grace_period: false,
        cancellation_grace_ends_at_label: 'Dec 1, 2026',
        renewal_opens_at_label: null,
        renewal_opens_at_time_label: null,
        admin_granted: false,
        current_plan_id: 'pl1-other-encryption',
        current_plan_name: 'Starter',
        current_plan: {
          plan_name: 'Starter',
          duration_months: 1,
          duration_label: '1 month',
          total_price_label: '$30',
          display_price_label: '$30',
          supporting_price_label: 'billed monthly',
          status_label: 'Active',
          registered_at_label: 'Nov 1, 2026',
          max_patients: 100,
          max_storage_label: '10 GB',
        },
        ...account,
      },
      usage: {
        patients: { summary_label: '40 / 100', percent: 40, is_unlimited: false, used_label: '40', max_label: '100', used: 40, max: 100 },
        storage: { summary_label: '2 GB / 10 GB', percent: 20, is_unlimited: false, used_label: '2 GB', max_label: '10 GB', used_bytes: 2_000_000_000, max_mb: 10240 },
      },
      trends: {
        from: '2026-10-26',
        to: '2026-11-24',
        patients: { labels: ['Oct 26', 'Oct 27', 'Oct 28'], values: [1, 2, 0], has_data: true },
        storage: { labels: ['Oct 26', 'Oct 27', 'Oct 28'], values: [0, 0, 0], has_data: false },
      },
      patient_capacity: { base: 100, extra: 0, effective: 100, label: '100' },
      periods: [1, 12],
      plans: [starter, pro],
      maximum_yearly_saving: 17,
      contact_url: '/en/contact',
      whish_flash: null,
      checkout_mode: 'demo',
      ...extra,
    },
  };
}

const historyRow = (id: string, extra: Partial<SubscriptionHistoryRow> = {}): SubscriptionHistoryRow => ({
  id,
  record_type: 'subscription',
  plan_name: { text: 'Starter', title: '' },
  duration: '1 month',
  total_price: '$30',
  discount: { text: '—', title: '' },
  status_label: 'Active',
  status_variant: 'success',
  notes: { text: '—', title: '' },
  has_notes: false,
  notes_full: '',
  created_at: '2026-11-03\u00a010:00',
  date_label: 'Nov 3, 2026',
  time_label: '10:00 AM',
  receipt_url: null,
  ...extra,
});

function history(rows: SubscriptionHistoryRow[], historyTotal = rows.length) {
  return { data: { rows, total: rows.length, history_total: historyTotal, dates: [{ value: '2026-11-03', label: 'Nov 3, 2026' }], meta: { current_page: 1, last_page: 1, per_page: 10, total: rows.length } } };
}

const open = (routes: Record<string, Handler> = {}) =>
  renderPage(<SubscriptionPage />, { path: '/physio-dashboard/subscription', routes: { [`GET ${BASE}`]: overview(), [`GET ${BASE}/history`]: history([]), ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => byRole(page.root, 'radiogroup', 'Subscription sections'), 'the subscription');
  return page;
}

async function openPlans(root: HTMLElement) {
  await press(byRole(root, 'button', 'Change plan'));
  return waitFor(() => byRole(root, 'dialog', /Change plan/), 'the plans');
}

const badgeVariant = (root: HTMLElement, text: string) =>
  [...root.querySelectorAll('[data-variant]')].find((node) => node.textContent?.trim() === text)?.getAttribute('data-variant');

let restoreMedia: (() => void) | null = null;
afterEach(() => {
  vi.unstubAllGlobals();
  vi.useRealTimers();
  restoreMedia?.();
  restoreMedia = null;
});

describe('SubscriptionPage: plan', () => {
  it('shows the current plan, the time left and the usage', async () => {
    const page = await loaded();

    expect(page.meta().title).toBe('Subscription');
    expect(hasText(page.root, 'Current plan')).toBe(true);
    expect(hasText(page.root, 'Dec 1, 2026')).toBe(true);
    expect(hasText(page.root, '24 days left')).toBe(true);
    expect(hasText(page.root, '40% of your patient limit')).toBe(true);
    expect(hasText(page.root, '3 new patients in the last 30 days')).toBe(true);
    expect(hasText(page.root, '20% of your storage limit')).toBe(true);
    expect(page.api.calls(`GET ${BASE}/history`)).toHaveLength(0);
  });

  it('keeps the usage summaries and the plan price in reading order inside an isolated run', async () => {
    const page = await loaded();
    const isolated = [...page.root.querySelectorAll('bdi[dir="ltr"]')].map((node) => node.textContent);

    expect(isolated).toEqual(expect.arrayContaining(['40 / 100', '2 GB / 10 GB', '$30']));
  });

  it('shows the end date of days an admin granted, and never says there is no plan', async () => {
    const page = await loaded({ [`GET ${BASE}`]: overview({}, { admin_granted: true, current_plan: null, current_plan_id: null }) });

    expect(hasText(page.root, 'Days granted by admin')).toBe(true);
    expect(hasText(page.root, 'Your access runs until Dec 1, 2026.')).toBe(true);
    expect(hasText(page.root, 'No active plan')).toBe(false);
    expect(byRole(page.root, 'button', 'Choose a plan')).not.toBeNull();
  });

  it('offers a plan to an account without one, and says when purchases are off', async () => {
    const none = await loaded({ [`GET ${BASE}`]: overview({}, { has_active_subscription: false, current_plan: null, current_plan_id: null, days_remaining: null }) });
    expect(hasText(none.root, 'No active plan')).toBe(true);
    await press(byRole(none.root, 'button', 'Choose a plan'));
    await waitFor(() => byRole(none.root, 'dialog', /Change plan/));
    none.unmount();

    const off = await loaded({ [`GET ${BASE}`]: overview({ plans_purchase_enabled: false }) });
    expect(hasText(off.root, 'Plan changes are unavailable right now.')).toBe(true);
    expect(byRole(off.root, 'button', 'Change plan')).toBeNull();
  });

  it('subscribes to another plan for the chosen period and shows the thank-you', async () => {
    freeze();
    const page = await loaded({ [`GET ${BASE}`]: overview({}, ENDING), [`POST ${BASE}`]: { data: { thank_you: { planName: 'Pro', periodLabel: '1 month', totalLabel: '$50', endsAtLabel: 'Dec 7, 2026' } } } });
    const plans = await openPlans(page.root);

    expect(byRole(plans, 'button', 'Switch to Starter')).toBeNull();
    await press(byRole(plans, 'radio', 'Yearly · save 17%'));
    expect(hasText(plans, 'This plan is not available for 12 months.')).toBe(true);
    await press(byRole(plans, 'radio', 'Monthly'));
    await press(byRole(plans, 'button', 'Switch to Pro'));

    const confirm = await waitFor(() => byRole(page.root, 'dialog', /Confirm subscription/), 'the checkout');
    expect(hasText(confirm, 'The 7 remaining days on your current plan will be lost. The new plan starts today.')).toBe(true);
    await press(byRole(confirm, 'button', 'Confirm & subscribe'));

    await waitFor(() => page.api.calls(`POST ${BASE}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${BASE}`))).toEqual({ plan_id: 'pl2', duration_months: 1 });
    const thanks = await waitFor(() => (hasText(page.root, 'Thank you!') ? byRole(page.root, 'alertdialog') : null), 'the thank-you');
    expect(hasText(thanks, 'Dec 7, 2026')).toBe(true);
  });

  it('leaves for the payment page when the checkout answers a redirect', async () => {
    const assign = vi.fn();
    vi.stubGlobal('location', { ...window.location, assign });
    const page = await loaded({ [`POST ${BASE}`]: { data: { redirect: 'https://whish.test/pay/abc' } } });
    const plans = await openPlans(page.root);
    await press(byRole(plans, 'button', 'Switch to Pro'));
    const confirm = await waitFor(() => byRole(page.root, 'dialog', /Confirm subscription/));

    await press(byRole(confirm, 'button', 'Confirm & subscribe'));

    await waitFor(() => assign.mock.calls.length === 1);
    expect(assign).toHaveBeenCalledWith('https://whish.test/pay/abc');
    expect(hasText(page.root, 'Thank you!')).toBe(false);
  });

  it('reads the time left as N days, 1 day or ends today', async () => {
    const one = await loaded({ [`GET ${BASE}`]: overview({}, { days_remaining: 1 }) });
    expect(hasText(one.root, '1 day left')).toBe(true);
    one.unmount();

    const today = await loaded({ [`GET ${BASE}`]: overview({}, { days_remaining: 0 }) });
    expect(hasText(today.root, 'Ends today')).toBe(true);
  });

  it('marks a cancelled plan still in its access period with a danger badge', async () => {
    const page = await loaded({ [`GET ${BASE}`]: overview({}, { is_cancelled_grace_period: true }) });

    expect(badgeVariant(page.root, 'Cancelled')).toBe('destructive');
    expect(hasText(page.root, 'Your plan was cancelled. Access continues through the date above.')).toBe(true);
  });

  it('shows a success badge for a running plan and a neutral one for an expired plan', async () => {
    const running = await loaded();
    expect(badgeVariant(running.root, 'Current plan')).toBe('success');
    running.unmount();

    const expired = await loaded({ [`GET ${BASE}`]: overview({}, { has_active_subscription: false, days_remaining: null }) });
    expect(badgeVariant(expired.root, 'Expired')).toBe('secondary');
  });

  it('shows the Whish checkout result as a status alert, or a danger alert on an error', async () => {
    const ok = await loaded({ [`GET ${BASE}`]: overview({ whish_flash: { type: 'success', message: 'Payment received.' } }) });
    const success = byRole(ok.root, 'alert', /Payment received\./);
    expect(success).not.toBeNull();
    expect(success?.className).not.toContain('destructive');
    ok.unmount();

    const failed = await loaded({ [`GET ${BASE}`]: overview({ whish_flash: { type: 'error', message: 'Payment failed.' } }) });
    expect(byRole(failed.root, 'alert', /Payment failed\./)?.className).toContain('destructive');
  });

  it('says "Not offered" for a plan without the chosen period, with no switch button', async () => {
    const page = await loaded();
    const plans = await openPlans(page.root);

    await press(byRole(plans, 'radio', 'Yearly · save 17%'));

    expect(hasText(plans, 'Not offered')).toBe(true);
    expect(hasText(plans, 'This plan is not available for 12 months.')).toBe(true);
    expect(byRole(plans, 'button', 'Switch to Pro')).toBeNull();
    expect(byRole(plans, 'button', 'Renew')).not.toBeNull();
  });

  it('shows a busy skeleton, not an empty tab, while the account loads', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await open({ [`GET ${BASE}`]: () => new Promise((resolve) => { release = resolve; }) });

    await waitFor(() => byRole(page.root, 'radiogroup', 'Subscription sections'));
    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    release(overview());
    await waitFor(() => hasText(page.root, 'Current plan'));
    expect(page.root.querySelector('[aria-busy="true"]')).toBeNull();
  });

  it('shows a retryable error when the account fails to load', async () => {
    const page = await open({ [`GET ${BASE}`]: reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on(`GET ${BASE}`, overview());
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => byRole(page.root, 'radiogroup', 'Subscription sections'));
  });
});

/** Sunday 13 December 2026, 09:00 UTC. Only the clock is faked: the page's timers stay real. */
const NOW = new Date('2026-12-13T09:00:00Z');
const freeze = () => {
  vi.useFakeTimers({ toFake: ['Date'] });
  vi.setSystemTime(NOW);
};

/** A paid plan that ends in a week, so renewal is open. */
const ENDING = { subscription_ends_at: '2026-12-20T10:00:00+02:00', subscription_ends_at_label: 'Dec 20, 2026', cancellation_grace_ends_at_label: 'Dec 20, 2026', days_remaining: 7 };

const dialogNamed = (root: HTMLElement, name: RegExp) => waitFor(() => byRole(root, 'dialog', name), String(name));

async function confirmFor(page: Awaited<ReturnType<typeof loaded>>, button: string) {
  const plans = await openPlans(page.root);
  await press(byRole(plans, 'button', button));
  return dialogNamed(page.root, /Confirm subscription/);
}

describe('SubscriptionPage: renew', () => {
  it('renews the current plan from the banner for its own billing period', async () => {
    freeze();
    const page = await loaded({ [`GET ${BASE}`]: overview({}, ENDING), [`POST ${BASE}`]: { data: { thank_you: { planName: 'Starter', periodLabel: '1 month', totalLabel: '$30', endsAtLabel: 'Jan 19, 2027' } } } });

    await press(byRole(page.root, 'button', 'Renew'));
    const confirm = await dialogNamed(page.root, /Confirm subscription/);

    expect(hasText(confirm, 'The new period is added after your current end date.')).toBe(true);
    expect(hasText(confirm, 'Access continues until Jan 19, 2027.')).toBe(true);
    expect(hasText(confirm, 'will be lost')).toBe(false);
    await press(byRole(confirm, 'button', 'Confirm & subscribe'));
    await waitFor(() => page.api.calls(`POST ${BASE}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${BASE}`))).toEqual({ plan_id: 'pl1', duration_months: 1 });
  });

  it('renews from the current plan card for the chosen period, never offering to switch to it', async () => {
    freeze();
    const page = await loaded({ [`GET ${BASE}`]: overview({}, ENDING) });
    const plans = await openPlans(page.root);

    expect(byRole(plans, 'button', 'Switch to Starter')).toBeNull();
    await press(byRole(plans, 'radio', 'Yearly · save 17%'));
    await press(byRole(plans, 'button', 'Renew'));
    const confirm = await dialogNamed(page.root, /Confirm subscription/);

    expect(hasText(confirm, 'Access continues until Dec 15, 2027.')).toBe(true);
  });

  it('counts the new end date in the server time zone', async () => {
    freeze();
    const page = await loaded({ [`GET ${BASE}`]: overview({}, { ...ENDING, subscription_ends_at: '2026-12-20T00:30:00+02:00' }) });

    await press(byRole(page.root, 'button', 'Renew'));

    expect(hasText(await dialogNamed(page.root, /Confirm subscription/), 'Access continues until Jan 19, 2027.')).toBe(true);
  });

  it('says a renewal in the grace is added to the old end date', async () => {
    freeze();
    const page = await loaded({ [`GET ${BASE}`]: overview({ plans: [{ ...starter, new_ends_at: { '1': '2027-01-11T11:00:00+02:00' } }, pro] }, { has_active_subscription: false, days_remaining: null, subscription_ends_at: '2026-12-12T10:00:00+02:00' }) });

    await press(byRole(page.root, 'button', 'Renew'));
    const confirm = await dialogNamed(page.root, /Confirm subscription/);

    expect(hasText(confirm, 'The new period is added after your current end date.')).toBe(true);
    expect(hasText(confirm, 'starts today')).toBe(false);
    expect(hasText(confirm, 'Access continues until Jan 11, 2027.')).toBe(true);
  });

  it('starts from today when the current plan has already ended', async () => {
    freeze();
    const page = await loaded({ [`GET ${BASE}`]: overview({ plans: [{ ...starter, adds_to_current_end: false, new_ends_at: { '1': '2027-01-12T11:00:00+02:00', '12': '2027-12-08T11:00:00+02:00' } }, pro] }, { has_active_subscription: false, days_remaining: null, subscription_ends_at: '2026-12-01T10:00:00+02:00' }) });

    await press(byRole(page.root, 'button', 'Renew'));
    const confirm = await dialogNamed(page.root, /Confirm subscription/);

    expect(hasText(confirm, 'Your new plan starts today and runs for 1 month.')).toBe(true);
    expect(hasText(confirm, 'Access continues until Jan 12, 2027.')).toBe(true);
    expect(hasText(confirm, 'added after your current end date')).toBe(false);
  });

  it('warns that another plan loses the remaining days and starts today', async () => {
    freeze();
    const page = await loaded({ [`GET ${BASE}`]: overview({ plans: [starter, { ...pro, new_ends_at: { '1': '2027-01-12T11:00:00+02:00', '12': '2027-12-08T11:00:00+02:00' } }] }, ENDING) });
    const confirm = await confirmFor(page, 'Switch to Pro');

    expect(hasText(confirm, 'The 7 remaining days on your current plan will be lost. The new plan starts today.')).toBe(true);
    expect(hasText(confirm, 'Access continues until Jan 12, 2027.')).toBe(true);
  });

  it.each([
    ['cancelled, with access reported as inactive', { has_active_subscription: false, is_cancelled_grace_period: true, days_remaining: 1 }, 'The 1 remaining day on your current plan will be lost.'],
    ['on a free trial', { current_plan_id: 'trial', days_remaining: 9 }, 'The 9 remaining days on your current plan will be lost.'],
    ['ending later today', { days_remaining: 0, subscription_ends_at: '2026-12-13T23:00:00+02:00' }, 'The time left today on your current plan will be lost.'],
  ])('warns about the remaining time when %s', async (_state, account, warning) => {
    freeze();
    const page = await loaded({ [`GET ${BASE}`]: overview({ plans: [{ ...starter, is_current: false }, pro] }, { ...ENDING, ...account }) });

    expect(byRole(page.root, 'button', 'Renew')).toBeNull();
    expect(hasText(await confirmFor(page, 'Switch to Pro'), warning)).toBe(true);
  });

  it('gives no warning about lost days once the plan has ended', async () => {
    freeze();
    const page = await loaded({ [`GET ${BASE}`]: overview({}, { has_active_subscription: false, days_remaining: null, subscription_ends_at: '2026-12-01T10:00:00+02:00' }) });

    expect(hasText(await confirmFor(page, 'Switch to Pro'), 'will be lost')).toBe(false);
  });

  it('disables Renew while renewal is locked and says when it opens', async () => {
    const page = await loaded({ [`GET ${BASE}`]: overview({ subscribe_locked: true, subscribe_locked_message: 'Locked.' }, { renewal_opens_at_label: 'Jul 17, 2026', renewal_opens_at_time_label: '6:00 PM' }) });

    expect(hasText(page.root, 'Renewal opens on Jul 17, 2026 at 6:00 PM.')).toBe(true);
    expect(byRole(page.root, 'button', 'Renew')?.hasAttribute('disabled')).toBe(true);
    const plans = await openPlans(page.root);
    expect(hasText(plans, 'Renewal opens on Jul 17, 2026 at 6:00 PM.')).toBe(true);
    expect(byRole(plans, 'button', 'Renew')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(plans, 'button', 'Switch to Pro')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(plans, 'button', /Cancel subscription/)).toBeNull();
  });

  it('shows no Renew button when the current plan is not offered', async () => {
    const page = await loaded({ [`GET ${BASE}`]: overview({ plans: [pro] }) });

    expect(byRole(page.root, 'button', 'Renew')).toBeNull();
    expect(byRole(await openPlans(page.root), 'button', 'Renew')).toBeNull();
  });

  it('words the warning and the lock in Arabic', async () => {
    freeze();
    const page = await renderPage(<SubscriptionPage />, { path: '/physio-dashboard/subscription', locale: 'ar', numerals: 'latn', routes: { [`GET ${BASE}`]: overview({ subscribe_locked: true }, { ...ENDING, renewal_opens_at_label: 'Jul 17, 2026', renewal_opens_at_time_label: '6:00 PM' }) } });

    await waitFor(() => hasText(page.root, 'يُفتح التجديد في 17 يوليو 2026 الساعة'), 'the lock notice');
    expect(byRole(page.root, 'button', 'تجديد')).not.toBeNull();
  });
});

describe('SubscriptionPage: cancel', () => {
  it('cancels from the Manage menu, keeping access to the current end date', async () => {
    const page = await loaded({ [`POST ${BASE}/cancel`]: { data: { ends_at_label: 'Dec 1, 2026' } } });

    await key(byRole(page.root, 'button', 'Manage'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Cancel subscription')));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Access continues until Dec 1, 2026.')).toBe(true);
    expect(hasText(dialog, 'No days are added or removed.')).toBe(true);
    expect(hasText(dialog, '7 days')).toBe(false);
    expect(hasText(dialog, /\blose\b/)).toBe(false);
    await press(byRole(dialog, 'button', 'Confirm cancellation'));

    await waitFor(() => page.api.calls(`POST ${BASE}/cancel`).length === 1);
  });
});

describe('SubscriptionPage: checkout mode', () => {
  it('words the demo checkout only for demo', async () => {
    const demo = await loaded();
    expect(hasText(await confirmFor(demo, 'Switch to Pro'), 'Demo checkout completes instantly')).toBe(true);
    demo.unmount();

    const whish = await loaded({ [`GET ${BASE}`]: overview({ checkout_mode: 'whish' }) });
    const confirm = await confirmFor(whish, 'Switch to Pro');
    expect(hasText(confirm, 'You will be taken to Whish to pay.')).toBe(true);
    expect(hasText(confirm, 'Demo checkout')).toBe(false);
    expect(hasText(confirm, 'no card')).toBe(false);
  });

  it('only offers to contact us when online payment is not available', async () => {
    const page = await loaded({ [`GET ${BASE}`]: overview({ checkout_mode: 'contact' }) });

    expect(byRole(page.root, 'link', 'Contact us')?.getAttribute('href')).toBe('/en/contact');
    expect(byRole(page.root, 'button', 'Renew')).toBeNull();
    const plans = await openPlans(page.root);
    expect(hasText(plans, 'Online payment is not available right now.')).toBe(true);
    expect(allByRole(plans, 'link', 'Contact us')).toHaveLength(2);
    expect(byRole(plans, 'button', /^(Renew|Switch to .*)$/)).toBeNull();
  });

  it('sends an account without a plan to contact us as well', async () => {
    const page = await loaded({ [`GET ${BASE}`]: overview({ checkout_mode: 'contact' }, { has_active_subscription: false, current_plan: null, current_plan_id: null, days_remaining: null }) });

    expect(byRole(page.root, 'link', 'Contact us')?.getAttribute('href')).toBe('/en/contact');
    expect(byRole(page.root, 'button', 'Choose a plan')).toBeNull();
  });
});

describe('SubscriptionPage: refused checkout', () => {
  it('offers to continue a payment that is already open', async () => {
    const message = 'You have a payment in progress. Continue that payment, or try again in an hour.';
    const page = await loaded({ [`POST ${BASE}`]: reply(422, { message, errors: { subscription: [message] }, data: { payment_in_progress: { collect_url: 'https://whish.test/pay/open' } } }) });
    const confirm = await confirmFor(page, 'Switch to Pro');

    await press(byRole(confirm, 'button', 'Confirm & subscribe'));

    const link = await waitFor(() => byRole(page.root, 'link', 'Continue payment'), 'the continue link');
    expect(link.getAttribute('href')).toBe('https://whish.test/pay/open');
    expect(byRole(page.root, 'alert', /You have a payment in progress\./)).not.toBeNull();
    await waitForGone(() => byRole(page.root, 'dialog', /Confirm subscription/));
  });

  it('reloads the account after any other refusal', async () => {
    const page = await loaded({ [`POST ${BASE}`]: invalid({ subscription: ['Plan changes are unavailable right now.'] }) });
    const confirm = await confirmFor(page, 'Switch to Pro');
    const before = page.api.calls(`GET ${BASE}`).length;

    await press(byRole(confirm, 'button', 'Confirm & subscribe'));

    await waitFor(() => page.api.calls(`GET ${BASE}`).length > before, 'the reload');
    await waitForGone(() => byRole(page.root, 'dialog', /Confirm subscription/));
    expect(byRole(page.root, 'link', 'Continue payment')).toBeNull();
  });

  it('keeps the Whish result on screen when the account is read again', async () => {
    const page = await loaded({ [`GET ${BASE}`]: overview({ whish_flash: { type: 'error', message: 'Payment failed.' } }) });
    page.api.on(`GET ${BASE}`, overview({}, { days_remaining: 23 }));

    await act(async () => { await page.client.invalidateQueries(); });

    await waitFor(() => hasText(page.root, '23 days left'));
    expect(byRole(page.root, 'alert', /Payment failed\./)).not.toBeNull();
  });
});

describe('SubscriptionPage: history', () => {
  it('shows each history row as a labelled card below 1024px, with the note button', async () => {
    restoreMedia = mockMedia(['(max-width: 1023px)'], 800);
    const page = await loaded({ [`GET ${BASE}/history`]: history([historyRow('h2', { record_type: 'validity_days', has_notes: true, notes_full: 'Thanks for the referral.', status_label: 'Granted', status_variant: 'info' })]) });
    await press(byRole(page.root, 'radio', 'Subscription history'));
    const card = await waitFor(() => page.root.querySelector('[data-slot="labelled-row-card"]'), 'the row card');

    expect(page.root.querySelector('table')).toBeNull();
    for (const label of ['Plan', 'Duration', 'Total price', 'Discount', 'Status', 'Date']) expect(hasText(card as HTMLElement, label)).toBe(true);
    expect(hasText(card as HTMLElement, 'Nov 3, 2026')).toBe(true);
    await press(byRole(card as HTMLElement, 'button', 'View bonus days note'));
    expect(hasText(await waitFor(() => byRole(page.root, 'alertdialog')), 'Thanks for the referral.')).toBe(true);
  });

  it('links the receipt of a paid row, and nothing on a row without one', async () => {
    const page = await renderPage(<SubscriptionPage />, { path: '/physio-dashboard/subscription?tab=history', routes: { [`GET ${BASE}`]: overview(), [`GET ${BASE}/history`]: history([historyRow('paid', { receipt_url: '/api/physio/subscription/payments/x/receipt' }), historyRow('free', { receipt_url: null })]) } });
    await waitFor(() => hasText(page.root, 'Receipt'), 'the receipt link');
    const links = [...page.root.querySelectorAll<HTMLAnchorElement>('a[download]')];
    expect(links.length).toBeGreaterThan(0);
    expect(new Set(links.map((link) => link.getAttribute('href')))).toEqual(new Set(['/api/physio/subscription/payments/x/receipt']));
  });

  it('writes the history status from its variant, and falls back to the server label for an unknown one', async () => {
    const rows = [
      historyRow('a', { status_variant: 'success', status_label: 'Active' }),
      historyRow('b', { status_variant: 'danger', status_label: 'Cancelled' }),
      historyRow('c', { status_variant: 'gray', status_label: 'Expired' }),
      historyRow('d', { status_variant: 'info', status_label: 'Granted' }),
      historyRow('e', { status_variant: 'weird' as SubscriptionHistoryRow['status_variant'], status_label: 'Pending review' }),
    ];
    const ar = await renderPage(<SubscriptionPage />, { path: '/physio-dashboard/subscription?tab=history', locale: 'ar', routes: { [`GET ${BASE}`]: overview(), [`GET ${BASE}/history`]: history(rows) } });
    await waitFor(() => hasText(ar.root, 'Pending review'), 'the history rows');

    for (const label of ['نشط', 'ملغى', 'منتهٍ', 'ممنوح']) expect(hasText(ar.root, label)).toBe(true);
    for (const label of ['Active', 'Cancelled', 'Expired', 'Granted']) expect(badgeVariant(ar.root, label)).toBeUndefined();
  });

  it('loads the history when its tab opens, and says when there is none', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'radio', 'Subscription history'));

    await waitFor(() => hasText(page.root, 'No subscription history yet'));
    expect(page.api.last(`GET ${BASE}/history`)?.params).toEqual({ page: 1, order: 'newest', date: 'all', record_type: 'all' });
  });

  it('shows bonus days with their note', async () => {
    const page = await loaded({ [`GET ${BASE}/history`]: history([historyRow('h1'), historyRow('h2', { record_type: 'validity_days', has_notes: true, notes_full: 'Thanks for the referral.' })]) });
    await press(byRole(page.root, 'radio', 'Subscription history'));
    await waitFor(() => hasText(page.root, 'Bonus days'));

    await press(byRole(page.root, 'button', 'View bonus days note'));
    const note = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(note, 'Thanks for the referral.')).toBe(true);
  });

  it('filters a long history, with different copy when nothing matches', async () => {
    const rows = Array.from({ length: 10 }, (_, index) => historyRow(`h${index}`));
    const page = await loaded({ [`GET ${BASE}/history`]: (request: RecordedRequest) => (request.params?.record_type === 'validity_days' ? history([], 10) : history(rows, 10)) });
    await press(byRole(page.root, 'radio', 'Subscription history'));
    await waitFor(() => byLabel(page.root, 'Show'));

    await choose(byLabel(page.root, 'Show'), 'validity_days');

    await waitFor(() => hasText(page.root, 'No records match'));
    expect(page.api.last(`GET ${BASE}/history`)?.params).toMatchObject({ record_type: 'validity_days', page: 1 });
  });

  it('clears the history filters with one button, shown only while a filter is set', async () => {
    const rows = Array.from({ length: 10 }, (_, index) => historyRow(`h${index}`));
    const page = await loaded({ [`GET ${BASE}/history`]: history(rows, 10) });
    await press(byRole(page.root, 'radio', 'Subscription history'));
    await waitFor(() => byLabel(page.root, 'Order'));
    expect(byRole(page.root, 'button', 'Clear')).toBeNull();

    await choose(byLabel(page.root, 'Order'), 'oldest');
    await waitFor(() => page.api.last(`GET ${BASE}/history`)?.params?.order === 'oldest');
    await press(byRole(page.root, 'button', 'Clear'));

    await waitFor(() => page.api.last(`GET ${BASE}/history`)?.params?.order === 'newest');
    expect(page.api.last(`GET ${BASE}/history`)?.params).toEqual({ page: 1, order: 'newest', date: 'all', record_type: 'all' });
  });

  it('shows a retryable error when the history fails to load', async () => {
    const page = await loaded({ [`GET ${BASE}/history`]: reply(500, {}) });
    await press(byRole(page.root, 'radio', 'Subscription history'));
    await waitFor(() => byRole(page.root, 'alert'), 'the history error');
    const before = page.api.calls(`GET ${BASE}/history`).length;

    page.api.on(`GET ${BASE}/history`, history([historyRow('h1')]));
    await press(byRole(page.root, 'button', 'Try again'));

    await waitFor(() => page.api.calls(`GET ${BASE}/history`).length > before);
    await waitFor(() => hasText(page.root, 'Nov 3, 2026'), 'the history rows');
  });

  it('keeps the rows on screen while another page of the history loads', async () => {
    let release: (value: unknown) => void = () => undefined;
    const rows = Array.from({ length: 10 }, (_, index) => historyRow(`h${index}`, { plan_name: { text: `Plan ${index}`, title: '' } }));
    const paged = { ...history(rows, 25), data: { ...history(rows, 25).data, meta: { current_page: 1, last_page: 3, per_page: 10, total: 25 } } };
    const page = await loaded({ [`GET ${BASE}/history`]: paged });
    await press(byRole(page.root, 'radio', 'Subscription history'));
    await waitFor(() => hasText(page.root, 'Plan 3'));

    page.api.on(`GET ${BASE}/history`, () => new Promise((resolve) => { release = resolve; }));
    await press(byRole(page.root, 'button', 'Go to next page'));
    await waitFor(() => page.api.last(`GET ${BASE}/history`)?.params?.page === 2);

    expect(hasText(page.root, 'Plan 3')).toBe(true);
    expect(page.root.querySelector('[data-slot="table-overlay"]')).not.toBeNull();
    release(paged);
  });
});

describe('SubscriptionPage: tab in the URL', () => {

  it('starts on the history tab when the page loads with ?tab=history', async () => {
    const page = await renderPage(<SubscriptionPage />, {
      path: '/physio-dashboard/subscription?tab=history&x=1',
      routes: { [`GET ${BASE}`]: overview(), [`GET ${BASE}/history`]: history([historyRow('h1')]) },
    });

    await waitFor(() => hasText(page.root, 'Nov 3, 2026'), 'the history rows');
    expect(byRole(page.root, 'radio', 'Subscription history')?.getAttribute('aria-checked')).toBe('true');
  });

  it('treats a missing or unknown tab as the plan tab', async () => {
    const page = await renderPage(<SubscriptionPage />, { path: '/physio-dashboard/subscription?tab=nope', routes: { [`GET ${BASE}`]: overview(), [`GET ${BASE}/history`]: history([]) } });

    await waitFor(() => byRole(page.root, 'radiogroup', 'Subscription sections'));
    expect(byRole(page.root, 'radio', 'Plan')?.getAttribute('aria-checked')).toBe('true');
    expect(page.api.calls(`GET ${BASE}/history`)).toHaveLength(0);
  });

  it('writes the tab to the URL by replacing the entry and keeps the other params', async () => {
    const page = await renderPage(<SubscriptionPage />, { path: '/physio-dashboard/subscription?x=1', routes: { [`GET ${BASE}`]: overview(), [`GET ${BASE}/history`]: history([]) } });
    await waitFor(() => byRole(page.root, 'radiogroup', 'Subscription sections'));

    await press(byRole(page.root, 'radio', 'Subscription history'));
    expect(new URLSearchParams(page.location().search).get('tab')).toBe('history');
    expect(new URLSearchParams(page.location().search).get('x')).toBe('1');

    await press(byRole(page.root, 'radio', 'Plan'));
    expect(new URLSearchParams(page.location().search).get('tab')).toBe('plan');
    expect(new URLSearchParams(page.location().search).get('x')).toBe('1');
  });
});
