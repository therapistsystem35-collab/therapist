// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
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

describe('GlobalPopups', () => {
  it('shows the referral gift first, then the expiry notice, one at a time', async () => {
    const page = await open({ referral_gift: true, expiry_notice: { show_plan_grace: true, plan_grace_days_remaining: 3, subscription_path: '/physio-dashboard/subscription' }, daily_briefing_seen_today: true });
    const gift = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(gift, 'You got a free month!')).toBe(true);

    expect(byRole(gift, 'button', 'Cancel')).toBeNull();
    expect(document.activeElement).toBe(byRole(gift, 'button', 'Got it'));
    await press(byRole(gift, 'button', 'Got it'));
    expect(page.api.calls('POST /physio/popups/referral-gift/dismiss')).toHaveLength(1);

    const expiry = await waitFor(() => (hasText(page.root, 'Plan expired') ? byRole(page.root, 'alertdialog') : null), 'the expiry notice');
    expect(hasText(expiry, 'Renew within 3 days to keep adding and changing records.')).toBe(true);
  });

  it('dismisses the expiry notice and goes to the subscription page', async () => {
    const page = await open({ referral_gift: false, expiry_notice: { show_plan_grace: true, plan_grace_days_remaining: 1, subscription_path: '/physio-dashboard/subscription' }, daily_briefing_seen_today: true });
    const expiry = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(expiry, 'Renew within 1 day')).toBe(true);

    expect(byRole(expiry, 'button', 'Cancel')).toBeNull();
    expect(byRole(expiry, 'button', 'Confirm')).toBeNull();
    await press(byRole(expiry, 'button', 'Renew now'));

    expect(page.api.calls('POST /physio/popups/expiry-notice/dismiss')).toHaveLength(1);
    expect(page.location().pathname).toBe('/physio-dashboard/subscription');
  });

  it('says today on the last day of grace, never "within 0 days"', async () => {
    const page = await open({ referral_gift: false, expiry_notice: { show_plan_grace: true, plan_grace_days_remaining: 0, subscription_path: '/physio-dashboard/subscription' }, daily_briefing_seen_today: true });
    const expiry = await waitFor(() => byRole(page.root, 'alertdialog'));

    expect(hasText(expiry, 'Your plan has expired. Renew today to keep adding and changing records.')).toBe(true);
    expect(hasText(expiry, '0 days')).toBe(false);
  });

  it('dismisses the expiry notice and stays on the page', async () => {
    const page = await open({ referral_gift: false, expiry_notice: { show_plan_grace: true, plan_grace_days_remaining: 1, subscription_path: '/physio-dashboard/subscription' }, daily_briefing_seen_today: true });
    const expiry = await waitFor(() => byRole(page.root, 'alertdialog'));

    await press(byRole(expiry, 'button', 'Dismiss'));

    expect(page.api.calls('POST /physio/popups/expiry-notice/dismiss')).toHaveLength(1);
    expect(page.location().pathname).toBe('/physio-dashboard');
  });

  it('does not open the briefing by itself on portal entry', async () => {
    const page = await open({ ...quiet, daily_briefing_seen_today: false });
    await waitFor(() => page.api.calls('GET /physio/popups').length > 0);
    expect(byRole(page.root, 'dialog')).toBeNull();
    expect(page.api.calls('POST /physio/daily-briefing')).toHaveLength(0);
  });

  it('opens on demand and shows the day', async () => {
    const page = await open(quiet);
    await waitFor(() => page.api.calls('GET /physio/popups').length > 0);

    await act(async () => openDailyBriefing());
    const sheet = await waitFor(() => (hasText(page.root, 'Good morning, Maya') ? byRole(page.root, 'dialog') : null), 'the briefing');

    expect(page.api.calls('POST /physio/daily-briefing')).toHaveLength(1);
    expect(hasText(sheet, 'Saturday, 7 November')).toBe(true);
    expect(hasText(sheet, 'Rana Haddad')).toBe(true);
    expect(hasText(sheet, '+2 more on the schedule')).toBe(true);
    expect(hasText(sheet, 'Knee pain')).toBe(true);
    expect(hasText(sheet, '12 days since last visit')).toBe(true);
    expect(byRole(sheet, 'link', 'Omar Khalil')?.getAttribute('href')).toBe('/physio-dashboard/patients/case?id=c1');
    expect(hasText(sheet, 'Tuesdays are your busiest day.')).toBe(true);
    expect(hasText(sheet, '$1,800')).toBe(true);

    await press(byRole(sheet, 'button', 'Got it'));
    await waitForGone(() => byRole(page.root, 'dialog'));
  });

  it('opens on demand, with the empty state when the briefing cannot load', async () => {
    const page = await open(quiet, { 'POST /physio/daily-briefing': { status: 500, data: {} } });
    await waitFor(() => page.api.calls('GET /physio/popups').length > 0);

    await act(async () => openDailyBriefing());
    const sheet = await waitFor(() => (hasText(page.root, 'Your daily briefing') ? byRole(page.root, 'dialog') : null), 'the empty briefing');
    expect(hasText(sheet, 'Today')).toBe(true);
  });

  it('words the expiry notice and the briefing counts in Arabic with plural forms', async () => {
    const todayLabel = new Date().toLocaleDateString('en-US', { weekday: 'long', month: 'short', day: 'numeric' });
    const page = await renderPage(<GlobalPopups />, {
      path: '/physio-dashboard',
      route: '/physio-dashboard/*',
      locale: 'ar',
      routes: {
        'GET /physio/popups': { data: { referral_gift: false, expiry_notice: { show_plan_grace: true, plan_grace_days_remaining: 2, subscription_path: '/physio-dashboard/subscription' }, daily_briefing_seen_today: true } },
        'POST /physio/popups/expiry-notice/dismiss': {},
        'POST /physio/daily-briefing': { data: { ...briefing, date_label: todayLabel, today_appointment_count: 4, follow_ups: [{ ...briefing.follow_ups[0], days_since_last_session: 2 }], follow_up_total: 4 } },
      },
    });
    const expiry = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(expiry, 'جدّد اشتراكك خلال يومين لتتمكن من مواصلة إضافة السجلات وتعديلها')).toBe(true);
    expect(byRole(expiry, 'button', 'تجاهل')).not.toBeNull();
    expect(byRole(expiry, 'button', 'جدّد الآن')).not.toBeNull();
    await press(byRole(expiry, 'button'));

    await act(async () => openDailyBriefing());
    const sheet = await waitFor(() => (hasText(page.root, 'Good morning, Maya') ? byRole(page.root, 'dialog') : null), 'the briefing');
    const weekday = new Intl.DateTimeFormat('ar-u-nu-arab', { weekday: 'long' }).format(new Date());
    expect(hasText(sheet, weekday)).toBe(true);
    expect(hasText(sheet, 'يومان منذ آخر زيارة')).toBe(true);
    expect(hasText(sheet, '+٣ متابعات أخرى')).toBe(true);
    expect(hasText(sheet, '+٣ مواعيد أخرى في الجدول')).toBe(true);
  });
});
