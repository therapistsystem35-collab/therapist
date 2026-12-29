// @vitest-environment jsdom
import { act } from 'react';
import { afterEach, describe, expect, it } from 'vitest';
import { bodyOf, reply, type Handler } from '@/test/api';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { AdminDashboard as Payload } from '../../lib/api/admin/dashboard';
import { AdminDashboard } from './Dashboard';

function dashboard(extra: Partial<Payload> = {}): { data: Payload } {
  return {
    data: {
      therapist_stats: { total: 42, active: 40, expiring_soon: 3, states: { active: 35, expiring: 3, grace: 1, read_only: 1, cancelled: 0 } },
      patient_stats: { total: 1250, active: 1200, disabled: 50, open: 300, closed: 950 },
      subscription_stats: { active_count: 38, expiring_seven_days: 4 },
      monthly_revenue: { current_amount: 4200, prior_amount: 3900, current_label: '$4,200', prior_label: '$3,900', has_prior_data: true, change_label: '+7.7%', change_positive: true },
      attention_stats: { expired_subscriptions: 2, payment_alerts: 1, high_storage_users: 5, pending_activations: 3 },
      whatsapp_stats: { activation: 12, reminders: 340, total: 352 },
      storage_labels: { total: '120 GB', average: '2.9 GB' },
      storage_therapist_count: 42,
      recent_activity: [{ text: 'New therapist account created', meta: 'Dr. Maya', time: '2 minutes ago', badge_label: 'New', badge_variant: 'success' }],
      ...extra,
    },
  };
}

const open = (routes: Record<string, Handler> = {}) =>
  renderPage(<AdminDashboard />, { path: '/admin-dashboard', panel: 'admin', routes: { 'GET /admin/dashboard': dashboard(), ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => hasText(page.root, 'Total therapists'), 'the dashboard');
  return page;
}

function presence(detail: { total: number; therapists: number; patients: number; admins: number; therapistIds: number[]; adminIds: number[] }) {
  window.__theralinkPresenceOnline = detail;
  window.dispatchEvent(new CustomEvent('theralink:presence-online', { detail }));
}

afterEach(() => {
  delete window.__theralinkPresenceOnline;
});

describe('AdminDashboard', () => {
  it('shows the empty copy when there is no recent activity', async () => {
    const page = await loaded({ 'GET /admin/dashboard': dashboard({ recent_activity: [] }) });
    expect(hasText(page.root, 'No activity yet')).toBe(true);
    expect(hasText(page.root, 'Audit events will appear here as admins and therapists use the platform.')).toBe(true);
  });

  it('shows the key metrics and what needs attention', async () => {
    const page = await loaded();

    expect(hasText(page.root, 'Total patients1,250')).toBe(true);
    expect(hasText(page.root, '1,200 active · 50 disabled')).toBe(true);
    expect(hasText(page.root, 'vs. $3,900 prior month')).toBe(true);
    expect(hasText(page.root, '+7.7%')).toBe(true);
    expect(hasText(page.root, '2.9 GB avg · Across 42 therapists')).toBe(true);
    expect(hasText(page.root, 'High storage users')).toBe(true);
    expect(hasText(page.root, 'Recent activity')).toBe(true);
    expect(hasText(page.root, 'New therapist account created')).toBe(true);
    expect(hasText(page.root, '2 minutes ago')).toBe(true);
    expect(hasText(page.root, 'Quick actions')).toBe(true);
    expect(hasText(page.root, 'Review therapists')).toBe(true);
    expect(hasText(page.root, 'Open settings')).toBe(true);
    expect(hasText(page.root, 'Expires in 2–7 daysExpiring')).toBe(true);
  });

  it('counts who is online live, and names the admins and therapists on request', async () => {
    const page = await loaded({ 'POST /admin/dashboard/online-accounts': { data: [{ name: 'Admin Lina', role: 'admin', is_you: true }, { name: 'Dr. Maya Saab', role: 'therapist', is_you: false }] } });
    expect(hasText(page.root, 'Connecting…')).toBe(true);

    await act(async () => presence({ total: 5, therapists: 1, patients: 3, admins: 1, therapistIds: [7], adminIds: [1] }));
    expect(hasText(page.root, 'Live · 1 therapists · 3 patients · 1 admins')).toBe(true);

    await press(byRole(page.root, 'button', 'View online accounts'));
    const sheet = await waitFor(() => (hasText(page.root, 'Admin Lina') && byRole(page.root, 'dialog')) || null, 'the online accounts');
    expect(bodyOf(page.api.last('POST /admin/dashboard/online-accounts'))).toEqual({ ids: [1, 7] });
    expect(hasText(sheet, 'Admin LinaYou')).toBe(true);
  });

  it('says when the platform is empty and when no one is connected', async () => {
    const page = await loaded({ 'GET /admin/dashboard': dashboard({ therapist_stats: { total: 0, active: 0, expiring_soon: 0, states: { active: 0, expiring: 0, grace: 0, read_only: 0, cancelled: 0 } }, patient_stats: { total: 0, active: 0, disabled: 0, open: 0, closed: 0 }, monthly_revenue: { current_amount: 0, prior_amount: 0, current_label: '$0', prior_label: '$0', has_prior_data: false, change_label: null, change_positive: false } }) });

    expect(hasText(page.root, 'No therapists yet')).toBe(true);
    expect(hasText(page.root, 'No patients yet')).toBe(true);
    expect(hasText(page.root, 'No prior-month data yet')).toBe(true);

    await act(async () => presence({ total: 0, therapists: 0, patients: 0, admins: 0, therapistIds: [], adminIds: [] }));
    expect(hasText(page.root, 'No one connected')).toBe(true);
  });

  it('shows busy cards, not zeros, while the dashboard loads', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await open({ 'GET /admin/dashboard': () => new Promise((resolve) => { release = resolve; }) });

    expect(page.root.querySelectorAll('[aria-busy="true"]').length).toBeGreaterThanOrEqual(8);
    expect(hasText(page.root, 'No therapists yet')).toBe(false);
    release(dashboard());
    await waitFor(() => hasText(page.root, 'Total patients1,250'));
  });

  it('labels each attention card with its urgency and what it counts', async () => {
    const page = await loaded();

    expect(hasText(page.root, 'Expired subscriptionsExpired2')).toBe(true);
    expect(hasText(page.root, 'Payment alertsOverdue1')).toBe(true);
    expect(hasText(page.root, 'Therapists who have not completed their first login yet.')).toBe(true);
  });

  it('retries a failed load', async () => {
    const page = await open({ 'GET /admin/dashboard': reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on('GET /admin/dashboard', dashboard());
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Total therapists'));
  });
});
