// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { allByRole, byRole, hasText, press, textOf, typeInto, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { ReminderRow, RemindersPage as Payload } from '@/lib/api/physio/reminders';
import { RemindersPage } from './RemindersPage';

const LIST = 'GET /physio/reminders';

const steps = (label: ReminderRow['label']): ReminderRow['steps'] => [
  { key: 'scheduled', label: 'Scheduled', reached: true, time: null, problem: false, waiting: false },
  { key: 'sent', label: 'Sent', reached: true, time: 'Nov 11, 1:00 PM', problem: false, waiting: false },
  {
    key: 'delivered',
    label: label === 'not_delivered' ? 'Not delivered' : 'Delivered',
    reached: label === 'delivered',
    time: label === 'delivered' ? 'Nov 11, 2:18 PM' : null,
    problem: label === 'not_delivered',
    waiting: false,
  },
  { key: 'read', label: 'Read', reached: false, time: null, problem: false, waiting: false },
];

const row = (over: Partial<ReminderRow> = {}): ReminderRow => ({
  key: 'r1',
  patient_name: 'Rana Haddad',
  patient_id: 'enc-1',
  appointment: 'Nov 11, 2:00 PM',
  appointment_time: '2:00 PM',
  location: 'Hamra clinic',
  label: 'delivered',
  hint: null,
  steps: steps('delivered'),
  progress: 3,
  latest_event: 'Delivered · Nov 11, 2:18 PM',
  day_key: null,
  day_label: null,
  sends_at: null,
  ...over,
});

const payload = (over: Partial<Payload> = {}): { data: Payload } => ({
  data: {
    locked: false,
    paused: false,
    tab: 'past',
    status: '',
    range: '7',
    rows: [row(), row({ key: 'r2', patient_name: 'Omar Khalil', label: 'not_delivered', hint: 'The patient did not receive this reminder.', steps: steps('not_delivered'), progress: 2, latest_event: 'Sent · Nov 11, 1:00 PM' })],
    meta: { current_page: 1, last_page: 1, per_page: 15, total: 2, from: 1, to: 2 },
    filters: [
      { value: '', count: 2, active: false, tone: null },
      { value: 'not_delivered', count: 1, active: false, tone: 'danger' },
      { value: 'no_confirmation', count: 0, active: false, tone: null },
    ],
    ranges: [
      { value: '7', active: true },
      { value: '30', active: false },
      { value: 'all', active: false },
    ],
    range_limited: true,
    empty_state: 'past',
    ...over,
  },
});

const open = (answer: unknown = payload(), path = '/physio-dashboard/reminders', locale: 'en' | 'ar' = 'en') =>
  renderPage(<RemindersPage />, { path, locale, routes: { [LIST]: answer } });

describe('RemindersPage', () => {
  it('draws the Filament header, tabs, filters, range and a three-column table', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Rana Haddad'), 'the rows');

    expect(textOf(page.root.querySelector('.rm-page__title'))).toBe('WhatsApp reminders');
    expect(hasText(page.root, 'Track whether each appointment reminder reached your patient.')).toBe(true);
    expect(allByRole(page.root, 'tab').map((tab) => textOf(tab))).toEqual(['Past', 'Upcoming']);
    expect(byRole(page.root, 'tab', 'Past')?.getAttribute('aria-selected')).toBe('true');
    expect([...page.root.querySelectorAll('.rm-range__opt')].map((el) => textOf(el))).toEqual(['Last 7 days', 'Last 30 days', 'All']);
    expect([...page.root.querySelectorAll('.rm-filter')].map((el) => textOf(el))).toEqual(['All2', 'Not delivered1', 'No confirmation0']);
    expect(page.root.querySelector('.rm-filter--alert')?.getAttribute('data-filter')).toBe('not_delivered');
    expect([...page.root.querySelectorAll('thead th')].map((el) => textOf(el))).toEqual(['Patient', 'Appointment', 'Status']);
    expect(hasText(page.root, 'Showing 1 to 2 of 2 reminders')).toBe(true);
    expect(hasText(page.root, 'WhatsApp only reports reads when the patient has read receipts on.')).toBe(true);
  });

  it('shows the chip, four progress segments, latest event and the problem hint with Open patient', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Omar Khalil'), 'the rows');

    // The chip's hook names (its look is utilities next to them).
    const chips = [...page.root.querySelectorAll('.rm-chip')].map((el) => [textOf(el), [...el.classList].filter((name) => name.startsWith('rm-chip')).join(' ')]);
    expect(chips[0]).toEqual(['Delivered', 'rm-chip rm-chip--teal']);
    expect(chips[1]).toEqual(['Not delivered', 'rm-chip rm-chip--red']);
    const bar = page.root.querySelectorAll('.rm-bar')[1];
    expect([...bar.querySelectorAll('.rm-bar__seg')].map((el) => el.getAttribute('data-seg'))).toEqual(['reached', 'reached', 'problem', 'idle']);
    expect(bar.getAttribute('aria-label')).toBe('Step 2 of 4: Not delivered');
    expect(hasText(page.root, 'Sent · Nov 11, 1:00 PM')).toBe(true);
    expect(hasText(page.root, 'The patient did not receive this reminder.')).toBe(true);
    expect(page.root.querySelector('a.rm-action')?.getAttribute('href')).toBe('/physio-dashboard/patients/profile?patient_id=enc-1');
  });

  it('opens the four-step tracker under a Past row from its toggle', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Rana Haddad'), 'the rows');

    expect(page.root.querySelector('.rm-tracker')).toBeNull();
    const toggle = byRole(page.root, 'button', 'Timeline for Rana Haddad');
    expect(toggle?.getAttribute('aria-expanded')).toBe('false');
    await press(toggle);
    expect(toggle?.getAttribute('aria-expanded')).toBe('true');
    const steps = [...page.root.querySelectorAll('.rm-step')];
    expect(steps.map((el) => el.getAttribute('data-step'))).toEqual(['scheduled', 'sent', 'delivered', 'read']);
    expect(steps[2].className).toContain('rm-step--reached');
    expect(textOf(steps[2])).toContain('Nov 11, 2:18 PM');
  });

  it('groups Upcoming rows under their day with no timeline toggle', async () => {
    const upcoming = payload({
      tab: 'upcoming',
      range: null,
      ranges: [],
      range_limited: false,
      empty_state: 'upcoming',
      rows: [
        row({ key: 'u1', label: 'scheduled', day_key: '2026-11-12', day_label: 'Tomorrow · Thu, Nov 12', sends_at: 'Sends Wed, Nov 11 at 9:00 AM', latest_event: null }),
        row({ key: 'u2', patient_name: 'Lina Saad', label: 'scheduled', day_key: '2026-11-12', day_label: 'Tomorrow · Thu, Nov 12', latest_event: null }),
      ],
    });
    const page = await open(upcoming, '/physio-dashboard/reminders?tab=upcoming');
    await waitFor(() => hasText(page.root, 'Lina Saad'), 'the rows');

    expect(page.root.querySelectorAll('.rm-group').length).toBe(1);
    expect(textOf(page.root.querySelector('.rm-group th'))).toBe('Tomorrow · Thu, Nov 12');
    expect(page.root.querySelector('.rm-toggle')).toBeNull();
    expect(page.root.querySelector('.rm-bar')).toBeNull();
    expect(hasText(page.root, 'Sends Wed, Nov 11 at 9:00 AM')).toBe(true);
    expect(page.root.querySelector('.rm-range')).toBeNull();
    expect(page.api.last(LIST)?.params).toMatchObject({ tab: 'upcoming' });
  });

  it('asks for the chosen status, range and tab, and searches after a pause', async () => {
    const page = await open();
    await waitFor(() => hasText(page.root, 'Rana Haddad'), 'the rows');

    await press(page.root.querySelector('[data-filter="not_delivered"]'));
    await waitFor(() => page.api.last(LIST)?.params?.status === 'not_delivered', 'the status request');
    await press(page.root.querySelector('[data-range="30"]'));
    await waitFor(() => page.api.last(LIST)?.params?.range === '30', 'the range request');
    await typeInto(page.root.querySelector('#rm-search'), 'rana');
    await waitFor(() => page.api.last(LIST)?.params?.q === 'rana', 'the search request');
  });

  it('offers all dates from the range empty state', async () => {
    const page = await open(payload({ rows: [], empty_state: 'range', filters: [] }));
    await waitFor(() => hasText(page.root, 'No reminders in the last 7 days'), 'the empty state');

    expect(hasText(page.root, 'Older reminders are still here. Show every date to see them.')).toBe(true);
    await press(page.root.querySelector('[data-action="show-all-dates"]'));
    await waitFor(() => page.api.last(LIST)?.params?.range === 'all', 'the show-all request');
  });

  it('says the reminders are paused', async () => {
    const page = await open(payload({ paused: true }));
    await waitFor(() => hasText(page.root, 'Reminders are paused by TheraLink'), 'the notice');
  });

  it('shows the lock screen, with the plan, when the plan has no reminders', async () => {
    const page = await open({ data: { locked: true, upgrade_plan: 'Pro' } });
    await waitFor(() => textOf(page.root.querySelector('.tl-feature-lock__title')) !== '', 'the lock');

    // The plan name is isolated (LRI/PDI) so it keeps its order inside Arabic; English text is otherwise the same.
    const plain = (node: Element | null) => textOf(node).replace(/[\u2066\u2069]/g, '');
    expect(plain(page.root.querySelector('.tl-feature-lock__title'))).toBe('WhatsApp reminders are on the Pro plan.');

    expect(plain(page.root.querySelector('.tl-feature-lock__badge'))).toBe('Pro plan');
    expect(byRole(page.root, 'link', 'Upgrade plan')?.getAttribute('href')).toBe('/physio-dashboard/subscription');
    expect(page.root.querySelector('table')).toBeNull();
  });

  it('prints the Arabic copy and the server times in Arabic', async () => {
    const page = await open(payload(), '/physio-dashboard/reminders', 'ar');
    await waitFor(() => hasText(page.root, 'تذكيرات واتساب'), 'the Arabic page');

    expect(allByRole(page.root, 'tab').map((tab) => textOf(tab))).toEqual(['السابقة', 'القادمة']);
    expect(hasText(page.root, /عرض .+ إلى .+ من .+ تذكير/)).toBe(true);
    expect(hasText(page.root, 'لم يستلم المريض هذا التذكير.')).toBe(true);
    expect(hasText(page.root, 'Delivered')).toBe(false);
  });
});
