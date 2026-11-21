// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { reply } from '@/test/api';
import { allByRole, byRole, hasText, textOf, waitFor } from '@/test/dom';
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
const panel = (root: ParentNode, title: string) => byRole(root, 'heading', title)?.closest('[data-slot="card"]') ?? null;

describe('physio dashboard: hero and metrics', () => {
  it('greets the therapist in one hero card with the subtitle, the Care in motion line and the illustration', async () => {
    const page = await open();
    const h1s = page.root.querySelectorAll('h1');
    expect(h1s.length).toBe(1);
    expect(byRole(page.root, 'heading', 'Welcome back, Dr. Saab')?.tagName).toBe('H1');

    const hero = h1s[0].closest('[data-slot="card"]')!;
    expect(hero).not.toBeNull();
    expect(hasText(hero, 'Ready to help your patients today?')).toBe(true);
    expect(hasText(hero, 'Follow-ups, sessions, and the people under your care in one place.')).toBe(true);
    // The illustration is decorative: empty alt, and hidden from assistive tech with its fade.
    const art = hero.querySelector('img');
    expect(art?.getAttribute('src')).toBe('/Images/spin-images/appointment.webp');
    expect(art?.getAttribute('alt')).toBe('');
    expect(art?.closest('[aria-hidden="true"]')).not.toBeNull();
  });

  it('labels the metrics and shows the three numbers with their captions', async () => {
    const page = await open();

    expect(byRole(page.root, 'heading', 'Key metrics')).not.toBeNull();
    for (const text of ['4', '9', '17', 'All statuses', 'This week', 'Under your care', "Today's appointments", 'Upcoming sessions', 'Open cases']) {
      expect(hasText(page.root, text)).toBe(true);
    }
  });
});

describe('physio dashboard: hero today', () => {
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
  const chips = (root: ParentNode) => Array.from(heroOf(root).querySelectorAll('[data-slot="hero-chip"]')).map((chip) => textOf(chip));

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

    expect(hasText(page.root, 'Follow-up · مجدول')).toBe(true);
    expect(hasText(page.root, 'Assessment · فائت')).toBe(true);
    expect(hasText(page.root, 'قبل ٤٥ يومًا')).toBe(true);
    expect(hasText(page.root, 'آخر جلسة ٠١ مايو ٢٠٢٦')).toBe(true);
  });

  it('formats the date in the active locale (Arabic)', async () => {
    const page = await renderPage(<PhysioDashboardPage />, { path: '/physio-dashboard', locale: 'ar', routes: { 'GET /physio/dashboard': { data: full } as never } });
    await waitFor(() => page.root.querySelector('[data-slot="hero-chip"]') !== null, 'hero chips');
    const time = heroOf(page.root).querySelector('time')!;

    expect(time.getAttribute('datetime')).toBe('2026-11-16');
    expect(textOf(time)).toBe(new Intl.DateTimeFormat('ar-u-nu-arab', { weekday: 'long', day: 'numeric', month: 'long' }).format(monday));
    expect(textOf(time)).toContain('نوفمبر');
    expect(chips(page.root)[0]).toBe('٤ مواعيد اليوم');
    expect(chips(page.root)[1]).toBe('التالي: ⁦09:00⁩ · Ali Haddad');
  });

  it('counts today\'s appointments and names the next visit in two chips', async () => {
    const page = await open();

    expect(chips(page.root)).toEqual(['4 appointments today', 'Next: 09:00 · Ali Haddad']);
    expect(byRole(heroOf(page.root), 'list', 'Today at a glance')).not.toBeNull();
  });

  it('uses the singular for one appointment', async () => {
    const page = await open({ ...full, stats: { ...full.stats, today: 1 } });

    expect(chips(page.root)[0]).toBe('1 appointment today');
  });

  it('says all done for today once no visits are left ahead', async () => {
    const page = await open({ ...full, schedule: { ...full.schedule, next: null, done_for_today: true } });

    expect(chips(page.root)).toEqual(['4 appointments today', 'All done for today']);
    expect(heroOf(page.root).querySelector('[data-slot="hero-chip"] svg')).not.toBeNull();
  });

  it('shows only "No appointments today" when nothing is booked', async () => {
    const page = await open({ ...full, stats: { ...full.stats, today: 0 }, schedule: { has_more: false, next: null, done_for_today: false, rows: [] } });

    expect(chips(page.root)).toEqual(['No appointments today']);
  });

  it('links the schedule and booking buttons to the appointments page', async () => {
    const page = await open();
    const hero = heroOf(page.root);

    expect(byRole(hero, 'link', "View today's schedule")?.getAttribute('href')).toBe('/physio-dashboard/appointments');
    expect(byRole(hero, 'link', 'Schedule appointment')?.getAttribute('href')).toBe('/physio-dashboard/appointments');
    // Same targets as the schedule panel's View all and the Quick actions row.
    expect(byRole(panel(page.root, "Today's schedule")!, 'link', 'View all')?.getAttribute('href')).toBe('/physio-dashboard/appointments');
    expect(byRole(byRole(page.root, 'navigation', 'Quick actions')!, 'link', 'Schedule appointment')?.getAttribute('href')).toBe('/physio-dashboard/appointments');
  });

  it('keeps the Care in motion line as the last line of the hero', async () => {
    const page = await open();
    const header = heroOf(page.root).querySelector('header')!;

    expect(textOf(header.lastElementChild!)).toBe('Follow-ups, sessions, and the people under your care in one place.');
  });

  it('holds skeleton chips, not a count, while the dashboard loads', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await renderPage(<PhysioDashboardPage />, { path: '/physio-dashboard', routes: { 'GET /physio/dashboard': () => new Promise((resolve) => { release = resolve; }) } });
    const hero = heroOf(page.root);

    expect(hero.querySelector('time')?.getAttribute('datetime')).toBe('2026-11-16');
    expect(hero.querySelectorAll('[data-slot="hero-summary-loading"] .animate-pulse').length).toBe(2);
    expect(hero.querySelector('[data-slot="hero-chip"]')).toBeNull();

    release({ data: full });
    await waitFor(() => hasText(page.root, 'Noor Saab'));
    expect(chips(page.root)).toEqual(['4 appointments today', 'Next: 09:00 · Ali Haddad']);
  });
});

describe('physio dashboard: schedule', () => {
  it('lists today\'s rows with 24h time, name and a "type · status" badge, and links View all when there are more', async () => {
    const page = await open();
    const schedule = panel(page.root, "Today's schedule");

    expect(hasText(schedule!, 'Appointments for today.')).toBe(true);
    const rows = allByRole(schedule!, 'listitem');
    expect(rows.map((row) => textOf(row))).toEqual(['09:00Ali HaddadFollow-up · Scheduled', '13:30Lina FaresAssessment · Missed']);
    expect(byRole(schedule!, 'link', 'View all')?.getAttribute('href')).toBe('/physio-dashboard/appointments');
    // The phone-only callout names the next visit.
    expect(hasText(schedule!, 'Next appointment today')).toBe(true);
    expect(hasText(schedule!, '09:00 · Ali Haddad')).toBe(true);
  });

  it('tones each status badge (scheduled is the accent, missed is danger)', async () => {
    const page = await open();
    const schedule = panel(page.root, "Today's schedule")!;
    const badges = Array.from(schedule.querySelectorAll('[data-slot="badge"]'));

    expect(badges.map((badge) => badge.getAttribute('data-variant'))).toEqual(['primary', 'destructive']);
  });

  it('hides View all when today fits the preview, and says when no visits are left', async () => {
    const page = await open({ ...full, schedule: { ...full.schedule, has_more: false, next: null, done_for_today: true } });
    const schedule = panel(page.root, "Today's schedule")!;

    expect(byRole(schedule, 'link', 'View all')).toBeNull();
    expect(hasText(schedule, 'No upcoming appointments left today.')).toBe(true);
    expect(hasText(schedule, 'Next appointment today')).toBe(false);
  });

  it('shows the empty state when nothing is booked today', async () => {
    const page = await open({ ...full, schedule: { has_more: false, next: null, done_for_today: false, rows: [] } });
    const schedule = panel(page.root, "Today's schedule")!;

    expect(hasText(schedule, 'No appointments today')).toBe(true);
    expect(hasText(schedule, 'Your schedule is clear for today.')).toBe(true);
    expect(byRole(schedule, 'list')).toBeNull();
  });
});

describe('physio dashboard: follow-ups', () => {
  it('stacks each follow-up as a row card with a View case link to the case, both ids encoded', async () => {
    const page = await open();
    const followUps = panel(page.root, 'Pending follow-ups')!;

    expect(hasText(followUps, 'Open cases without a session in more than 30 days.')).toBe(true);
    expect(byRole(followUps, 'table')).toBeNull();
    const links = allByRole(followUps, 'link', 'View case');
    expect(links.map((link) => link.getAttribute('href'))).toEqual([
      '/physio-dashboard/patients/case?patient_id=p%2F1&case_id=c%201',
      '/physio-dashboard/patients/case?patient_id=p2&case_id=c2',
    ]);
  });

  it('shows days ago and the last session date, or "Never" with no sessions recorded', async () => {
    const page = await open();
    const [recent, never] = allByRole(panel(page.root, 'Pending follow-ups')!, 'listitem');

    expect(textOf(recent)).toContain('Noor Saab');
    expect(textOf(recent)).toContain('Knee sprain');
    expect(textOf(recent)).toContain('45 days ago');
    expect(textOf(recent)).toContain('Last session May 1, 2026');
    expect(recent.querySelector('[data-slot="badge"] svg')).not.toBeNull();
    expect(textOf(never)).toContain('Never');
    expect(textOf(never)).toContain('No sessions recorded');
  });

  it('says there are no follow-ups when every case is recent', async () => {
    const page = await open({ ...full, follow_ups: [] });

    expect(hasText(page.root, 'No pending follow-ups')).toBe(true);
  });
});

describe('physio dashboard: rail', () => {
  it('holds only quick actions then recent patients, no art card, and links the quick actions', async () => {
    const page = await open();
    const rail = page.root.querySelector('aside')!;

    expect(rail.querySelector('img')).toBeNull();
    expect(hasText(rail, 'Follow-ups, sessions, and the people under your care in one place.')).toBe(false);
    expect(allByRole(rail, 'heading').map((heading) => textOf(heading))).toEqual(['Quick actions', 'Recent patients']);
    // The illustration appears exactly once on the page, in the hero.
    expect(page.root.querySelectorAll('img[src="/Images/spin-images/appointment.webp"]').length).toBe(1);
    const quick = byRole(page.root, 'navigation', 'Quick actions')!;
    expect(byRole(quick, 'link', 'Add patient')?.getAttribute('href')).toBe('/physio-dashboard/patients');
    expect(byRole(quick, 'link', 'Schedule appointment')?.getAttribute('href')).toBe('/physio-dashboard/appointments');
    expect(byRole(quick, 'link', 'Notifications')?.getAttribute('href')).toBe('/physio-dashboard/notifications');
  });

  it('lists recent patients with a View link to the profile and View all', async () => {
    const page = await open();
    const recent = panel(page.root, 'Recent patients')!;

    expect(hasText(recent, "Patients you've seen recently.")).toBe(true);
    expect(textOf(byRole(recent, 'listitem'))).toContain('Rima Khoury');
    expect(byRole(recent, 'link', 'View')?.getAttribute('href')).toBe('/physio-dashboard/patients/profile?patient_id=p%2F9');
    expect(byRole(recent, 'link', 'View all')?.getAttribute('href')).toBe('/physio-dashboard/patients');
  });

  it('invites adding the first patient when there are none', async () => {
    const page = await open({ ...full, recent_patients: { has_more: false, rows: [] } });
    const recent = panel(page.root, 'Recent patients')!;

    expect(hasText(recent, 'No patients yet')).toBe(true);
    expect(hasText(recent, 'Add your first patient to get started.')).toBe(true);
    expect(byRole(recent, 'link', 'Add your first patient')?.getAttribute('href')).toBe('/physio-dashboard/patients');
    expect(byRole(recent, 'link', 'View all')).toBeNull();
  });
});

describe('physio dashboard: frame', () => {
  it('shows the captions as quiet text under the numbers, not as changes or a footer', async () => {
    const page = await open();

    expect(hasText(page.root, 'All statuses')).toBe(true);
    expect(page.root.querySelector('p.text-success, p.text-warning, p.text-destructive')).toBeNull();
    expect(page.root.querySelector('.border-dashed')).toBeNull();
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
