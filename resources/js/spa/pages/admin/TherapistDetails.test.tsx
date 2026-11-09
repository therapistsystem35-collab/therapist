// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { invalid, reply } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, press, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { TherapistDetailsPage } from './TherapistDetails';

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
      can_resend_activation: false,
      has_known_password: false,
      account_status: 'Active',
      subscription_plan: 'Pro',
      subscription_status: 'Active',
      total_patients: 12,
      patient_limit_breakdown: '50 plan + 10 extra',
      extra_patients: 10,
      plan_max_patients: 50,
      plan_max_patients_unlimited: false,
      max_patients: 60,
      specialty: 'Sports',
      registration_date: 'Jan 2, 2026',
      last_login_at: 'Today',
      phone: '+96170111222',
      phone_display: '+961 70 111 222',
      reminder_mode: 'fixed_time',
      reminder_mode_label: 'Fixed time',
      reminder_time_label: '9:00 AM',
      renewal_date: 'Jul 1, 2026',
      subscription_ends_at: '2026-07-01',
      subscription_ends_at_human: 'in 3 weeks',
      subscription_days_remaining: 21,
      subscription_ends_state: 'ok',
      edit: { first_name: 'Maya', middle_name: '', last_name: 'Saab', email: 'maya@example.test', phone: '+96170111222', date_of_birth: '', type: 'Sports', license_nb: 'L-1', clinic_address: 'Hamra' },
      export: { status: null, progress_percent: null, current_step: null, patients_processed: null, total_patients: null, eta_seconds: null },
      storage: { used_label: '1.2 GB', status: 'ok', used_percent: 20, file_count: 340, remaining_label: '4.8 GB' },
      ...extra,
    },
  };
}

async function open(extra: Record<string, unknown> = {}, routes: Record<string, unknown> = {}) {
  const page = await renderPage(<TherapistDetailsPage />, {
    path: URL,
    routes: {
      [DETAIL]: detail(extra),
      'GET /admin/therapists/:id/subscriptions': { data: { plan: 'Pro', status: 'Active', renewal_date: '', ends_at: '', ends_at_human: '', days_remaining: 21, ends_state: 'ok', history: { data: [{ id: 'h1', plan_name: { text: 'Pro' }, duration: '12 months', total_price: '$120', status_label: 'Active', created_at: 'Jan 2' }], meta: pageMeta() }, validity_days: { data: [], meta: pageMeta(0) } } },
      'GET /admin/therapists/:id/quota': { data: { total_patients: 12, max_patients: 60, plan_max_patients: 50, plan_max_patients_unlimited: false, extra_patients: 10, patient_limit_breakdown: '50 plan + 10 extra', limits: { data: [{ id: 'q1', type_label: 'Patients', amount: '+10', created_at: 'Feb 3' }], meta: pageMeta() } } },
      'GET /admin/therapists/:id/activity': { data: { activation: 4, reminders: 21, total: 25, period_label: 'This month' } },
      'GET /admin/therapists/options': { data: { plans: [{ id: 'pl1', name: 'Pro', price: 10, durations: [1, 12], duration_days: null, allows_custom: false, discount: null }], phone_countries: [] } },
      ...routes,
    } as never,
  });
  await waitFor(() => byRole(page.root, 'heading', 'Dr. Maya Saab'), 'the therapist name');
  return page;
}

const modal = (page: Awaited<ReturnType<typeof open>>, title: string) => waitFor(() => byRole(page.root, 'dialog', title) ?? byRole(page.root, 'alertdialog', title), `the "${title}" dialog`);

describe('admin therapist details: loading and header', () => {
  it('reads the therapist from ?therapist_id, then the quota shown in the profile tab', async () => {
    const page = await open();

    expect(page.api.last(DETAIL)?.url).toBe(BASE);
    expect(page.meta().title).toBe('Dr. Maya Saab');
    expect(page.meta().breadcrumbs).toEqual([
      { url: '/admin-dashboard/therapists', label: 'Therapists' },
      { url: null, label: 'Dr. Maya Saab' },
    ]);
    await waitFor(() => page.api.last('GET /admin/therapists/:id/quota'), 'the quota');
    expect(page.api.requests.map((r) => r.url)).toEqual([BASE, `${BASE}/quota`]);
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
    expect(byRole(without.root, 'button', /Resend/)).toBeNull();
    without.unmount();

    const withIt = await open({ can_resend_activation: true }, { 'POST /admin/therapists/:id/activation': { data: { queued: true } } });
    await press(byRole(withIt.root, 'button', /Resend/));
    await waitFor(() => withIt.api.last('POST /admin/therapists/:id/activation'));
    expect(withIt.api.last('POST /admin/therapists/:id/activation')?.url).toBe(`${BASE}/activation`);
  });

  it('switches the account on and off with the new state in the payload', async () => {
    const page = await open({}, { 'PATCH /admin/therapists/:id/active': { data: { is_active: false } } });

    await press(byRole(page.root, 'switch'));

    await waitFor(() => page.api.last('PATCH /admin/therapists/:id/active'));
    expect(page.api.last('PATCH /admin/therapists/:id/active')?.url).toBe(`${BASE}/active`);
    expect(page.api.last('PATCH /admin/therapists/:id/active')?.data).toEqual({ is_active: false });
  });
});

describe('admin therapist details: export', () => {
  it('starts an export only after a confirmation', async () => {
    const page = await open({}, { 'POST /admin/therapists/:id/export': { data: { status: 'pending', progress_percent: 0, current_step: null, patients_processed: 0, total_patients: 12, eta_seconds: null } } });

    await press(byRole(page.root, 'button', 'Export data'));
    const ask = await modal(page, 'Export therapist data?');
    expect(page.api.calls('POST /admin/therapists/:id/export')).toHaveLength(0);

    await press(byRole(ask, 'button', 'Start export'));
    await waitFor(() => page.api.last('POST /admin/therapists/:id/export'));
    expect(page.api.last('POST /admin/therapists/:id/export')?.url).toBe(`${BASE}/export`);
  });

  it('blocks a second export while one is pending or generating, and shows progress', async () => {
    const page = await open({ export: { status: 'generating', progress_percent: 40, current_step: 'Collecting files', patients_processed: 5, total_patients: 12, eta_seconds: 60 } });

    const button = byRole(page.root, 'button', 'Export in progress…') as HTMLButtonElement;
    expect(button.disabled).toBe(true);
    expect(hasText(page.root, '40%')).toBe(true);
    expect(hasText(page.root, 'Collecting files')).toBe(true);
  });
});

describe('admin therapist details: edit', () => {
  it('opens with the therapist values, saves them with PUT, and shows 422 messages on the fields', async () => {
    const page = await open({}, { 'PUT /admin/therapists/:id': invalid({ email: ['That email is taken.'] }) });

    await press(byRole(page.root, 'button', 'Edit therapist'));
    const dialog = await modal(page, 'Edit therapist');
    expect((byLabel(dialog, /^First name/) as HTMLInputElement).value).toBe('Maya');
    expect((byLabel(dialog, 'Email') as HTMLInputElement).value).toBe('maya@example.test');

    await typeInto(byLabel(dialog, 'Email'), 'taken@example.test');
    await press(byRole(dialog, 'button', 'Save changes'));

    await waitFor(() => hasText(dialog, 'That email is taken.'));
    expect(page.api.last('PUT /admin/therapists/:id')?.url).toBe(BASE);
    expect(page.api.last('PUT /admin/therapists/:id')?.data).toMatchObject({ first_name: 'Maya', email: 'taken@example.test', password: '', password_confirmation: '' });
    expect(byRole(page.root, 'dialog', 'Edit therapist')).not.toBeNull();
  });
});

describe('admin therapist details: tabs', () => {
  it('opens on the profile tab with the quota in it, and has no quota tab', async () => {
    const page = await open();
    expect(byRole(page.root, 'tab', 'Quota')).toBeNull();
    expect(byRole(page.root, 'tab', 'Profile')?.getAttribute('aria-selected')).toBe('true');
    expect(hasText(page.root, 'Information')).toBe(true);
    await waitFor(() => hasText(page.root, '50 plan + 10 extra'), 'the quota');
    expect(page.api.calls('GET /admin/therapists/:id/subscriptions')).toHaveLength(0);
  });

  it('loads subscription history when its tab opens, with the paging and filter params', async () => {
    const page = await open();
    await press(byRole(page.root, 'tab', 'Subscription'));
    await waitFor(() => hasText(page.root, '$120'));
    expect(page.api.last('GET /admin/therapists/:id/subscriptions')?.params).toEqual({ page: 1, search: '', status: 'all' });

    await choose(byLabel(page.root, 'Status'), 'expired');
    await waitFor(() => page.api.last('GET /admin/therapists/:id/subscriptions')?.params?.status === 'expired');
    expect(page.api.last('GET /admin/therapists/:id/subscriptions')?.params).toMatchObject({ page: 1, status: 'expired' });
  });

  it('assigns a plan with plan, duration and extra days, and shows the durations of the chosen plan only', async () => {
    const page = await open({}, { 'POST /admin/therapists/:id/subscriptions': { data: { assigned: true, extra_days_failed: false } } });
    await press(byRole(page.root, 'tab', 'Subscription'));
    await press(await waitFor(() => byRole(page.root, 'button', 'Assign plan')));
    const dialog = await modal(page, 'Assign plan');

    await waitFor(() => allByRole(dialog, 'option', 'Pro')[0] ?? null, 'the plan options');
    expect(allByRole(dialog, 'option', '12 months')).toHaveLength(0);
    await choose(byLabel(dialog, /^Plan/), 'pl1');
    await choose(byLabel(dialog, /^Duration/), '12');
    await typeInto(byLabel(dialog, 'Extra days'), '7');
    await press(byRole(dialog, 'button', 'Assign plan'));

    await waitFor(() => page.api.last('POST /admin/therapists/:id/subscriptions'));
    expect(page.api.last('POST /admin/therapists/:id/subscriptions')?.url).toBe(`${BASE}/subscriptions`);
    expect(page.api.last('POST /admin/therapists/:id/subscriptions')?.data).toEqual({ plan_id: 'pl1', duration_months: '12', extra_days: '7', include_discount: '0' });
  });

  it('adds subscription days and sends a referral gift', async () => {
    const page = await open({}, { 'POST /admin/therapists/:id/subscription-days': {}, 'POST /admin/therapists/:id/referral-gift': {} });
    await press(byRole(page.root, 'tab', 'Subscription'));

    await press(await waitFor(() => byRole(page.root, 'button', 'Add days')));
    const days = await modal(page, 'Add days');
    await typeInto(byLabel(days, /^Days/), '14');
    await typeInto(byLabel(days, 'Notes'), 'Goodwill');
    await press(byRole(days, 'button', 'Add days'));
    await waitFor(() => page.api.last('POST /admin/therapists/:id/subscription-days'));
    expect(page.api.last('POST /admin/therapists/:id/subscription-days')?.data).toEqual({ days: '14', notes: 'Goodwill' });
    await waitFor(() => byRole(page.root, 'dialog', 'Add days') === null, 'the days modal to close');

    await press(byRole(page.root, 'button', 'Referral gift'));
    const gift = await modal(page, 'Referral gift');
    await typeInto(byLabel(gift, 'Notes'), 'Referred Sam');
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
    let days = await modal(page, 'Add days');
    await typeInto(byLabel(days, /^Days/), '14');
    await typeInto(byLabel(days, 'Notes'), 'Goodwill');
    await press(byRole(days, 'button', 'Add days'));
    await waitFor(() => byRole(page.root, 'dialog', 'Add days') === null, 'the days modal to close');

    await press(byRole(page.root, 'button', 'Add days'));
    days = await modal(page, 'Add days');
    expect((byLabel(days, /^Days/) as HTMLInputElement).value).toBe('');
    expect((byLabel(days, 'Notes') as HTMLTextAreaElement).value).toBe('');
    await press(byRole(days, 'button', 'Cancel'));
    await waitFor(() => byRole(page.root, 'dialog', 'Add days') === null, 'the days modal to close');

    await press(byRole(page.root, 'button', 'Assign plan'));
    let plan = await modal(page, 'Assign plan');
    await waitFor(() => allByRole(plan, 'option', 'Pro')[0] ?? null, 'the plan options');
    await choose(byLabel(plan, /^Plan/), 'pl1');
    await choose(byLabel(plan, /^Duration/), '12');
    await typeInto(byLabel(plan, 'Extra days'), '7');
    await press(byRole(plan, 'button', 'Assign plan'));
    await waitFor(() => byRole(page.root, 'dialog', 'Assign plan') === null, 'the plan modal to close');

    await press(byRole(page.root, 'button', 'Assign plan'));
    plan = await modal(page, 'Assign plan');
    expect((byLabel(plan, /^Plan/) as HTMLSelectElement).value).toBe('');
    expect((byLabel(plan, /^Duration/) as HTMLSelectElement).value).toBe('');
    expect((byLabel(plan, 'Extra days') as HTMLInputElement).value).toBe('');
  });

  it('keeps the days modal open with the 422 message under the field', async () => {
    const page = await open({}, { 'POST /admin/therapists/:id/subscription-days': invalid({ days: ['The days must be at least 1.'] }) });
    await press(byRole(page.root, 'tab', 'Subscription'));

    await press(await waitFor(() => byRole(page.root, 'button', 'Add days')));
    const days = await modal(page, 'Add days');
    await typeInto(byLabel(days, /^Days/), '0');
    await press(byRole(days, 'button', 'Add days'));

    await waitFor(() => hasText(days, 'The days must be at least 1.'), 'the days error');
    expect(byRole(page.root, 'dialog', 'Add days')).not.toBeNull();
    expect((byLabel(days, /^Days/) as HTMLInputElement).value).toBe('0');
  });

  it('adds patient quota as type=patients, and removes an increase only after a confirmation', async () => {
    const page = await open({}, { 'POST /admin/therapists/:id/quota': {}, 'DELETE /admin/therapists/:id/quota/:limit': {} });
    await waitFor(() => hasText(page.root, '+10'));
    expect(hasText(page.root, '50 plan + 10 extra')).toBe(true);

    await press(byRole(page.root, 'button', 'Add patients'));
    const dialog = await modal(page, 'Add patients');
    await typeInto(byLabel(dialog, /^Patients/), '5');
    await typeInto(byLabel(dialog, 'Note'), 'Trial extension');
    await press(byRole(dialog, 'button', 'Add patients'));
    await waitFor(() => page.api.last('POST /admin/therapists/:id/quota'));
    expect(page.api.last('POST /admin/therapists/:id/quota')?.data).toEqual({ type: 'patients', nb: '5', note: 'Trial extension' });
    await waitFor(() => byRole(page.root, 'dialog', 'Add patients') === null, 'the quota modal to close');

    await press(byRole(page.root, 'button', /^Remove/));
    const ask = await modal(page, 'Remove quota increase?');
    expect(page.api.calls('DELETE /admin/therapists/:id/quota/:limit')).toHaveLength(0);
    await press(byRole(ask, 'button', 'Remove'));
    await waitFor(() => page.api.last('DELETE /admin/therapists/:id/quota/:limit'));
    expect(page.api.last('DELETE /admin/therapists/:id/quota/:limit')?.url).toBe(`${BASE}/quota/q1`);
  });

  it('loads WhatsApp usage for the chosen period', async () => {
    const page = await open();
    await press(byRole(page.root, 'tab', 'Activity'));
    await waitFor(() => hasText(page.root, '25'));
    expect(page.api.last('GET /admin/therapists/:id/activity')?.params).toEqual({ period: 'monthly', from: undefined, to: undefined });

    await press(byRole(page.root, 'radio', 'Week') ?? byRole(page.root, 'button', 'Week'));
    await waitFor(() => page.api.last('GET /admin/therapists/:id/activity')?.params?.period === 'weekly');
  });
});

describe('admin therapist details: redesign', () => {
  it('leads back through the breadcrumbs, with no back button or totals line in the header', async () => {
    const page = await open();

    await waitFor(() => page.meta()?.breadcrumbs?.[1]?.url === null && page.meta()?.breadcrumbs?.[1]?.label !== 'Therapist', 'the named crumb');
    expect(page.meta()?.breadcrumbs?.[0]).toEqual({ url: '/admin-dashboard/therapists', label: 'Therapists' });
    expect(byRole(page.root, 'link', 'Therapists')).toBeNull();
    expect(hasText(page.root, 'Total patients')).toBe(false);
  });

  it('clears the subscription history filters with one button, shown only while one is set', async () => {
    const page = await open();

    await press(byRole(page.root, 'tab', 'Subscription'));
    await waitFor(() => hasText(page.root, '12 months'), 'the history');
    expect(byRole(page.root, 'button', 'Clear')).toBeNull();
    await choose(byLabel(page.root, 'Status'), 'expired');
    await waitFor(() => page.api.last('GET /admin/therapists/:id/subscriptions')?.params?.status === 'expired', 'the filtered request');
    await waitFor(() => { const clear = byRole(page.root, 'button', 'Clear'); return clear && !clear.hasAttribute('disabled'); }, 'the Clear button');
    await press(byRole(page.root, 'button', 'Clear'));
    await waitFor(() => byRole(page.root, 'button', 'Clear') === null, 'Clear to go away');
  });
});
