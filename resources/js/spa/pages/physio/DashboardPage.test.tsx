// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply } from '@/test/api';
import { allByRole, byRole, hasText, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PhysioDashboardPage } from './DashboardPage';

const payload = {
  greeting: 'Good morning, Maya',
  stats: { today: 4, remaining_week: 9, open_cases: 17 },
  schedule: { has_more: false, next: null, done_for_today: false, rows: [] },
  follow_ups: [],
  recent_patients: { has_more: false, rows: [] },
};

describe('physio dashboard', () => {
  it('titles the page for the browser tab', async () => {
    const page = await renderPage(<PhysioDashboardPage />, { path: '/physio-dashboard', routes: { 'GET /physio/dashboard': { data: payload } } });

    expect(page.meta().title).toBe('Dashboard');
  });

  it('shows the stat cards as loading, not as zero, until the numbers arrive', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<PhysioDashboardPage />, {
      path: '/physio-dashboard',
      routes: { 'GET /physio/dashboard': () => new Promise((resolve) => { release = resolve; }) },
    });

    expect(page.root.querySelectorAll('[aria-busy="true"]').length).toBe(3);
    // Each loading card holds its label for screen readers and no number.
    for (const card of Array.from(page.root.querySelectorAll('[aria-busy="true"]'))) {
      expect(card.textContent).not.toMatch(/\d/);
    }

    release({ data: payload });
    await waitFor(() => hasText(page.root, '17'), 'the open cases number');
    expect(page.root.querySelectorAll('[aria-busy="true"]').length).toBe(0);
  });

  it('shows a retryable error rather than zeros when the dashboard fails', async () => {
    const page = await renderPage(<PhysioDashboardPage />, { path: '/physio-dashboard', routes: { 'GET /physio/dashboard': reply(500, {}) } });

    await waitFor(() => byRole(page.root, 'alert'));
    expect(page.root.querySelectorAll('[aria-busy="true"]').length).toBe(0);
  });
});

const full = {
  greeting: 'Good morning, Maya',
  stats: { today: 4, remaining_week: 9, open_cases: 17 },
  schedule: {
    has_more: true,
    next: { time: '9:00 AM', name: 'Ali Haddad' },
    done_for_today: false,
    rows: [{ id: 'a1', time: '9:00 AM', name: 'Ali Haddad', type_label: 'Follow-up', status: 'scheduled', status_label: 'Scheduled' }],
  },
  follow_ups: [
    { patient_id: 'p/1', case_id: 'c 1', patient_name: 'Noor Saab', initials: 'ns', case_title: 'Knee sprain', last_session_date: '2026-05-01', days_since_last_session: 45 },
    { patient_id: 'p2', case_id: 'c2', patient_name: 'Karim Daou', initials: 'kd', case_title: 'Shoulder', last_session_date: null, days_since_last_session: null },
  ],
  recent_patients: { has_more: true, rows: [{ id: 'p9', name: 'Rima Khoury', initials: 'RK' }] },
};

const open = async (data: unknown = full) => {
  const page = await renderPage(<PhysioDashboardPage />, { path: '/physio-dashboard', routes: { 'GET /physio/dashboard': { data } as never } });
  await waitFor(() => hasText(page.root, 'Good morning, Maya') || hasText(page.root, 'Welcome back'));
  return page;
};

describe('physio dashboard: content', () => {
  it('shows the greeting, the three numbers and their captions', async () => {
    const page = await open();

    expect(byRole(page.root, 'heading', 'Good morning, Maya')).not.toBeNull();
    for (const text of ['4', '9', '17', 'All statuses', 'This week', 'Under your care']) {
      expect(hasText(page.root, text)).toBe(true);
    }
  });

  it('shows the next appointment and the day\'s rows with their status, and View all only when there are more', async () => {
    const page = await open();

    expect(hasText(page.root, '9:00 AM · Ali Haddad')).toBe(true);
    expect(hasText(page.root, 'Follow-up')).toBe(true);
    expect(hasText(page.root, 'Scheduled')).toBe(true);
    expect(allByRole(page.root, 'link', 'View all').map((link) => link.getAttribute('href'))).toEqual(['/physio-dashboard/appointments', '/physio-dashboard/patients']);
    page.unmount();

    const few = await open({ ...full, schedule: { ...full.schedule, has_more: false }, recent_patients: { ...full.recent_patients, has_more: false } });
    expect(allByRole(few.root, 'link', 'View all')).toHaveLength(0);
  });

  it('says so when the day is finished, and when there is nothing scheduled', async () => {
    const done = await open({ ...full, schedule: { ...full.schedule, next: null, done_for_today: true } });
    expect(hasText(done.root, 'No upcoming appointments left today')).toBe(true);
    done.unmount();

    const none = await open({ ...full, schedule: { has_more: false, next: null, done_for_today: false, rows: [] } });
    expect(hasText(none.root, 'No appointments today')).toBe(true);
  });

  it('links each follow-up to its case with both ids encoded, and says "Never" when there was no session', async () => {
    const page = await open();

    expect(byRole(page.root, 'link', 'Noor Saab')?.getAttribute('href')).toBe('/physio-dashboard/patients/case?patient_id=p%2F1&case_id=c%201');
    expect(hasText(page.root, '2026-05-01')).toBe(true);
    expect(hasText(page.root, '45 days ago')).toBe(true);
    expect(hasText(page.root, 'Never')).toBe(true);
    expect(hasText(page.root, 'No sessions recorded')).toBe(true);
    expect(hasText(page.root, 'Patient')).toBe(true);
    expect(hasText(page.root, 'Case')).toBe(true);
    expect(hasText(page.root, 'Last session')).toBe(true);
    expect(hasText(page.root, 'Inactivity')).toBe(true);
    expect(byRole(page.root, 'table')).not.toBeNull();
  });

  it('says there are no follow-ups when every case is recent', async () => {
    const page = await open({ ...full, follow_ups: [] });

    expect(hasText(page.root, 'No pending follow-ups')).toBe(true);
  });

  it('links the quick actions, and each recent patient to their profile', async () => {
    const page = await open();

    expect(hasText(page.root, 'Care in motion')).toBe(true);
    expect(byRole(page.root, 'link', 'Add patient')?.getAttribute('href')).toBe('/physio-dashboard/patients');
    expect(byRole(page.root, 'link', 'Schedule appointment')?.getAttribute('href')).toBe('/physio-dashboard/appointments');
    expect(byRole(page.root, 'link', 'Notifications')?.getAttribute('href')).toBe('/physio-dashboard/notifications');
    expect(byRole(page.root, 'link', 'View: Rima Khoury')?.getAttribute('href')).toBe('/physio-dashboard/patients/profile?patient_id=p9');
  });

  it('invites the first patient when there are none', async () => {
    const page = await open({ ...full, recent_patients: { has_more: false, rows: [] } });

    expect(hasText(page.root, 'No patients yet')).toBe(true);
    expect(byRole(page.root, 'link', 'Add your first patient')?.getAttribute('href')).toBe('/physio-dashboard/patients');
  });
});

describe('physio dashboard: frame', () => {
  it('shows the captions as quiet text under the numbers, not as changes', async () => {
    const page = await open();

    const card = page.root.querySelector('[aria-busy]') ?? page.root;
    expect(hasText(card, 'All statuses')).toBe(true);
    expect(page.root.querySelector('p.text-success, p.text-warning, p.text-destructive')).toBeNull();
  });

  it('puts View all beside the card title, and keeps the card placeholders free of numbers while loading', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<PhysioDashboardPage />, { path: '/physio-dashboard', routes: { 'GET /physio/dashboard': () => new Promise((resolve) => { release = resolve; }) } });

    expect(page.root.querySelectorAll('[aria-hidden="true"] .animate-pulse').length).toBeGreaterThan(0);
    expect(hasText(page.root, 'No appointments today')).toBe(false);
    expect(hasText(page.root, 'No pending follow-ups')).toBe(false);
    expect(hasText(page.root, 'No patients yet')).toBe(false);

    release({ data: full });
    await waitFor(() => hasText(page.root, 'Noor Saab'));
    const header = byRole(page.root, 'heading', "Today's schedule")?.closest('[data-slot="card-header"]') as HTMLElement;
    expect(byRole(header, 'link', 'View all')).not.toBeNull();
  });
});
