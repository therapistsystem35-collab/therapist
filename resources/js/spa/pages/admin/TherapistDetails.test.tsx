// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { invalid, reply } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, typeInto, waitFor } from '@/test/dom';
import { mockMedia } from '@/test/media';
import { renderPage } from '@/test/renderPage';
import { toast } from '../../lib/toast/toast';
import { TherapistDetailsPage } from './TherapistDetails';

vi.mock('../../lib/toast/toast', () => ({ toast: vi.fn() }));

/*
 * Characterisation test (UI standardization, Phase 0) for the admin therapist page: the header rules,
 * the four tabs (each loads its own data only once opened) and the writes behind each action.
 */

const TID = 'enc/th+1';
const URL = `/admin-dashboard/therapist-details?therapist_id=${encodeURIComponent(TID)}`;
const BASE = `/admin/therapists/${encodeURIComponent(TID)}`;
const DETAIL = 'GET /admin/therapists/:id';

const pageMeta = (total = 1, page = 1) => ({ total, per_page: 10, current_page: page, last_page: Math.max(1, Math.ceil(total / 10)) });

function detail(extra: Record<string, unknown> = {}) {
  return {
    data: {
      id: TID,
      name: 'Dr. Maya Saab',
      email: 'maya@example.test',
      initials: 'MS',
      is_active: true,
      can_edit_patient_identity: false,
      can_resend_activation: false,
      has_known_password: false,
      account_status: 'Active',
      subscription_plan: 'Pro',
      subscription_status: 'Active',
      total_patients: 12,
      patient_limit_breakdown: '50 + 10',
      extra_patients: 10,
      plan_max_patients: 50,
      plan_max_patients_unlimited: false,
      max_patients: 60,
      specialty: 'Sports',
      registration_date: '2026-01-02',
      last_login_at: 'Today',
      phone: '+96170111222',
      phone_display: '+961 70 111 222',
      reminder_mode: 'fixed_time',
      reminder_mode_label: 'Fixed time',
      reminder_time_label: '9:00 AM',
      renewal_date: '2026-07-01',
      subscription_ends_at: 'Jul 1, 2026 · 14:30',
      subscription_ends_at_human: 'in 3 weeks',
      subscription_days_remaining: 21,
      subscription_ends_state: 'active',
      edit: { first_name: 'Maya', middle_name: '', last_name: 'Saab', email: 'maya@example.test', phone: '+96170111222', date_of_birth: '', type: 'Sports', license_nb: 'L-1', clinic_address: 'Hamra' },
      export: { status: null, progress_percent: null, current_step: null, patients_processed: null, total_patients: null, eta_seconds: null },
      storage: { used_label: '1.2 GB / 6 GB', quota_label: '6 GB', status: 'normal', used_percent: 20, file_count: 340, remaining_label: '4.8 GB' },
      ...extra,
    },
  };
}

async function open(extra: Record<string, unknown> = {}, routes: Record<string, unknown> = {}) {
  const page = await renderPage(<TherapistDetailsPage />, {
    path: URL,
    routes: {
      [DETAIL]: detail(extra),
      'GET /admin/therapists/:id/subscriptions': { data: { plan: 'Pro', status: 'Active', renewal_date: '', ends_at: '', ends_at_human: '', days_remaining: 21, ends_state: 'active', history: { data: [{ id: 'h1', plan_name: { text: 'Pro', title: '' }, duration: '12 months', total_price: '$120', discount: { text: '10%', title: '' }, notes: { text: 'Welcome gift', title: '' }, status_label: 'Active', status_variant: 'success', created_at: '2026-01-02 14:05' }], meta: pageMeta() }, validity_days: { data: [{ id: 'v1', days: '14 days', notes: { text: 'Goodwill', title: '' }, created_at: '2026-02-01 10:12' }], meta: pageMeta() } } },
      'GET /admin/therapists/:id/quota': { data: { total_patients: 12, max_patients: 60, plan_max_patients: 50, plan_max_patients_unlimited: false, extra_patients: 10, patient_limit_breakdown: '50 + 10', remaining_patients_label: '48', limits: { data: [{ id: 'q1', type_label: 'Patients', amount: '+10', note: { text: 'Trial extension', title: '' }, created_at: '2026-02-03 09:40' }], meta: pageMeta() } } },
      'GET /admin/therapists/:id/activity': { data: { activation: 4, reminders: 21, total: 25, period_label: 'This month' } },
      'GET /admin/therapists/options': { data: { plans: [{ id: 'pl1', name: 'Pro', price: 10, durations: [1, 12], duration_days: null, allows_custom: false, discount: { type: 'percentage', value: 10, label: '10% off', desc: '10% off · valid until 2026-12-31', durations: [12], durations_label: '12 months' } }], phone_countries: [] } },
      ...routes,
    } as never,
  });
  await waitFor(() => byRole(page.root, 'heading', 'Dr. Maya Saab'), 'the therapist name');
  return page;
}

/** Opens the header "More actions" menu and returns it. */
async function openMore(page: Awaited<ReturnType<typeof open>>) {
  await key(byRole(page.root, 'button', 'More actions'), 'Enter');
  return waitFor(() => byRole(document.body, 'menu'), 'the More actions menu');
}
const menuItem = (name: string | RegExp) => byRole(document.body, 'menuitem', name);

/** The card of a section, found by its title. */
const card = (page: Awaited<ReturnType<typeof open>>, title: string): HTMLElement => {
  const heading = allByRole(page.root, 'heading', title)[0];
  return (heading?.closest('[data-slot="card"]') ?? page.root) as HTMLElement;
};

const modal = (page: Awaited<ReturnType<typeof open>>, title: string) => waitFor(() => byRole(page.root, 'dialog', title) ?? byRole(page.root, 'alertdialog', title), `the "${title}" dialog`);

describe('admin therapist details: loading and header', () => {
  it('reads the therapist from ?therapist_id and shows the overview cards, without loading any tab data', async () => {
    const page = await open();

    expect(page.api.last(DETAIL)?.url).toBe(BASE);
    expect(page.meta().title).toBe('Dr. Maya Saab');
    expect(page.meta().breadcrumbs).toEqual([
      { url: '/admin-dashboard/therapists', label: 'Therapists' },
      { url: null, label: 'Dr. Maya Saab' },
    ]);
    expect(hasText(page.root, 'Total patients')).toBe(true);
    expect(hasText(page.root, '12')).toBe(true);
    expect(hasText(page.root, 'Current plan')).toBe(true);
    expect(page.api.requests.map((r) => r.url)).toEqual([BASE]);
    // The admin tab bar (as on Analytics and the blog post form), not the physio record bar.
    expect(page.root.querySelector('[data-appearance="record"]')).toBeNull();
    expect(byRole(page.root, 'tab', 'Profile')).not.toBeNull();
  });

  it('says the therapist is not found, and sends nothing, without an id', async () => {
    const page = await renderPage(<TherapistDetailsPage />, { path: '/admin-dashboard/therapist-details', routes: {}, panel: 'admin' });

    expect(hasText(page.root, 'Therapist not found.')).toBe(true);
    expect(page.api.requests).toEqual([]);
  });

  it('shows a retryable error instead of the tabs when the load fails', async () => {
    const page = await renderPage(<TherapistDetailsPage />, { path: URL, routes: { [DETAIL]: reply(500, {}) }, panel: 'admin' });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(byRole(page.root, 'tab', 'Profile')).toBeNull();
  });

  it('offers resend activation only when the account can be resent one', async () => {
    const without = await open();
    await openMore(without);
    expect(menuItem(/Resend/)).toBeNull();
    without.unmount();

    const withIt = await open({ can_resend_activation: true }, { 'POST /admin/therapists/:id/activation': { data: { queued: true } } });
    await openMore(withIt);
    await press(menuItem(/Resend/));
    await waitFor(() => withIt.api.last('POST /admin/therapists/:id/activation'));
    expect(withIt.api.last('POST /admin/therapists/:id/activation')?.url).toBe(`${BASE}/activation`);
    await waitFor(() => vi.mocked(toast).mock.calls.length > 0, 'the toast');
    expect(vi.mocked(toast).mock.calls.at(-1)?.[0]).toMatchObject({ title: 'Activation link sent. The therapist will receive a WhatsApp message to set their password.' });
  });

  it('suspends the account only after a confirmation, with the new state in the payload', async () => {
    const page = await open({}, { 'PATCH /admin/therapists/:id/active': { data: { is_active: false } } });
    const header = page.root.querySelector('header') as HTMLElement;
    expect(header).not.toBeNull();
    expect(byRole(header, 'switch')).toBeNull();

    await openMore(page);
    await press(menuItem('Suspend account'));
    const ask = await modal(page, 'Suspend account');
    expect(hasText(ask, 'Suspend the account of Dr. Maya Saab?')).toBe(true);
    expect(hasText(ask, 'cannot sign in until the account is activated again')).toBe(true);
    expect(page.api.calls('PATCH /admin/therapists/:id/active')).toHaveLength(0);

    await press(byRole(ask, 'button', 'Suspend account'));
    await waitFor(() => page.api.last('PATCH /admin/therapists/:id/active'));
    expect(page.api.last('PATCH /admin/therapists/:id/active')?.url).toBe(`${BASE}/active`);
    expect(page.api.last('PATCH /admin/therapists/:id/active')?.data).toEqual({ is_active: false });
  });

  it('activates a suspended account after a confirmation, and says Suspended in the header', async () => {
    const page = await open({ is_active: false, account_status: 'Suspended' }, { 'PATCH /admin/therapists/:id/active': { data: { is_active: true } } });
    expect(hasText(page.root, 'Suspended')).toBe(true);
    expect(hasText(page.root, 'Inactive')).toBe(false);

    await openMore(page);
    expect(menuItem('Suspend account')).toBeNull();
    await press(menuItem('Activate account'));
    const ask = await modal(page, 'Activate account');
    expect(hasText(ask, 'Activate the account of Dr. Maya Saab?')).toBe(true);
    expect(page.api.calls('PATCH /admin/therapists/:id/active')).toHaveLength(0);

    await press(byRole(ask, 'button', 'Activate account'));
    await waitFor(() => page.api.last('PATCH /admin/therapists/:id/active'));
    expect(page.api.last('PATCH /admin/therapists/:id/active')?.data).toEqual({ is_active: true });
  });

  it('saves the patient identity permission from the Profile tab switch with the new value', async () => {
    const page = await open({}, { 'PATCH /admin/therapists/:id/patient-identity-permission': { data: { can_edit_patient_identity: true } } });
    const identity = card(page, 'Patient identity');
    expect(hasText(identity, 'Can edit patient identity')).toBe(true);

    await press(byRole(identity, 'switch'));
    await waitFor(() => page.api.last('PATCH /admin/therapists/:id/patient-identity-permission'));
    expect(page.api.last('PATCH /admin/therapists/:id/patient-identity-permission')?.url).toBe(`${BASE}/patient-identity-permission`);
    expect(page.api.last('PATCH /admin/therapists/:id/patient-identity-permission')?.data).toEqual({ can_edit_patient_identity: true });
  });

  it('shows the identity facts in the header and copies the email', async () => {
    const written: string[] = [];
    Object.defineProperty(window.navigator, 'clipboard', { value: { writeText: async (text: string) => { written.push(text); } }, configurable: true });
    const page = await open();

    for (const text of ['maya@example.test', '+961 70 111 222', 'Sports', 'Member since Jan 2, 2026']) expect(hasText(page.root, text)).toBe(true);
    await press(byRole(page.root, 'button', 'Copy maya@example.test'));
    await waitFor(() => byRole(page.root, 'button', 'Copied maya@example.test'), 'the copied state');
    expect(written).toEqual(['maya@example.test']);
  });

  it('shows muted "No plan" and never "None · None" for a therapist without a subscription', async () => {
    const page = await open({ subscription_plan: 'None', subscription_status: 'None', subscription_ends_state: 'none', subscription_days_remaining: null, renewal_date: 'N/A' });

    expect(hasText(page.root, 'No plan')).toBe(true);
    expect(hasText(page.root, 'No active subscription')).toBe(true);
    expect(hasText(page.root, 'None')).toBe(false);
  });

  it('shows four key facts under the header, with the patient limit and the formatted end date', async () => {
    const page = await open();
    const facts = byRole(page.root, 'region', 'Key facts') as HTMLElement;

    for (const text of ['Total patients', '12', 'Limit: 50 + 10', 'Current plan', 'Pro', 'Subscription ends', 'Jul 1, 2026', '21 days left', 'Storage used', '20%', '1.2 GB / 6 GB']) expect(hasText(facts, text)).toBe(true);
  });
});

describe('admin therapist details: export', () => {
  it('starts an export only after a confirmation', async () => {
    const page = await open({}, { 'POST /admin/therapists/:id/export': { data: { status: 'pending', progress_percent: 0, current_step: null, patients_processed: 0, total_patients: 12, eta_seconds: null } } });

    await openMore(page);
    await press(menuItem('Export data'));
    const ask = await modal(page, 'Export therapist data');
    expect(hasText(ask, "Generates a downloadable archive of this therapist's patients, cases, sessions, and documents.")).toBe(true);
    expect(hasText(ask, 'Start a full data export for Dr. Maya Saab?')).toBe(true);
    expect(hasText(ask, 'the file expires automatically after 48 hours.')).toBe(true);
    expect(page.api.calls('POST /admin/therapists/:id/export')).toHaveLength(0);

    await press(byRole(ask, 'button', 'Start export'));
    await waitFor(() => page.api.last('POST /admin/therapists/:id/export'));
    expect(page.api.last('POST /admin/therapists/:id/export')?.url).toBe(`${BASE}/export`);
  });

  it('blocks a second export while one is pending or generating, and shows progress', async () => {
    const page = await open({ export: { status: 'generating', progress_percent: 40, current_step: 'Collecting files', patients_processed: 5, total_patients: 12, eta_seconds: 60 } });

    await openMore(page);
    expect(menuItem('Export in progress…')?.getAttribute('aria-disabled') ?? menuItem('Export in progress…')?.getAttribute('data-disabled')).not.toBeNull();
    expect(hasText(page.root, '40%')).toBe(true);
    expect(hasText(page.root, 'Collecting files · 5 of 12 patients · About 1 min remaining')).toBe(true);
    expect(byRole(page.root, 'progressbar', 'Export progress')).not.toBeNull();
  });

  it('says queued while pending, and estimating while the ETA is unknown', async () => {
    const pending = await open({ export: { status: 'pending', progress_percent: 0, current_step: null, patients_processed: null, total_patients: null, eta_seconds: null } });
    expect(hasText(pending.root, 'Queued — waiting to start…')).toBe(true);
    pending.unmount();

    const generating = await open({ export: { status: 'generating', progress_percent: 10, current_step: null, patients_processed: 1, total_patients: 12, eta_seconds: null } });
    expect(hasText(generating.root, '1 of 12 patients · Estimating time remaining…')).toBe(true);
  });

  it('warns, not fails, when an export is already running (409)', async () => {
    const page = await open({}, { 'POST /admin/therapists/:id/export': reply(409, { message: 'An export is already in progress for this therapist.', data: {} }) });

    await openMore(page);
    await press(menuItem('Export data'));
    await press(byRole(await modal(page, 'Export therapist data'), 'button', 'Start export'));
    await waitFor(() => vi.mocked(toast).mock.calls.some(([toastArgs]) => (toastArgs as { status?: string }).status === 'warning'), 'the warning toast');
  });
});

describe('admin therapist details: edit', () => {
  it('opens with the therapist values, saves them with PUT, and shows 422 messages on the fields', async () => {
    const page = await open({}, { 'PUT /admin/therapists/:id': invalid({ email: ['That email is taken.'] }) });

    await press(byRole(page.root, 'button', 'Edit therapist'));
    const dialog = await modal(page, 'Edit therapist');
    expect((byLabel(dialog, /^First name/) as HTMLInputElement).value).toBe('Maya');
    expect((byLabel(dialog, /^Email address/) as HTMLInputElement).value).toBe('maya@example.test');
    expect(hasText(dialog, 'Update the therapist account and profile details.')).toBe(true);
    expect(hasText(dialog, 'Leave blank to keep the current password. The new password is not sent automatically')).toBe(true);

    await typeInto(byLabel(dialog, /^Email address/), 'taken@example.test');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => hasText(dialog, 'That email is taken.'));
    expect(page.api.last('PUT /admin/therapists/:id')?.url).toBe(BASE);
    expect(page.api.last('PUT /admin/therapists/:id')?.data).toMatchObject({ first_name: 'Maya', email: 'taken@example.test', password: '', password_confirmation: '' });
    expect(byRole(page.root, 'dialog', 'Edit therapist')).not.toBeNull();
  });
});

describe('admin therapist details: tabs', () => {
  it('opens on the profile tab, and loads the quota only when the Quota tab opens', async () => {
    const page = await open();
    expect(byRole(page.root, 'tab', 'Profile')?.getAttribute('aria-selected')).toBe('true');
    expect(hasText(page.root, 'Profile details')).toBe(true);
    for (const text of ['Contact', 'Account', 'Professional', 'Email', 'Member since', 'Specialty', 'Clinic address', 'Hamra', 'License number', 'L-1']) expect(hasText(page.root, text)).toBe(true);
    expect(page.api.calls('GET /admin/therapists/:id/quota')).toHaveLength(0);
    expect(page.api.calls('GET /admin/therapists/:id/subscriptions')).toHaveLength(0);

    await press(byRole(page.root, 'tab', 'Quota'));
    await waitFor(() => hasText(page.root, '48'), 'the quota');
    expect(hasText(page.root, 'Plan 50 + extra 10 = 60 total')).toBe(true);
    expect(hasText(page.root, 'Patients in use')).toBe(true);
    expect(hasText(page.root, 'Remaining slots')).toBe(true);
    expect(hasText(page.root, 'Trial extension')).toBe(true);
    expect(page.api.calls('GET /admin/therapists/:id/quota')).toHaveLength(1);
  });

  it('shows the storage bar with its status, limit, files and remaining', async () => {
    const page = await open();
    await press(byRole(page.root, 'tab', 'Quota'));

    const storage = card(page, 'Storage');
    expect(byRole(storage, 'progressbar', 'Storage')).not.toBeNull();
    expect(hasText(storage, 'Normal')).toBe(true);
    for (const text of ['Storage limit', '6 GB', 'Files', '340', 'Remaining', '4.8 GB']) expect(hasText(storage, text)).toBe(true);
    expect(byRole(page.root, 'button', 'Adjust quota')).toBeNull();
  });

  it('states the subscription end, the extend block and the validity days', async () => {
    const page = await open();
    await press(byRole(page.root, 'tab', 'Subscription'));
    await waitFor(() => hasText(page.root, 'Goodwill'), 'the validity days');

    for (const text of ['Current subscription', 'Day extensions', 'Send gift', 'Subscription history', 'Total price', 'Discount', 'Welcome gift', '+14 days', 'Feb 1, 2026, 10:12 AM', 'Jan 2, 2026, 2:05 PM']) {
      expect(hasText(page.root, text)).toBe(true);
    }
    const current = card(page, 'Current subscription');
    for (const text of ['Subscription ends', 'Jul 1, 2026 · 14:30', 'Ends in 3 weeks', '21 days left', 'Renewal date', 'Jul 1, 2026']) expect(hasText(current, text)).toBe(true);
    expect(hasText(page.root, 'Add subscription days')).toBe(false);
    expect(hasText(page.root, 'Extend subscription')).toBe(false);
  });

  it('loads subscription history when its tab opens, with the paging and filter params', async () => {
    const page = await open();
    await press(byRole(page.root, 'tab', 'Subscription'));
    await waitFor(() => hasText(page.root, '$120'));
    expect(page.api.last('GET /admin/therapists/:id/subscriptions')?.params).toEqual({ page: 1, search: '', status: 'all', validity_page: 1 });

    await choose(byLabel(page.root, 'Status'), 'cancelled');
    await waitFor(() => page.api.last('GET /admin/therapists/:id/subscriptions')?.params?.status === 'cancelled');
    expect(page.api.last('GET /admin/therapists/:id/subscriptions')?.params).toMatchObject({ page: 1, status: 'cancelled' });
  });

  it('assigns a plan with plan, duration and extra days, and shows the durations of the chosen plan only', async () => {
    const page = await open({}, { 'POST /admin/therapists/:id/subscriptions': { data: { assigned: true, extra_days_failed: false } } });
    await press(byRole(page.root, 'tab', 'Subscription'));
    await press(await waitFor(() => byRole(page.root, 'button', 'Assign plan')));
    const dialog = await modal(page, 'Assign subscription plan');
    expect(hasText(dialog, 'Choose a plan, duration, and optional discount for this therapist.')).toBe(true);

    await waitFor(() => allByRole(dialog, 'option', 'Pro — $10 / mo')[0] ?? null, 'the plan options');
    expect(allByRole(dialog, 'option', '12 months')).toHaveLength(0);
    await choose(byLabel(dialog, /^Plan/), 'pl1');
    await choose(byLabel(dialog, /^Duration/), '12');
    expect(hasText(dialog, 'Applies to 12 months')).toBe(true);
    await press(byRole(dialog, 'switch'));
    await typeInto(byLabel(dialog, /^Extra days/), '7');
    await typeInto(byLabel(dialog, /^Notes/), 'Goodwill');
    await press(byRole(dialog, 'button', 'Assign subscription'));

    await waitFor(() => page.api.last('POST /admin/therapists/:id/subscriptions'));
    expect(page.api.last('POST /admin/therapists/:id/subscriptions')?.url).toBe(`${BASE}/subscriptions`);
    expect(page.api.last('POST /admin/therapists/:id/subscriptions')?.data).toEqual({ plan_id: 'pl1', duration_months: '12', custom_discount_percent: null, include_discount: '1', extra_days: '7', extra_days_notes: 'Goodwill' });
  });

  it('adds subscription days and sends a referral gift', async () => {
    const page = await open({}, { 'POST /admin/therapists/:id/subscription-days': {}, 'POST /admin/therapists/:id/referral-gift': {} });
    await press(byRole(page.root, 'tab', 'Subscription'));

    await press(await waitFor(() => byRole(page.root, 'button', 'Add days')));
    const days = await modal(page, 'Add subscription days');
    await typeInto(byLabel(days, /^Number of days/), '14');
    await typeInto(byLabel(days, /^Notes/), 'Goodwill');
    await press(byRole(days, 'button', 'Add days'));
    await waitFor(() => page.api.last('POST /admin/therapists/:id/subscription-days'));
    expect(page.api.last('POST /admin/therapists/:id/subscription-days')?.data).toEqual({ days: '14', notes: 'Goodwill' });
    await waitFor(() => byRole(page.root, 'dialog', 'Add subscription days') === null, 'the days modal to close');

    await press(byRole(page.root, 'button', 'Send gift'));
    const gift = await modal(page, 'Send gift');
    expect(hasText(gift, "Adds exactly 1 month (30 days) to this therapist's current subscription end date.")).toBe(true);
    await typeInto(byLabel(gift, /^Notes/), 'Referred Sam');
    await press(byRole(gift, 'button', 'Send gift'));
    await waitFor(() => page.api.last('POST /admin/therapists/:id/referral-gift'));
    expect(page.api.last('POST /admin/therapists/:id/referral-gift')?.data).toEqual({ notes: 'Referred Sam' });
  });

  it('opens the days and plan modals empty again after a successful save', async () => {
    const page = await open({}, {
      'POST /admin/therapists/:id/subscription-days': {},
      'POST /admin/therapists/:id/subscriptions': { data: { assigned: true, extra_days_failed: false } },
    });
    await press(byRole(page.root, 'tab', 'Subscription'));

    await press(await waitFor(() => byRole(page.root, 'button', 'Add days')));
    let days = await modal(page, 'Add subscription days');
    await typeInto(byLabel(days, /^Number of days/), '14');
    await typeInto(byLabel(days, /^Notes/), 'Goodwill');
    await press(byRole(days, 'button', 'Add days'));
    await waitFor(() => byRole(page.root, 'dialog', 'Add subscription days') === null, 'the days modal to close');

    await press(byRole(page.root, 'button', 'Add days'));
    days = await modal(page, 'Add subscription days');
    expect((byLabel(days, /^Number of days/) as HTMLInputElement).value).toBe('');
    expect((byLabel(days, /^Notes/) as HTMLTextAreaElement).value).toBe('');
    await press(byRole(days, 'button', 'Cancel'));
    await waitFor(() => byRole(page.root, 'dialog', 'Add subscription days') === null, 'the days modal to close');

    await press(byRole(page.root, 'button', 'Assign plan'));
    let plan = await modal(page, 'Assign subscription plan');
    await waitFor(() => allByRole(plan, 'option', 'Pro — $10 / mo')[0] ?? null, 'the plan options');
    await choose(byLabel(plan, /^Plan/), 'pl1');
    await choose(byLabel(plan, /^Duration/), '12');
    await typeInto(byLabel(plan, /^Extra days/), '7');
    await press(byRole(plan, 'button', 'Assign subscription'));
    await waitFor(() => byRole(page.root, 'dialog', 'Assign subscription plan') === null, 'the plan modal to close');

    await press(byRole(page.root, 'button', 'Assign plan'));
    plan = await modal(page, 'Assign subscription plan');
    expect((byLabel(plan, /^Plan/) as HTMLSelectElement).value).toBe('');
    expect((byLabel(plan, /^Duration/) as HTMLSelectElement).value).toBe('');
    expect((byLabel(plan, /^Extra days/) as HTMLInputElement).value).toBe('');
  });

  it('keeps the days modal open with the 422 message under the field', async () => {
    const page = await open({}, { 'POST /admin/therapists/:id/subscription-days': invalid({ days: ['The days must be at least 1.'] }) });
    await press(byRole(page.root, 'tab', 'Subscription'));

    await press(await waitFor(() => byRole(page.root, 'button', 'Add days')));
    const days = await modal(page, 'Add subscription days');
    await typeInto(byLabel(days, /^Number of days/), '0');
    await press(byRole(days, 'button', 'Add days'));

    await waitFor(() => hasText(days, 'The days must be at least 1.'), 'the days error');
    expect(byRole(page.root, 'dialog', 'Add subscription days')).not.toBeNull();
    expect((byLabel(days, /^Number of days/) as HTMLInputElement).value).toBe('0');
  });

  it('adds patient quota as type=patients, and removes an increase only after a confirmation', async () => {
    const page = await open({}, { 'POST /admin/therapists/:id/quota': {}, 'DELETE /admin/therapists/:id/quota/:limit': {} });
    await press(byRole(page.root, 'tab', 'Quota'));
    await waitFor(() => hasText(page.root, '+10'));
    expect(hasText(card(page, 'Patient quota'), '50 + 10')).toBe(true);
    expect(hasText(card(page, 'Patient quota'), '12 of 60 patients')).toBe(true);

    await press(byRole(page.root, 'button', 'Add patients'));
    const dialog = await modal(page, 'Add quota increase');
    expect(hasText(dialog, "Record a manual increase to this therapist's limits.")).toBe(true);
    await typeInto(byLabel(dialog, /^Patients to add/), '5');
    await typeInto(byLabel(dialog, /^Note/), 'Trial extension');
    expect(hasText(dialog, '15 / 500 characters')).toBe(true);
    await press(byRole(dialog, 'button', 'Add quota'));
    await waitFor(() => page.api.last('POST /admin/therapists/:id/quota'));
    expect(page.api.last('POST /admin/therapists/:id/quota')?.data).toEqual({ type: 'patients', nb: '5', note: 'Trial extension' });
    await waitFor(() => byRole(page.root, 'dialog', 'Add quota increase') === null, 'the quota modal to close');

    await press(byRole(page.root, 'button', /^Remove/));
    const ask = await modal(page, 'Remove quota increase');
    expect(hasText(ask, 'Are you sure you want to remove +10?')).toBe(true);
    expect(page.api.calls('DELETE /admin/therapists/:id/quota/:limit')).toHaveLength(0);
    await press(byRole(ask, 'button', 'Remove increase'));
    await waitFor(() => page.api.last('DELETE /admin/therapists/:id/quota/:limit'));
    expect(page.api.last('DELETE /admin/therapists/:id/quota/:limit')?.url).toBe(`${BASE}/quota/q1`);
  });

  it('loads WhatsApp usage for the chosen period', async () => {
    const page = await open();
    await press(byRole(page.root, 'tab', 'Activity'));
    await waitFor(() => hasText(page.root, '25'));
    for (const label of ['Total sends', 'Activation links', 'Appointment reminders', 'Daily send time']) expect(hasText(page.root, label)).toBe(true);
    expect(page.api.last('GET /admin/therapists/:id/activity')?.params).toEqual({ period: 'monthly', from: undefined, to: undefined });

    await press(byRole(page.root, 'radio', 'Week') ?? byRole(page.root, 'button', 'Week'));
    await waitFor(() => page.api.last('GET /admin/therapists/:id/activity')?.params?.period === 'weekly');
  });
});

describe('admin therapist details: tab in the address', () => {
  const restoreMedia: Array<() => void> = [];
  afterEach(() => { while (restoreMedia.length > 0) restoreMedia.pop()?.(); });

  async function openAt(search: string) {
    const page = await renderPage(<TherapistDetailsPage />, {
      path: `${URL}${search}`,
      routes: {
        [DETAIL]: detail(),
        'GET /admin/therapists/:id/quota': { data: { total_patients: 12, max_patients: 60, plan_max_patients: 50, plan_max_patients_unlimited: false, extra_patients: 10, patient_limit_breakdown: '50 + 10', remaining_patients_label: '48', limits: { data: [{ id: 'q1', type_label: 'Patients', amount: '+10', note: { text: 'Trial extension', title: '' }, created_at: '2026-02-03 09:40' }], meta: pageMeta() } } },
        'DELETE /admin/therapists/:id/quota/:limit': {},
      } as never,
    });
    await waitFor(() => byRole(page.root, 'heading', 'Dr. Maya Saab'), 'the therapist name');
    return page;
  }

  it('opens the tab named in ?tab= and fetches it once', async () => {
    const page = await openAt('&tab=quota');

    expect(byRole(page.root, 'tab', 'Quota')?.getAttribute('aria-selected')).toBe('true');
    await waitFor(() => hasText(page.root, 'Trial extension'), 'the quota');
    expect(page.api.calls('GET /admin/therapists/:id/quota')).toHaveLength(1);
  });

  it('writes the chosen tab to the address, keeps therapist_id, and drops the param for Profile', async () => {
    const page = await openAt('');

    await press(byRole(page.root, 'tab', 'Activity'));
    expect(page.location().search).toContain('tab=activity');
    expect(page.location().search).toContain(`therapist_id=${encodeURIComponent(TID)}`);
    await press(byRole(page.root, 'tab', 'Profile'));
    expect(page.location().search).not.toContain('tab=');
    expect(page.location().search).toContain('therapist_id=');
  });

  it('falls back to Profile for an unknown tab', async () => {
    const page = await openAt('&tab=nope');

    expect(byRole(page.root, 'tab', 'Profile')?.getAttribute('aria-selected')).toBe('true');
  });

  it('keeps Remove reachable on a phone quota row', async () => {
    restoreMedia.push(mockMedia([], 375));
    const page = await openAt('&tab=quota');

    await waitFor(() => hasText(page.root, 'Trial extension'), 'the phone row');
    expect(byRole(page.root, 'table')).toBeNull();
    await press(byRole(page.root, 'button', /^Remove/));
    expect(await modal(page, 'Remove quota increase')).not.toBeNull();
  });
});

describe('admin therapist details: redesign', () => {
  it('leads back through the breadcrumbs, with no back button in the header', async () => {
    const page = await open();

    await waitFor(() => page.meta()?.breadcrumbs?.[1]?.url === null && page.meta()?.breadcrumbs?.[1]?.label !== 'Therapist', 'the named crumb');
    expect(page.meta()?.breadcrumbs?.[0]).toEqual({ url: '/admin-dashboard/therapists', label: 'Therapists' });
    expect(byRole(page.root, 'link', 'Therapists')).toBeNull();
  });

  it('clears the subscription history filters with one button, shown only while one is set', async () => {
    const page = await open();

    await press(byRole(page.root, 'tab', 'Subscription'));
    await waitFor(() => hasText(page.root, '12 months'), 'the history');
    expect(byRole(page.root, 'button', 'Clear')).toBeNull();
    await choose(byLabel(page.root, 'Status'), 'cancelled');
    await waitFor(() => page.api.last('GET /admin/therapists/:id/subscriptions')?.params?.status === 'cancelled', 'the filtered request');
    await waitFor(() => { const clear = byRole(page.root, 'button', 'Clear'); return clear && !clear.hasAttribute('disabled'); }, 'the Clear button');
    await press(byRole(page.root, 'button', 'Clear'));
    await waitFor(() => byRole(page.root, 'button', 'Clear') === null, 'Clear to go away');
  });
});
