// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { reply } from '@/test/api';
import { allByRole, byRole, hasText, press, textOf, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { PhysioDashboardPage } from './DashboardPage';

const payload = {
  greeting: 'Welcome back, Dr. Saab',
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
    // Each panel carries its own retry, and the hero still greets.
    for (const slot of ['dashboard-schedule', 'dashboard-follow-ups', 'dashboard-recent']) {
      expect(byRole(page.root.querySelector(`[data-slot="${slot}"]`)!, 'alert')).not.toBeNull();
    }
    expect(allByRole(page.root, 'button', /retry|try again/i).length).toBeGreaterThanOrEqual(3);
    expect(byRole(page.root, 'heading', 'Welcome back')?.tagName).toBe('H1');
  });
});

const full = {
  greeting: 'Welcome back, Dr. Saab',
  stats: { today: 4, remaining_week: 9, open_cases: 17 },
  schedule: {
    has_more: true,
    next: { time: '09:00', name: 'Ali Haddad' },
    done_for_today: false,
    rows: [
      { id: 'a1', time: '09:00', name: 'Ali Haddad', type_label: 'Follow-up', status: 'scheduled', status_label: 'Scheduled' },
      { id: 'a2', time: '13:30', name: 'Lina Fares', type_label: 'Assessment', status: 'missed', status_label: 'Missed' },
    ],
  },
  follow_ups: [
    { patient_id: 'p/1', case_id: 'c 1', patient_name: 'Noor Saab', initials: 'ns', case_title: 'Knee sprain', last_session_date: 'May 1, 2026', days_since_last_session: 45 },
    { patient_id: 'p2', case_id: 'c2', patient_name: 'Karim Daou', initials: 'kd', case_title: 'Shoulder', last_session_date: null, days_since_last_session: null },
  ],
  recent_patients: { has_more: true, rows: [{ id: 'p/9', name: 'Rima Khoury', initials: 'RK' }] },
};

const open = async (data: unknown = full) => {
  const page = await renderPage(<PhysioDashboardPage />, { path: '/physio-dashboard', routes: { 'GET /physio/dashboard': { data } as never } });
  await waitFor(() => hasText(page.root, '17'), 'open cases count');
  return page;
};

/** The panel (card) whose heading is this title. */
const panel = (root: ParentNode, title: string | RegExp) => byRole(root, 'heading', title)?.closest('[data-slot="card"]') ?? null;

describe('physio dashboard: welcome banner and metrics', () => {
  it('greets the therapist in a compact banner with one supporting line', async () => {
    const page = await open();
    const h1s = page.root.querySelectorAll('h1');
    expect(h1s.length).toBe(1);
    expect(byRole(page.root, 'heading', 'Welcome back, Dr. Saab')?.tagName).toBe('H1');

    const hero = h1s[0].closest('[data-slot="card"]')!;
    expect(hero).not.toBeNull();
    expect(hasText(hero, 'Ready to help your patients today?')).toBe(true);
    expect(hero.querySelectorAll('p')).toHaveLength(1);
    expect(hero.querySelectorAll('a, button')).toHaveLength(0);
    const art = hero.querySelector('[data-slot="hero-art"] img')!;
    expect(art.getAttribute('src')).toBe('/Images/spin-images/appointment.webp');
    expect(art.getAttribute('alt')).toBe('');
  });

  it('labels the metrics and shows the three numbers with their captions', async () => {
    const page = await open();

    expect(byRole(page.root, 'heading', 'Key metrics')).not.toBeNull();
    for (const text of ['4', '9', '17', 'All statuses', 'This week', 'Under your care', "Today's appointments", 'Upcoming sessions', 'Open cases']) {
      expect(hasText(page.root, text)).toBe(true);
    }
  });

  it('makes each key number a link to where it lives', async () => {
    const page = await open();
    const stats = page.root.querySelector('[data-slot="dashboard-stats"]')!;

    expect(allByRole(stats, 'link').map((link) => [textOf(link), link.getAttribute('href')])).toEqual([
      ["Today's appointments4All statuses", '/physio-dashboard/appointments'],
      ['Upcoming sessions9This week', '/physio-dashboard/appointments'],
      ['Open cases17Under your care', '/physio-dashboard/patients'],
    ]);
  });
});

describe('physio dashboard: welcome date', () => {
  // Monday 16 November 2026, 08:00 local. Only Date is faked, so the query and waitFor timers still run.
  const monday = new Date(2026, 10, 16, 8, 0);
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] });
    vi.setSystemTime(monday);
  });
  afterEach(() => {
    vi.useRealTimers();
  });

  const heroOf = (root: ParentNode) => root.querySelector('h1')!.closest('[data-slot="card"]')!;
  it('puts today\'s date above the greeting as a <time> eyebrow', async () => {
    const page = await open();
    const time = heroOf(page.root).querySelector('time')!;

    expect(time.getAttribute('datetime')).toBe('2026-11-16');
    expect(textOf(time)).toBe('Monday, November 16');
    expect(time.className).toContain('uppercase');
    expect(time.className).toContain('text-primary-ink');
    // The eyebrow comes before the h1 in reading order.
    expect(time.compareDocumentPosition(page.root.querySelector('h1')!) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy();
  });

  it('words statuses, follow-up dates and day counts in Arabic', async () => {
    const page = await renderPage(<PhysioDashboardPage />, { path: '/physio-dashboard', locale: 'ar', routes: { 'GET /physio/dashboard': { data: full } as never } });
    await waitFor(() => hasText(page.root, 'Noor Saab'), 'the follow-ups');

    expect(hasText(page.root, 'مجدول')).toBe(true);
    expect(hasText(page.root, 'فائت')).toBe(true);
    expect(hasText(page.root, 'التالي')).toBe(true);
    expect(hasText(page.root, 'قبل ٤٥ يومًا')).toBe(true);
    expect(byRole(page.root, 'heading', 'أهلًا بعودتك، د. Saab')).not.toBeNull();
  });

  it('formats the date in the active locale (Arabic)', async () => {
    const page = await renderPage(<PhysioDashboardPage />, { path: '/physio-dashboard', locale: 'ar', routes: { 'GET /physio/dashboard': { data: full } as never } });
    await waitFor(() => hasText(page.root, 'Noor Saab'), 'dashboard content');
    const time = heroOf(page.root).querySelector('time')!;

    expect(time.getAttribute('datetime')).toBe('2026-11-16');
    expect(textOf(time)).toBe(new Intl.DateTimeFormat('ar-u-nu-arab', { weekday: 'long', day: 'numeric', month: 'long' }).format(monday));
    expect(textOf(time)).toContain('نوفمبر');
  });

  it('keeps appointments and quick action links on their existing destinations', async () => {
    const page = await open();

    expect(byRole(panel(page.root, "Today's schedule")!, 'link', 'View all')?.getAttribute('href')).toBe('/physio-dashboard/appointments');
    expect(byRole(byRole(page.root, 'navigation', 'Quick actions')!, 'link', 'Schedule appointment')?.getAttribute('href')).toBe('/physio-dashboard/appointments');
  });
});

describe('physio dashboard: schedule', () => {
  it('lists today\'s rows with 24h time, name, type and a status badge, and links View all', async () => {
    const page = await open();
    const schedule = panel(page.root, "Today's schedule");

    const rows = allByRole(schedule!, 'listitem');
    expect(rows).toHaveLength(2);
    expect(textOf(rows[0])).toContain('09:00');
    expect(textOf(rows[0])).toContain('Ali Haddad');
    expect(textOf(rows[0])).toContain('Follow-up');
    expect(textOf(rows[0])).toContain('Scheduled');
    expect(textOf(rows[1])).toContain('Lina Fares');
    expect(textOf(rows[1])).toContain('Missed');
    expect(byRole(schedule!, 'link', 'View all')?.getAttribute('href')).toBe('/physio-dashboard/appointments');
    expect(allByRole(schedule!, 'link').filter((link) => link.closest('li'))).toHaveLength(0);
  });

  it('marks the next appointment with aria-current and an Up next pill', async () => {
    const page = await open();
    const [first, second] = allByRole(panel(page.root, "Today's schedule")!, 'listitem');

    expect(first.getAttribute('aria-current')).toBe('true');
    expect(hasText(first, 'Up next')).toBe(true);
    expect(second.getAttribute('aria-current')).toBeNull();
    expect(hasText(second, 'Up next')).toBe(false);
  });

  it('tones each status badge (scheduled is the accent, missed is danger)', async () => {
    const page = await open();
    const rows = allByRole(panel(page.root, "Today's schedule")!, 'listitem');
    const tones = rows.map((row) => Array.from(row.querySelectorAll('[data-slot="badge"]')).pop()!.getAttribute('data-variant'));

    expect(tones).toEqual(['primary', 'destructive']);
  });

  it('says when no visits are left today and offers to schedule one', async () => {
    const page = await open({ ...full, schedule: { ...full.schedule, has_more: false, next: null, done_for_today: true } });
    const schedule = panel(page.root, "Today's schedule")!;

    expect(hasText(schedule, 'No upcoming appointments left today.')).toBe(true);
    expect(byRole(schedule, 'link', 'Schedule appointment')?.getAttribute('href')).toBe('/physio-dashboard/appointments');
    expect(schedule.querySelector('[aria-current]')).toBeNull();
  });

  it('shows the empty state with a Schedule appointment link when nothing is booked today', async () => {
    const page = await open({ ...full, schedule: { has_more: false, next: null, done_for_today: false, rows: [] } });
    const schedule = panel(page.root, "Today's schedule")!;

    expect(hasText(schedule, 'No appointments today')).toBe(true);
    expect(hasText(schedule, 'Your schedule is clear for today.')).toBe(true);
    expect(byRole(schedule, 'list')).toBeNull();
    expect(byRole(schedule, 'link', 'Schedule appointment')?.getAttribute('href')).toBe('/physio-dashboard/appointments');
  });
});

describe('physio dashboard: follow-ups', () => {
  const five = Array.from({ length: 5 }, (_, index) => ({
    patient_id: `p${index}`,
    case_id: `c${index}`,
    patient_name: `Patient ${index}`,
    initials: `p${index}`,
    case_title: `Case ${index}`,
    last_session_date: 'May 1, 2026',
    days_since_last_session: 40 + index,
  }));

  it('makes each follow-up row a link to the case, both ids encoded, with no View case button', async () => {
    const page = await open();
    const followUps = panel(page.root, /Pending follow-ups/)!;

    expect(hasText(followUps, 'Open cases without a session in more than 30 days.')).toBe(true);
    expect(byRole(followUps, 'link', 'View case')).toBeNull();
    expect(allByRole(followUps, 'link').map((link) => link.getAttribute('href'))).toEqual([
      '/physio-dashboard/patients/case?patient_id=p%2F1&case_id=c%201',
      '/physio-dashboard/patients/case?patient_id=p2&case_id=c2',
    ]);
  });

  it('shows days ago, or "Never" with no sessions recorded, and no last session line', async () => {
    const page = await open();
    const [recent, never] = allByRole(panel(page.root, /Pending follow-ups/)!, 'listitem');

    expect(textOf(recent)).toContain('Noor Saab');
    expect(textOf(recent)).toContain('Knee sprain');
    expect(textOf(recent)).toContain('45 days ago');
    expect(textOf(recent)).not.toContain('Last session');
    expect(recent.querySelector('[data-slot="badge"] svg')).not.toBeNull();
    expect(textOf(never)).toContain('Never');
  });

  it('previews three rows and toggles the rest with Show all and Show fewer', async () => {
    const page = await open({ ...full, follow_ups: five });
    const followUps = panel(page.root, /Pending follow-ups/)!;

    expect(allByRole(followUps, 'listitem')).toHaveLength(3);
    expect(hasText(followUps, '5+')).toBe(true);
    const toggle = byRole(followUps, 'button', 'Show all (5)')!;
    expect(toggle.getAttribute('aria-expanded')).toBe('false');

    await press(toggle);
    expect(allByRole(followUps, 'listitem')).toHaveLength(5);
    const fewer = byRole(followUps, 'button', 'Show fewer')!;
    expect(fewer.getAttribute('aria-expanded')).toBe('true');

    await press(fewer);
    expect(allByRole(followUps, 'listitem')).toHaveLength(3);
  });

  it('has no toggle for three rows or fewer', async () => {
    const page = await open();

    expect(byRole(panel(page.root, /Pending follow-ups/)!, 'button')).toBeNull();
  });

  it('says there are no follow-ups when every case is recent', async () => {
    const page = await open({ ...full, follow_ups: [] });

    expect(hasText(page.root, 'No pending follow-ups')).toBe(true);
  });
});

describe('physio dashboard: quick actions and recent patients', () => {
  it('keeps quick actions and recent patients in separate sections and preserves their links', async () => {
    const page = await open();
    const quick = byRole(page.root, 'navigation', 'Quick actions')!;
    const recent = panel(page.root, 'Recent patients')!;
    expect(quick).not.toBeNull();
    expect(recent).not.toBeNull();
    expect(byRole(quick, 'link', 'Add patient')?.getAttribute('href')).toBe('/physio-dashboard/patients');
    expect(byRole(quick, 'link', 'Schedule appointment')?.getAttribute('href')).toBe('/physio-dashboard/appointments');
    expect(byRole(quick, 'link', 'Notifications')?.getAttribute('href')).toBe('/physio-dashboard/notifications');
  });

  it('renders the sections inside the dashboard wrapper with the stats under the hero', async () => {
    const page = await open();
    const slots = Array.from(page.root.querySelectorAll('[data-slot="dashboard"] [data-slot^="dashboard-"]')).map((el) => el.getAttribute('data-slot'));

    expect(slots).toEqual(['dashboard-hero', 'dashboard-stats', 'dashboard-schedule', 'dashboard-recent', 'dashboard-follow-ups', 'dashboard-quick-actions']);
    expect(page.root.querySelector('[data-slot="dashboard-stats"]')!.className).toContain('order-3');
  });

  it('lists recent patients as links to the profile, with View all', async () => {
    const page = await open();
    const recent = panel(page.root, 'Recent patients')!;

    expect(textOf(byRole(recent, 'listitem'))).toContain('Rima Khoury');
    expect(byRole(recent, 'link', /Rima Khoury/)?.getAttribute('href')).toBe('/physio-dashboard/patients/profile?patient_id=p%2F9');
    expect(byRole(recent, 'link', 'View all')?.getAttribute('href')).toBe('/physio-dashboard/patients');
  });

  it('invites adding the first patient when there are none', async () => {
    const page = await open({ ...full, recent_patients: { has_more: false, rows: [] } });
    const recent = panel(page.root, 'Recent patients')!;

    expect(hasText(recent, 'No patients yet')).toBe(true);
    expect(hasText(recent, 'Add your first patient to get started.')).toBe(true);
    expect(byRole(recent, 'link', 'Add your first patient')?.getAttribute('href')).toBe('/physio-dashboard/patients');
    expect(byRole(recent, 'link', 'View all')?.getAttribute('href')).toBe('/physio-dashboard/patients');
  });
});

describe('physio dashboard: frame', () => {
  it('shows the captions as quiet text under the numbers, not as changes or a footer', async () => {
    const page = await open();

    expect(hasText(page.root, 'All statuses')).toBe(true);
    expect(page.root.querySelector('p.text-success, p.text-warning, p.text-destructive')).toBeNull();
  });

  it('keeps the panels on placeholders, free of empty-state copy, while loading', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<PhysioDashboardPage />, { path: '/physio-dashboard', routes: { 'GET /physio/dashboard': () => new Promise((resolve) => { release = resolve; }) } });

    expect(page.root.querySelectorAll('[aria-hidden="true"] .animate-pulse').length).toBeGreaterThan(0);
    expect(hasText(page.root, 'No pending follow-ups')).toBe(false);
    expect(hasText(page.root, 'No appointments today')).toBe(false);
    expect(hasText(page.root, 'No patients yet')).toBe(false);
    expect(hasText(page.root, 'Welcome back')).toBe(false);
    // The hero holds its skeleton inside the single h1 while the greeting loads.
    expect(page.root.querySelectorAll('h1').length).toBe(1);
    expect(page.root.querySelector('h1 [aria-hidden="true"] .animate-pulse')).not.toBeNull();

    release({ data: full });
    await waitFor(() => hasText(page.root, 'Noor Saab'));
    expect(hasText(page.root, 'Welcome back, Dr. Saab')).toBe(true);
    expect(hasText(page.root, 'Ali Haddad')).toBe(true);
  });
});
