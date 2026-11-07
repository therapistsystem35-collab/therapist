// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, describe, expect, it } from 'vitest';
import type { Handler } from '@/test/api';
import { byRole, hasText, press, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { GlobalPopups, openDailyBriefing } from './GlobalPopups';

const quiet = { referral_gift: false, expiry_notice: null, daily_briefing_seen_today: true };

const briefing = {
  greeting: 'Good morning, Maya',
  date_label: 'Saturday, 7 November',
  today_appointment_count: 3,
  today_appointments: [{ time_label: '09:00', patient_name: 'Rana Haddad', type_label: 'Follow-up', status: 'scheduled' }],
  follow_ups: [{ patient_name: 'Omar Khalil', case_title: 'Knee pain', days_since_last_session: 12, case_url: '/physio-dashboard/patients/case?id=c1' }],
  follow_up_total: 1,
  open_case_count: 8,
  unread_notification_count: 4,
  upcoming_week_count: 11,
  missed_week_count: 1,
  insight_message: 'Tuesdays are your busiest day.',
  month_revenue_formatted: '$2,400',
  month_expenses_formatted: '$600',
  month_net_formatted: '$1,800',
  urls: { appointments: '/physio-dashboard/appointments', patients: '/physio-dashboard/patients', notifications: '/physio-dashboard/notifications', analysis: '/physio-dashboard/analysis', income_statement: '/physio-dashboard/income-statement' },
};

const desktopMatchMedia = window.matchMedia;

function onDesktop(): void {
  window.matchMedia = (query: string) =>
    ({ matches: query.includes('min-width: 1024px'), media: query, onchange: null, addEventListener() {}, removeEventListener() {}, addListener() {}, removeListener() {}, dispatchEvent: () => false }) as MediaQueryList;
}

const open = (popups: unknown, extra: Record<string, Handler> = {}) =>
  renderPage(<GlobalPopups />, {
    path: '/physio-dashboard',
    route: '/physio-dashboard/*',
    routes: {
      'GET /physio/popups': { data: popups },
      'POST /physio/popups/referral-gift/dismiss': {},
      'POST /physio/popups/expiry-notice/dismiss': {},
      'POST /physio/daily-briefing': { data: briefing },
      ...extra,
    },
  });

afterEach(() => {
  window.matchMedia = desktopMatchMedia;
});

describe('GlobalPopups', () => {
  it('shows the referral gift first, then the expiry notice, one at a time', async () => {
    const page = await open({ referral_gift: true, expiry_notice: { show_plan_grace: true, plan_grace_days_remaining: 3, subscription_path: '/physio-dashboard/subscription' }, daily_briefing_seen_today: true });
    const gift = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(gift, 'You got a free month!')).toBe(true);

    await press(byRole(gift, 'button', 'Confirm'));
    expect(page.api.calls('POST /physio/popups/referral-gift/dismiss')).toHaveLength(1);

    const expiry = await waitFor(() => (hasText(page.root, 'Plan expired') ? byRole(page.root, 'alertdialog') : null), 'the expiry notice');
    expect(hasText(expiry, 'Resubscribe within 3 days to avoid losing access')).toBe(true);
  });

  it('dismisses the expiry notice and goes to the subscription page', async () => {
    const page = await open({ referral_gift: false, expiry_notice: { show_plan_grace: true, plan_grace_days_remaining: 1, subscription_path: '/physio-dashboard/subscription' }, daily_briefing_seen_today: true });
    const expiry = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(expiry, 'Resubscribe within 1 day')).toBe(true);

    await press(byRole(expiry, 'button', 'Confirm'));

    expect(page.api.calls('POST /physio/popups/expiry-notice/dismiss')).toHaveLength(1);
    expect(page.location().pathname).toBe('/physio-dashboard/subscription');
  });

  it('opens the briefing by itself once a day on a desktop, and shows the day', async () => {
    onDesktop();
    const page = await open({ ...quiet, daily_briefing_seen_today: false });
    const sheet = await waitFor(() => (hasText(page.root, 'Good morning, Maya') ? byRole(page.root, 'dialog') : null), 'the briefing');

    expect(page.api.calls('POST /physio/daily-briefing')).toHaveLength(1);
    expect(hasText(sheet, 'Saturday, 7 November')).toBe(true);
    expect(hasText(sheet, 'Rana Haddad')).toBe(true);
    expect(hasText(sheet, '+2 more on the schedule')).toBe(true);
    expect(hasText(sheet, 'Knee pain · 12d since last visit')).toBe(true);
    expect(byRole(sheet, 'link', 'Omar Khalil')?.getAttribute('href')).toBe('/physio-dashboard/patients/case?id=c1');
    expect(hasText(sheet, 'Tuesdays are your busiest day.')).toBe(true);
    expect(hasText(sheet, '$1,800')).toBe(true);

    await press(byRole(sheet, 'button', 'Got it'));
    await waitForGone(() => byRole(page.root, 'dialog'));
  });

  it('does not open the briefing by itself on a phone, already seen, or behind another popup', async () => {
    const phone = await open({ ...quiet, daily_briefing_seen_today: false });
    await waitFor(() => phone.api.calls('GET /physio/popups').length > 0);
    expect(byRole(phone.root, 'dialog')).toBeNull();
    phone.unmount();

    onDesktop();
    const behindGift = await open({ ...quiet, referral_gift: true, daily_briefing_seen_today: false });
    await waitFor(() => byRole(behindGift.root, 'alertdialog'));
    expect(behindGift.api.calls('POST /physio/daily-briefing')).toHaveLength(0);
  });

  it('opens on demand, with the empty state when the briefing cannot load', async () => {
    const page = await open(quiet, { 'POST /physio/daily-briefing': { status: 500, data: {} } });
    await waitFor(() => page.api.calls('GET /physio/popups').length > 0);

    await act(async () => openDailyBriefing());
    const sheet = await waitFor(() => (hasText(page.root, 'Your daily briefing') ? byRole(page.root, 'dialog') : null), 'the empty briefing');
    expect(hasText(sheet, 'Today')).toBe(true);
  });
});
