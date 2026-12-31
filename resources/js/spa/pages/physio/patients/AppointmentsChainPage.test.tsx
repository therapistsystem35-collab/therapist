// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { bodyOf, invalid, reply, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, textOf, typeInto, waitFor, waitForGone } from '@/test/dom';
import { mockMedia } from '@/test/media';
import { renderPage } from '@/test/renderPage';
import type { PatientAppointment, PatientAppointments } from '../../../lib/api/physio/appointments';
import { AppointmentsChainPage } from './AppointmentsChainPage';

const APPOINTMENTS = '/physio/patients/p1/appointments';
const CONTEXT = '/physio/calendar/appointments/:id/context';
const STATUS = '/physio/calendar/appointments/:id/status';

const visit = (id: string, date: string, label: string, extra: Partial<PatientAppointment> = {}): PatientAppointment => ({
  id,
  date,
  date_label: label,
  time_label: '10:00 AM',
  status_value: 'scheduled',
  status_label: 'Scheduled',
  type_label: 'Follow-up',
  type_class: 'followup',
  duration: 45,
  location_label: 'Hamra Clinic',
  is_private: false,
  injury_title: 'Knee pain',
  notes: null,
  is_today: false,
  is_upcoming: true,
  is_past: false,
  detail: {
    patient_name: 'Rana Haddad',
    date_label: label,
    time_label: '10:00 AM',
    duration_minutes: 45,
    timezone_name: null,
    timezone_note: null,
    type_label: 'Follow-up',
    type_class: 'followup',
    location_label: 'Hamra Clinic',
    is_private: false,
    status_label: 'Scheduled',
    status_value: 'scheduled',
    can_revert_to_scheduled: false,
    has_started: true,
    is_online: false,
    phone: '+96170123456',
    phone_display: '+961 70 123 456',
    notes: 'Bring the MRI',
    reminders_enabled: true,
  },
  ...extra,
});

function chain(appointments: PatientAppointment[], extra: Partial<PatientAppointments> = {}): { data: PatientAppointments } {
  return {
    data: {
      patient_id: 'p1',
      name: 'Rana Haddad',
      file_no: 'F-102',
      initials: 'RH',
      reminders_enabled: true,
      today: '2026-11-07',
      seed: { year: 2026, month: 11 },
      counts: Object.fromEntries(appointments.map((appointment) => [appointment.date, 1])),
      appointments,
      locations: [{ id: 'loc1', name: 'Hamra Clinic' }, { id: 'loc2', name: 'Achrafieh Clinic' }],
      default_location_id: 'loc1',
      requires_clinic_location: false,
      durations: { '30': '30 min', '45': '45 min' },
      types: { initial: 'Initial', followup: 'Follow-up' },
      ...extra,
    } as PatientAppointments,
  };
}

const visits = [visit('a1', '2026-11-09', 'Mon, Nov 9'), visit('a2', '2026-11-02', 'Mon, Nov 2', { status_value: 'completed', status_label: 'Completed', is_upcoming: false, is_past: true })];

const open = (routes: Record<string, Handler> = {}, search = '?patient_id=p1', locale: 'en' | 'ar' = 'en') =>
  renderPage(<AppointmentsChainPage />, { path: `/physio-dashboard/patients/appointments${search}`, locale, routes: { [`GET ${APPOINTMENTS}`]: chain(visits), [`GET ${CONTEXT}`]: { data: { last_session: null, day_sessions: [], day_paid: false, day_paid_total_label: null } }, ...routes } });

async function loaded(routes: Record<string, Handler> = {}, locale: 'en' | 'ar' = 'en') {
  const page = await open(routes, '?patient_id=p1', locale);
  await waitFor(() => byRole(page.root, 'list', /Appointment timeline|المخطط الزمني للمواعيد/) ?? byRole(page.root, 'button', /Schedule first visit/), 'the visits');
  return page;
}

/** Delete lives in the detail modal's actions menu. */
async function chooseDelete(root: HTMLElement, detail: HTMLElement) {
  await key(byRole(detail, 'button', 'Appointment actions'), 'Enter');
  await press(await waitFor(() => byRole(root, 'menuitem', 'Delete'), 'the actions menu'));
}

/** The timeline node of the visit on this day. */
const node = (root: HTMLElement, day: string) => root.querySelector(`time[datetime="${day}"]`)?.closest('li') ?? null;

async function filterBy(root: HTMLElement, day: string) {
  await press(byRole(root, 'button', /^Filter by date|^Mon/));
  const grid = await waitFor(() => byRole(root, 'grid', 'Month days'), 'the month');
  await press(byRole(grid, 'gridcell', new RegExp(`${day}$`)));
}

describe('AppointmentsChainPage', () => {
  let restore: () => void = () => undefined;
  afterEach(() => {
    restore();
    restore = () => undefined;
  });

  it('shows the visits as a timeline with their status, and the visit count', async () => {
    const page = await loaded();

    expect(page.meta().title).toBe('Appointments');
    expect(hasText(page.root, 'Mon, Nov 9')).toBe(true);
    expect(hasText(page.root, 'Upcoming')).toBe(true);
    expect(hasText(page.root, 'Completed')).toBe(true);
    expect(byRole(page.root, 'link', 'Visits')?.getAttribute('aria-current')).toBe('page');
  });

  it('draws the trail in the page and keeps the panel label in the top bar', async () => {
    const page = await loaded();

    expect(page.meta().header).toBe('panel');
    expect(page.meta().breadcrumbs).toBeUndefined();
    expect(byRole(page.root, 'link', 'Patients')?.getAttribute('href')).toBe('/physio-dashboard/patients');
    expect(byRole(page.root, 'link', 'Rana Haddad')?.getAttribute('href')).toBe('/physio-dashboard/patients/profile?patient_id=p1');
    const current = byRole(page.root, 'link', 'Appointments');
    expect(current?.getAttribute('aria-current')).toBe('page');
    expect(current?.hasAttribute('href')).toBe(false);
  });

  it('keeps the record tabs to tablet and phone widths', async () => {
    restore = mockMedia(['(min-width: 1024px)']);
    const wide = await loaded();
    expect(byRole(wide.root, 'navigation', 'Patient record sections')).toBeNull();
    wide.unmount();
    restore();

    restore = mockMedia([]);
    const narrow = await loaded();
    expect(byRole(narrow.root, 'link', 'Visits')?.getAttribute('aria-current')).toBe('page');
  });

  it('heads the page with the chain title and the non-zero counts, without the file number', async () => {
    const page = await loaded({
      [`GET ${APPOINTMENTS}`]: chain([
        ...visits,
        visit('a3', '2026-10-26', 'Mon, Oct 26', { status_value: 'missed', status_label: 'Missed', is_upcoming: false, is_past: true }),
        visit('a4', '2026-10-19', 'Mon, Oct 19', { status_value: 'missed', status_label: 'Missed', is_upcoming: false, is_past: true }),
      ]),
    });

    expect(byRole(page.root, 'heading', 'Appointment chain')).not.toBeNull();
    const counts = Array.from(page.root.querySelectorAll('[data-slot="appointment-count"]')).map((chip) => textOf(chip));
    expect(counts).toEqual(['4 visits', '1 completed', '2 missed']);
    expect(hasText(page.root, 'File No')).toBe(false);
  });

  it('counts the visits of the picked day only', async () => {
    const page = await loaded();

    await filterBy(page.root, '2026-11-02');
    const counts = Array.from(page.root.querySelectorAll('[data-slot="appointment-count"]')).map((chip) => textOf(chip));
    expect(counts).toEqual(['1 visit', '1 completed']);
  });

  it('opens the legend from the info button and closes it with Escape', async () => {
    const page = await loaded();
    const button = byRole(page.root, 'button', 'Appointment legends');
    expect(button?.getAttribute('aria-expanded')).toBe('false');

    await press(button);
    const legend = await waitFor(() => byRole(page.root, 'dialog', 'Appointment legends'), 'the legend');
    expect(button?.getAttribute('aria-expanded')).toBe('true');
    expect(button?.getAttribute('aria-controls')).toBe(legend.id);
    for (const label of ['Status', 'Scheduled', 'Completed', 'Missed', 'Cancelled', 'Type', 'Initial', 'Follow-up', 'Re-assessment', 'Discharge', 'Location', 'Clinic', 'Private']) {
      expect(hasText(legend, label)).toBe(true);
    }

    await key(legend, 'Escape');
    await waitForGone(() => byRole(page.root, 'dialog', 'Appointment legends'), 'the legend');
    expect(button?.getAttribute('aria-expanded')).toBe('false');
  });

  it('puts missed and cancelled visits on the end side and the rest on the start side', async () => {
    const page = await loaded({
      [`GET ${APPOINTMENTS}`]: chain([
        ...visits,
        visit('a3', '2026-10-26', 'Mon, Oct 26', { status_value: 'missed', status_label: 'Missed', is_upcoming: false, is_past: true }),
        visit('a4', '2026-11-16', 'Mon, Nov 16', { status_value: 'cancelled', status_label: 'Cancelled' }),
      ]),
    });

    expect(node(page.root, '2026-11-09')?.dataset.side).toBe('start');
    expect(node(page.root, '2026-11-02')?.dataset.side).toBe('start');
    expect(node(page.root, '2026-10-26')?.dataset.side).toBe('end');
    expect(node(page.root, '2026-11-16')?.dataset.side).toBe('end');
    // Upcoming is a still-scheduled visit: a cancelled future one has no flag.
    expect(hasText(node(page.root, '2026-11-16')!, 'Upcoming')).toBe(false);
  });

  it('shows the date, time, badges, duration, location, case and notes on each card', async () => {
    const page = await loaded({ [`GET ${APPOINTMENTS}`]: chain([visit('a1', '2026-11-09', 'Mon, Nov 9', { notes: 'Bring the MRI' }), visit('a2', '2026-11-10', 'Tue, Nov 10', { is_private: true, location_label: 'Private', injury_title: null })]) });
    const card = node(page.root, '2026-11-09')!;

    expect(textOf(card.querySelector('time'))).toBe('Mon, Nov 9, 2026');
    expect(hasText(card, '10:00 AM')).toBe(true);
    expect(textOf(card.querySelector('[data-slot="appointment-status"]'))).toBe('Scheduled');
    expect(card.querySelector('[data-slot="appointment-type"]')?.getAttribute('data-type')).toBe('followup');
    expect(hasText(card, '45 min')).toBe(true);
    expect(hasText(card, 'Clinic')).toBe(true);
    expect(hasText(card, 'Knee pain')).toBe(true);
    expect(hasText(card, 'Bring the MRI')).toBe(true);
    expect(allByRole(card, 'button', 'Manage')).toHaveLength(1);
    expect(hasText(node(page.root, '2026-11-10')!, 'Private')).toBe(true);
  });

  it('prints the dates and times in Arabic', async () => {
    const page = await loaded({}, 'ar');
    const card = node(page.root, '2026-11-09')!;

    expect(textOf(card.querySelector('time'))).toContain('الاثنين');
    expect(textOf(card.querySelector('time'))).toContain('٩');
    expect(hasText(card, '١٠:٠٠ ص')).toBe(true);
    expect(hasText(card, '10:00 AM')).toBe(false);
  });

  it('names the status, type, duration and place in Arabic, from the machine values', async () => {
    const page = await loaded({
      [`GET ${APPOINTMENTS}`]: chain([
        visit('a1', '2026-11-09', 'Mon, Nov 9', { type_class: 'follow-up', detail: { ...visit('a1', '2026-11-09', 'Mon, Nov 9').detail, type_class: 'follow-up' } }),
        visit('a2', '2026-11-02', 'Mon, Nov 2', { status_value: 'completed', status_label: 'Completed', type_class: 'initial', type_label: 'Initial', is_private: true, location_label: 'Private', is_upcoming: false, is_past: true }),
        visit('a3', '2026-10-26', 'Mon, Oct 26', { status_value: 'rescheduled', status_label: 'Rescheduled', type_class: 'house-call', type_label: 'House call', is_upcoming: false, is_past: true }),
      ]),
    }, 'ar');

    const next = node(page.root, '2026-11-09')!;
    expect(textOf(next.querySelector('[data-slot="appointment-status"]'))).toBe('مجدول');
    expect(textOf(next.querySelector('[data-slot="appointment-type"]'))).toBe('متابعة');
    expect(hasText(next, '٤٥ دقيقة')).toBe(true);
    expect(hasText(next, 'عيادة')).toBe(true);
    expect(hasText(next, 'Scheduled')).toBe(false);
    expect(hasText(next, 'Follow-up')).toBe(false);
    expect(hasText(next, 'min')).toBe(false);

    const done = node(page.root, '2026-11-02')!;
    expect(textOf(done.querySelector('[data-slot="appointment-status"]'))).toBe('مكتمل');
    expect(textOf(done.querySelector('[data-slot="appointment-type"]'))).toBe('أولي');
    expect(hasText(done, 'خاص')).toBe(true);

    // A value the client does not know keeps the label the server sent.
    const other = node(page.root, '2026-10-26')!;
    expect(textOf(other.querySelector('[data-slot="appointment-status"]'))).toBe('Rescheduled');
    expect(textOf(other.querySelector('[data-slot="appointment-type"]'))).toBe('House call');
  });

  it('opens a visit in Arabic: status and type badges, place and day', async () => {
    const page = await loaded({
      [`GET ${APPOINTMENTS}`]: chain([
        visit('a1', '2026-11-09', 'Mon, Nov 9', { is_private: true, location_label: 'Private', detail: { ...visit('a1', '2026-11-09', 'Mon, Nov 9').detail, is_private: true, location_label: 'Private', status_value: 'missed', status_label: 'Missed', type_class: 're-assessment', type_label: 'Re-assessment' } }),
      ]),
    }, 'ar');

    await press(byRole(page.root, 'button', 'إدارة'));
    const detail = await waitFor(() => byRole(page.root, 'dialog', /Rana Haddad/));
    expect(hasText(detail, 'فائت')).toBe(true);
    expect(hasText(detail, 'إعادة تقييم')).toBe(true);
    expect(hasText(detail, 'خاص')).toBe(true);
    expect(hasText(detail, '١٠:٠٠ ص')).toBe(true);
    expect(hasText(detail, '٤٥ دقيقة')).toBe(true);
    for (const english of ['Missed', 'Re-assessment', 'Private', 'Mon, Nov 9', '10:00 AM', 'min']) {
      expect(hasText(detail, english)).toBe(false);
    }
  });

  it('filters the timeline to one day, says when that day is empty, and clears', async () => {
    const page = await loaded();

    await filterBy(page.root, '2026-11-09');
    expect(hasText(page.root, 'Mon, Nov 2')).toBe(false);
    expect(hasText(page.root, 'Mon, Nov 9')).toBe(true);

    await filterBy(page.root, '2026-11-10');
    expect(hasText(page.root, 'No visits on this day')).toBe(true);

    await press(byRole(page.root, 'button', 'Clear'));
    expect(hasText(page.root, 'Mon, Nov 2')).toBe(true);
  });

  it('schedules a visit from today at the default location', async () => {
    const page = await loaded({ [`POST ${APPOINTMENTS}`]: { data: { id: 'a3' } } });

    await press(byRole(page.root, 'button', 'Schedule'));
    const form = await waitFor(() => byRole(page.root, 'dialog', /New appointment/));
    expect((byLabel(form, 'Select clinic location') as HTMLSelectElement).value).toBe('loc1');
    await typeInto(byLabel(form, 'Hour'), '11');
    await press(byRole(form, 'radio', 'Initial'));
    await choose(byLabel(form, 'Select clinic location'), 'loc2');
    await typeInto(byLabel(form, 'Pre-session notes'), 'First assessment');
    await press(byRole(form, 'button', 'Save appointment'));

    await waitFor(() => page.api.calls(`POST ${APPOINTMENTS}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${APPOINTMENTS}`))).toEqual({
      bookingDate: '2026-11-07',
      bookingTimeHour: '11',
      bookingTimeMinute: '00',
      bookingTimePeriod: 'AM',
      bookingDuration: '45',
      bookingType: 'initial',
      bookingLocationType: 'clinic',
      bookingTherapistLocationId: 'loc2',
      bookingNotes: 'First assessment',
    });
    await waitForGone(() => byRole(page.root, 'dialog', /New appointment/), 'the booking form');
  });

  it('drops the clinic for a private visit', async () => {
    const page = await loaded({ [`POST ${APPOINTMENTS}`]: { data: { id: 'a3' } } });

    await press(byRole(page.root, 'button', 'Schedule'));
    const form = await waitFor(() => byRole(page.root, 'dialog', /New appointment/));
    await press(byRole(form, 'radio', 'Private'));
    expect(byRole(form, 'radio', 'Private')?.getAttribute('aria-checked')).toBe('true');
    await press(byRole(form, 'button', 'Save appointment'));

    await waitFor(() => page.api.calls(`POST ${APPOINTMENTS}`).length === 1);
    expect(bodyOf(page.api.last(`POST ${APPOINTMENTS}`))).toMatchObject({ bookingLocationType: 'private', bookingTherapistLocationId: '' });
  });

  it('keeps the booking open with the 422', async () => {
    const page = await loaded({ [`POST ${APPOINTMENTS}`]: invalid({ bookingTime: ['That time overlaps another appointment.'] }) });

    await press(byRole(page.root, 'button', 'Schedule'));
    const form = await waitFor(() => byRole(page.root, 'dialog', /New appointment/));
    await press(byRole(form, 'button', 'Save appointment'));

    await waitFor(() => hasText(form, 'That time overlaps another appointment.'));
    expect(byRole(page.root, 'dialog', /New appointment/)).not.toBeNull();
  });

  it('shows a visit with its phone and notes, and deletes it after confirming', async () => {
    const page = await loaded({ [`DELETE ${APPOINTMENTS}/a1`]: { data: { deleted: true } } });

    await press(byRole(page.root, 'button', 'Manage'));
    const detail = await waitFor(() => byRole(page.root, 'dialog', /Rana Haddad/));
    expect(hasText(detail, 'Mon, Nov 9 · 10:00 AM · 45 min')).toBe(true);
    expect(byRole(detail, 'link', '+961 70 123 456')?.getAttribute('href')).toBe('tel:+96170123456');
    expect(hasText(detail, 'Bring the MRI')).toBe(true);

    await chooseDelete(page.root, detail);
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog'));
    await press(byRole(confirm, 'button', 'Delete'));

    await waitFor(() => page.api.calls(`DELETE ${APPOINTMENTS}/a1`).length === 1);
    await waitForGone(() => byRole(page.root, 'dialog', /Rana Haddad/), 'the visit detail');
  });

  it('sets a visit\'s status from the detail modal, then closes it', async () => {
    const page = await loaded({ [`POST ${STATUS}`]: { data: { saved: true } } });

    await press(byRole(page.root, 'button', 'Manage'));
    const detail = await waitFor(() => byRole(page.root, 'dialog', /Rana Haddad/));
    expect(byRole(detail, 'button', 'Scheduled')).toBeNull();
    await press(byRole(detail, 'button', '✓ Complete'));

    await waitFor(() => page.api.calls(`POST ${STATUS}`).length === 1);
    expect(page.api.last(`POST ${STATUS}`)?.url).toBe('/physio/calendar/appointments/a1/status');
    expect(bodyOf(page.api.last(`POST ${STATUS}`))).toEqual({ status: 'completed' });
    await waitForGone(() => byRole(page.root, 'dialog', /Rana Haddad/), 'the visit detail');
  });

  it('offers only Delete in the chain actions menu', async () => {
    const page = await loaded();

    await press(byRole(page.root, 'button', 'Manage'));
    const detail = await waitFor(() => byRole(page.root, 'dialog', /Rana Haddad/));
    await key(byRole(detail, 'button', 'Appointment actions'), 'Enter');
    const menu = await waitFor(() => byRole(page.root, 'menu', 'Appointment actions'), 'the actions menu');
    expect(allByRole(menu, 'menuitem').map((item) => item.textContent)).toEqual(['Delete']);
  });

  it('shows the clinic picker only with several locations, even when the server requires one', async () => {
    const single = await loaded({ [`GET ${APPOINTMENTS}`]: chain(visits, { locations: [{ id: 'loc1', name: 'Hamra Clinic' }] }), [`POST ${APPOINTMENTS}`]: { data: { id: 'a3' } } });
    await press(byRole(single.root, 'button', 'Schedule'));
    const form = await waitFor(() => byRole(single.root, 'dialog', /New appointment/));
    expect(byLabel(form, 'Select clinic location')).toBeNull();
    await press(byRole(form, 'button', 'Save appointment'));
    await waitFor(() => single.api.calls(`POST ${APPOINTMENTS}`).length === 1);
    expect(bodyOf(single.api.last(`POST ${APPOINTMENTS}`))).toMatchObject({ bookingLocationType: 'clinic', bookingTherapistLocationId: 'loc1' });
    single.unmount();

    const required = await loaded({ [`GET ${APPOINTMENTS}`]: chain(visits, { locations: [{ id: 'loc1', name: 'Hamra Clinic' }], requires_clinic_location: true }) });
    await press(byRole(required.root, 'button', 'Schedule'));
    const requiredForm = await waitFor(() => byRole(required.root, 'dialog', /New appointment/));
    expect(byLabel(requiredForm, 'Select clinic location')).toBeNull();
    expect(hasText(requiredForm, 'Rana Haddad')).toBe(true);
  });

  it('keeps the visit open when the delete fails', async () => {
    const page = await loaded({ [`DELETE ${APPOINTMENTS}/a1`]: reply(500, {}) });

    await press(byRole(page.root, 'button', 'Manage'));
    const detail = await waitFor(() => byRole(page.root, 'dialog', /Rana Haddad/));
    await chooseDelete(page.root, detail);
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog')), 'button', 'Delete'));

    await waitFor(() => page.api.calls(`DELETE ${APPOINTMENTS}/a1`).length === 1);
    const confirm = await waitFor(() => (byRole(page.root, 'alertdialog') && byRole(byRole(page.root, 'alertdialog')!, 'button', 'Cancel')) || null, 'the confirmation to settle');
    await press(confirm);
    await waitFor(() => byRole(page.root, 'dialog', /Rana Haddad/), 'the visit still open');
  });

  it('keeps the record tabs and shows a busy skeleton while the visits load', async () => {
    let release: (value: unknown) => void = () => undefined;
    const page = await open({ [`GET ${APPOINTMENTS}`]: () => new Promise((resolve) => { release = resolve; }) });

    expect(byRole(page.root, 'link', 'Visits')?.getAttribute('aria-current')).toBe('page');
    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    release(chain(visits));
    await waitFor(() => hasText(page.root, 'Mon, Nov 9'));
  });

  it('offers the first visit when there are none', async () => {
    const page = await loaded({ [`GET ${APPOINTMENTS}`]: chain([]) });

    expect(hasText(page.root, 'No appointments yet')).toBe(true);
    expect(byRole(page.root, 'button', 'Schedule first visit')).not.toBeNull();
    expect(byRole(page.root, 'button', /^Filter by date/)).toBeNull();
  });

  it('says the patient is not on the list for a 404, offers a retry otherwise, and asks for a patient without one', async () => {
    const missing = await open({ [`GET ${APPOINTMENTS}`]: reply(404, {}) });
    await waitFor(() => hasText(missing.root, 'This patient is not on your list.'));
    missing.unmount();

    const failed = await open({ [`GET ${APPOINTMENTS}`]: reply(500, {}) });
    await waitFor(() => byRole(failed.root, 'alert'));
    failed.unmount();

    const none = await open({}, '');
    expect(hasText(none.root, 'Open visits from a patient profile.')).toBe(true);
  });
});
