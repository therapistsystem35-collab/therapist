// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, invalid, reply, type Handler } from '@/test/api';
import { byLabel, byRole, choose, hasText, press, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { PatientAppointment, PatientAppointments } from '../../../lib/api/physio/appointments';
import { AppointmentsChainPage } from './AppointmentsChainPage';

const APPOINTMENTS = '/physio/patients/p1/appointments';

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

const open = (routes: Record<string, Handler> = {}, search = '?patient_id=p1') =>
  renderPage(<AppointmentsChainPage />, { path: `/physio-dashboard/patients/appointments${search}`, routes: { [`GET ${APPOINTMENTS}`]: chain(visits), ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => byRole(page.root, 'navigation', 'Patient record sections'), 'the visits');
  return page;
}

async function filterBy(root: HTMLElement, day: string) {
  await press(byRole(root, 'button', /^Filter by date|^Mon/));
  const grid = await waitFor(() => byRole(root, 'grid', 'Month days'), 'the month');
  await press(byRole(grid, 'gridcell', new RegExp(`${day}$`)));
}

describe('AppointmentsChainPage', () => {
  it('shows the visits as a timeline with their status, and the visit count', async () => {
    const page = await loaded();

    expect(page.meta().title).toBe('Appointments');
    expect(hasText(page.root, '2 visits · File No F-102')).toBe(true);
    expect(hasText(page.root, 'Mon, Nov 9')).toBe(true);
    expect(hasText(page.root, 'Upcoming')).toBe(true);
    expect(hasText(page.root, 'Completed')).toBe(true);
    expect(byRole(page.root, 'link', 'Visits')?.getAttribute('aria-current')).toBe('page');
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
    expect((byLabel(form, 'Clinic location') as HTMLSelectElement).value).toBe('loc1');
    await typeInto(byLabel(form, 'Hour'), '11');
    await press(byRole(form, 'radio', 'Initial'));
    await choose(byLabel(form, 'Clinic location'), 'loc2');
    await typeInto(byLabel(form, /^Pre-session notes/), 'First assessment');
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
    expect(byLabel(form, 'Clinic location')).toBeNull();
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
    expect(hasText(detail, 'Mon, Nov 9 — 10:00 AM · 45 min')).toBe(true);
    expect(byRole(detail, 'link', '+961 70 123 456')?.getAttribute('href')).toBe('tel:+96170123456');
    expect(hasText(detail, 'Bring the MRI')).toBe(true);

    await press(byRole(detail, 'button', 'Delete'));
    const confirm = await waitFor(() => byRole(page.root, 'alertdialog'));
    await press(byRole(confirm, 'button', 'Delete'));

    await waitFor(() => page.api.calls(`DELETE ${APPOINTMENTS}/a1`).length === 1);
    await waitForGone(() => byRole(page.root, 'dialog', /Rana Haddad/), 'the visit detail');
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
