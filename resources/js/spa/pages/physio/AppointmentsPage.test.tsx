// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { invalid, type RecordedRequest } from '@/test/api';
import { allByRole, byLabel, byRole, choose, flush, hasText, key, nameOf, press, typeInto, waitFor } from '@/test/dom';
import { mockMedia } from '@/test/media';
import { renderPage } from '@/test/renderPage';
import { CALENDAR_EVENT_SELECTOR } from '@/components/common/canvas/calendar/calendarDefaults';
import { AppointmentsPage } from './AppointmentsPage';

beforeEach(() => {
  // Characterisation tests target the classic FC7 skin (stable event chip DOM in jsdom).
  window.localStorage.setItem('physio_calendar_skin', 'classic');
});

const calendarEvent = (root: ParentNode): Element | null => root.querySelector(CALENDAR_EVENT_SELECTOR);

/*
 * Characterisation test (UI standardization, Phase 0) for the Physio calendar page. FullCalendar renders
 * in jsdom, so events are real DOM; chips are found by CALENDAR_EVENT_SELECTOR. Everything else is found by role and name.
 */

const URL = '/physio-dashboard/appointments?date=2026-06-10';
const FEED = 'GET /physio/calendar';

const detail = (extra: Record<string, unknown> = {}) => ({
  id: 'a1',
  patientName: 'Ali Haddad',
  date: '2026-06-10',
  dateLabel: 'Wed, 10 Jun 2026',
  timeLabel: '9:00 AM',
  durationMinutes: 45,
  timezoneFriendlyName: null,
  timezoneMismatchNote: null,
  timeHour: '9',
  timeMinute: '00',
  timePeriod: 'AM',
  type: 'followup',
  typeLabel: 'Follow-up',
  typeClass: 'followup',
  locationType: 'clinic',
  therapistLocationId: 'L1',
  locationLabel: 'Clinic',
  isPrivateLocation: false,
  statusLabel: 'Scheduled',
  statusValue: 'scheduled',
  displayStatusValue: 'scheduled',
  canRevertToScheduled: false,
  hasStarted: true,
  phone: null,
  phoneDisplay: null,
  notes: '',
  isGuest: false,
  remindersEnabled: true,
  isOnlineBooked: false,
  onlineBookedAt: null,
  onlinePatientType: null,
  patientKey: 'p1',
  ...extra,
});

const requestSheet = (rows: unknown[]) => ({
  data: { rows, reasons: [{ value: 'time_unavailable', label: 'Time no longer available' }, { value: 'other', label: 'Other' }] },
});

function feed(extra: Record<string, unknown> = {}, events: unknown[] | null = null) {
  return { data: {
    events: events ?? [
      { id: 'a1', title: 'Ali Haddad', start: '2026-06-10T09:00:00', end: '2026-06-10T09:45:00', extendedProps: { appointment_id: 'a1', detail: detail() } },
    ],
    now: '2026-06-10T08:00:00',
    stats: { today: 3, remaining_week: 7, missed_week: 1 },
    booking_enabled: true,
    locations: [{ id: 'L1', name: 'Hamra clinic' }],
    default_location_id: 'L1',
    requires_clinic_location: true,
    durations: { '30': '30 min', '45': '45 min' },
    types: { followup: 'Follow-up', assessment: 'Assessment' },
    ...extra,
  } };
}

async function open(extra: Record<string, unknown> = {}, path = URL, events: unknown[] | null = null) {
  const page = await renderPage(<AppointmentsPage />, {
    path,
    routes: {
      [FEED]: feed(extra, events),
      'POST /physio/calendar/view': { data: { saved: true } },
      'GET /physio/booking-requests': requestSheet([]),
      'GET /physio/calendar/patients': { data: { results: [] } },
      'GET /physio/calendar/appointments/:id/context': { data: { last_session: null, day_sessions: [], day_paid: false, day_paid_total_label: null } },
    },
  });
  await waitFor(() => calendarEvent(page.root), 'the calendar event');
  return page;
}

/** The Patient field is a search: type a name, then keep it as a walk-in (the last option). */
async function bookWalkIn(root: HTMLElement, dialog: HTMLElement | null, name: string) {
  // A combobox button: the Patient label points at it by id.
  await press(dialog?.querySelector('#new-patient'));
  await typeInto(await waitFor(() => byRole(root, 'combobox', 'Name or phone…'), 'the patient search box'), name);
  await press(await waitFor(() => byRole(root, 'option', new RegExp(`Use .${name}. as walk-in patient`)), 'the walk-in option'));
}

/** The page opens on the month (d8dbf3497); pressing Week keeps these tests independent of that default. */
async function openWeek(extra: Record<string, unknown> = {}) {
  const page = await open(extra);
  await press(byRole(page.root, 'radio', 'Week'));
  await waitFor(() => page.root.querySelector('[title="Jun 7 – Jun 13, 2026"]'), 'the week label');
  await waitFor(() => calendarEvent(page.root), 'the calendar event');
  return page;
}

describe('physio appointments: calendar feed', () => {
  it('loads the visible range with the active filters', async () => {
    const page = await open();

    const request = page.api.last(FEED);
    expect(request?.params).toMatchObject({ status: 'all', location: 'all', source: 'all', patient: '', guest: '' });
    // The page opens on the month that contains `?date=` (d8dbf3497 made month the default): the June 2026
    // grid runs Sun 31 May → Sat 11 Jul.
    expect(String(request?.params?.start)).toContain('2026-05-31');
    expect(String(request?.params?.end) >= '2026-07-11').toBe(true);
    expect(hasText(page.root, 'Ali Haddad')).toBe(true);
  });

  it('asks for the visible range once, not again on every render', async () => {
    const page = await open();
    await flush(20);

    // An inline event source made FullCalendar refetch after each answer: events never settled, and the burst hit the rate limit.
    expect(page.api.calls(FEED)).toHaveLength(1);
    expect(page.root.querySelectorAll(CALENDAR_EVENT_SELECTOR)).toHaveLength(1);
  });

  it('tells the server which view was chosen, and moves the calendar to it', async () => {
    const page = await openWeek();

    expect(byRole(page.root, 'radio', 'Week')?.getAttribute('aria-checked')).toBe('true');

    await press(byRole(page.root, 'radio', 'Day'));

    expect(page.api.last('POST /physio/calendar/view')?.data).toEqual({ view: 'day' });
    expect(byRole(page.root, 'radio', 'Day')?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(page.root, 'radio', 'Week')?.getAttribute('aria-checked')).toBe('false');
  });

  it('explains the calendar in a legend panel', async () => {
    const page = await open();

    await press(byRole(page.root, 'button', 'View legends'));

    const panel = await waitFor(() => page.root.ownerDocument.getElementById('appointments-legend-panel'), 'the legend');
    expect(hasText(panel as HTMLElement, 'Completed')).toBe(true);
    expect(hasText(panel as HTMLElement, 'Clinic')).toBe(true);
  });

  it('titles the page for the browser tab', async () => {
    const page = await open();

    expect(page.meta().title).toBe('Appointments');
  });

  it('keeps its filters in a panel the More filters button opens', async () => {
    const page = await open();

    expect(byLabel(page.root, 'Filter by status')).toBeNull();
    await press(byRole(page.root, 'button', /^(Filters|More filters)/));
    expect(byLabel(page.root, 'Filter by status')).not.toBeNull();
    expect(byLabel(page.root, 'Filter by location')).not.toBeNull();
    // Source is only offered when online booking is on.
    expect(byLabel(page.root, 'Source')).not.toBeNull();
  });

  it('applies a status filter to the next feed request', async () => {
    const page = await open();
    await press(byRole(page.root, 'button', /^(Filters|More filters)/));

    await choose(byLabel(page.root, 'Filter by status'), 'missed');
    await flush();

    await waitFor(() => page.api.calls(FEED).some((request) => request.params?.status === 'missed'), 'a feed request with status=missed');
  });
});

describe('physio appointments: redesigned toolbar', () => {
  it('shows one Clear button only while a filter is set, and counts the filters on the button', async () => {
    const page = await open();

    expect(byRole(page.root, 'button', 'Clear')).toBeNull();
    await press(byRole(page.root, 'button', /^More filters/));
    await choose(byLabel(page.root, 'Filter by status'), 'missed');
    await waitFor(() => byRole(page.root, 'button', /^More filters \(1\)/), 'the filter count');
    await press(await waitFor(() => byRole(page.root, 'button', 'Clear'), 'the Clear button'));
    await waitFor(() => page.api.last(FEED)?.params?.status === 'all', 'the unfiltered request');
    expect(byRole(page.root, 'button', 'Clear')).toBeNull();
  });
});

describe('physio appointments: header and toolbar', () => {
  it('titles the page and shows the counts from the feed', async () => {
    const page = await open();

    expect(byRole(page.root, 'heading', 'Appointments')?.tagName).toBe('H1');
    const strip = byRole(page.root, 'group', 'Appointment summary') as HTMLElement;
    expect(strip).not.toBeNull();
    expect(strip.querySelector('[title="Today"]')?.textContent).toContain('3');
    // "this week" is in the tooltip and the accessible name, not in the short desktop label.
    expect(strip.querySelector('[title="Remaining this week"]')?.textContent).toContain('Remaining this week:');
    expect(strip.querySelector('[title="Remaining this week"]')?.textContent).toContain('7');
    expect(strip.querySelector('[title="Missed this week"]')?.textContent).toContain('1');
  });

  it('opens the new appointment form from Add Appointment, on the day the calendar shows', async () => {
    const page = await open();

    await press(byRole(page.root, 'button', 'Add Appointment'));

    const dialog = await waitFor(() => byRole(page.root, 'dialog', /New appointment/), 'the booking form');
    page.api.on('POST /physio/calendar/appointments', { data: { saved: true } });
    await bookWalkIn(page.root, dialog, 'Walk-in Wael');
    await press(byRole(dialog, 'button', 'Save appointment'));

    await waitFor(() => page.api.last('POST /physio/calendar/appointments'));
    expect(page.api.last('POST /physio/calendar/appointments')?.data).toMatchObject({ newDate: '2026-06-10', newTimeHour: '9', newTimeMinute: '00', newTimePeriod: 'AM' });
  });

  it('labels the visible period, with the full form as a tooltip', async () => {
    const page = await openWeek();

    await waitFor(() => page.root.querySelector('[title="Jun 7 – Jun 13, 2026"]'), 'the week label');
    expect(hasText(page.root, 'Jun 7 – Jun 13')).toBe(true);

    await press(byRole(page.root, 'radio', 'Month'));
    await waitFor(() => page.root.querySelector('[title="June 2026"]'), 'the month label');
    expect(hasText(page.root, 'Jun 2026')).toBe(true);

    await press(byRole(page.root, 'radio', 'Day'));
    await waitFor(() => page.root.querySelector('[title="Wed, Jun 10, 2026"]'), 'the day label');
  });

  it('moves with Previous and Next, and Today jumps back without changing the view', async () => {
    const page = await openWeek();

    await press(byRole(page.root, 'button', 'Next'));
    await waitFor(() => page.root.querySelector('[title="Jun 14 – Jun 20, 2026"]'), 'the next week');

    // Today is the real clock's week here (the test feed's `now` is only a hint), so assert the move away and the same view.
    await press(byRole(page.root, 'button', 'Today'));
    await waitFor(() => page.root.querySelector('[title="Jun 14 – Jun 20, 2026"]') === null, 'the jump to today');
    expect(byRole(page.root, 'radio', 'Week')?.getAttribute('aria-checked')).toBe('true');
  });

  it('keeps the patient search behind an icon until it is opened', async () => {
    const page = await open();

    expect(page.root.querySelector('[role="combobox"]')).toBeNull();
    await press(byRole(page.root, 'button', 'Search patients'));
    // The list opens with the field, and a modal list hides the field from the accessibility tree, so look in the DOM.
    expect(await waitFor(() => page.root.querySelector('[role="combobox"]'), 'the search field')).not.toBeNull();
  });
});

describe('physio appointments: new appointment', () => {
  async function openForm() {
    // Deep-link the form open (`?book=`): calendar date-clicks need pointer geometry jsdom does not have.
    const page = await open({}, `${URL}&book=2026-06-10`);
    const dialog = await waitFor(() => byRole(page.root, 'dialog', /New appointment/), 'the booking form');
    return { page, dialog };
  }

  it('posts the whole form with the page defaults', async () => {
    const { page, dialog } = await openForm();
    page.api.on('POST /physio/calendar/appointments', { data: { saved: true } });

    await bookWalkIn(page.root, dialog, 'Walk-in Wael');
    await typeInto(byLabel(dialog, 'Notes'), 'First visit');
    await press(byRole(dialog, 'button', 'Save appointment'));

    await waitFor(() => page.api.last('POST /physio/calendar/appointments'));
    expect(page.api.last('POST /physio/calendar/appointments')?.data).toMatchObject({
      newPatient: 'Walk-in Wael',
      selectedPatientId: '',
      newTimeHour: '9',
      newTimeMinute: '00',
      newTimePeriod: 'AM',
      newDuration: '45',
      newType: 'followup',
      newLocationType: 'clinic',
      newTherapistLocationId: 'L1',
      newNotes: 'First visit',
      confirm_capacity: false,
    });
    await waitFor(() => byRole(page.root, 'dialog') === null, 'the modal to close');
  });

  it('shows which time period, location and type are selected, and sends the changed choices', async () => {
    const { page, dialog } = await openForm();
    page.api.on('POST /physio/calendar/appointments', { saved: true });

    expect(byRole(dialog, 'radio', 'AM')?.getAttribute('aria-checked')).toBe('true');
    expect((byLabel(dialog, /^Location\b/) as HTMLSelectElement).value).toBe('clinic');
    expect((byLabel(dialog, /^Appointment type/) as HTMLSelectElement).value).toBe('followup');

    await press(byRole(dialog, 'radio', 'PM'));
    await choose(byLabel(dialog, /^Location\b/), 'private');
    await choose(byLabel(dialog, /^Appointment type/), 'assessment');
    expect(byRole(dialog, 'radio', 'PM')?.getAttribute('aria-checked')).toBe('true');
    expect((byLabel(dialog, /^Location\b/) as HTMLSelectElement).value).toBe('private');
    expect((byLabel(dialog, /^Appointment type/) as HTMLSelectElement).value).toBe('assessment');

    await bookWalkIn(page.root, dialog, 'Walk-in Wael');
    await press(byRole(dialog, 'button', 'Save appointment'));
    await waitFor(() => page.api.last('POST /physio/calendar/appointments'));
    // Choosing Private drops the clinic location that was preselected.
    expect(page.api.last('POST /physio/calendar/appointments')?.data).toMatchObject({
      newTimePeriod: 'PM',
      newLocationType: 'private',
      newTherapistLocationId: '',
      newType: 'assessment',
    });
  });

  it('keeps the modal open and shows the server message when the save fails', async () => {
    const { page, dialog } = await openForm();
    page.api.on('POST /physio/calendar/appointments', invalid({ newPatient: ['Choose a patient.'] }, 'Choose a patient.'));

    await press(byRole(dialog, 'button', 'Save appointment'));

    await waitFor(() => hasText(page.root, 'Choose a patient.'));
    expect(byRole(page.root, 'dialog')).not.toBeNull();
  });

  it('asks before saving over the clinic capacity, then repeats the request as confirmed', async () => {
    const { page, dialog } = await openForm();
    page.api.on('POST /physio/calendar/appointments', (request: RecordedRequest) => ((request.data as { confirm_capacity?: boolean }).confirm_capacity
      ? { data: { saved: true } }
      : invalid({ confirm_capacity: ['This time is over the clinic booking capacity.'] })));

    await bookWalkIn(page.root, dialog, 'Walk-in Wael');
    await press(byRole(dialog, 'button', 'Save appointment'));
    const ask = await waitFor(() => allByRole(page.root, 'alertdialog')[0] ?? null, 'the capacity confirmation');
    expect(hasText(ask, 'This time is over the clinic booking capacity.')).toBe(true);

    await press(byRole(ask, 'button', 'Confirm'));
    await waitFor(() => page.api.calls('POST /physio/calendar/appointments').length === 2, 'the confirmed request');
    expect(page.api.last('POST /physio/calendar/appointments')?.data).toMatchObject({ confirm_capacity: true, newPatient: 'Walk-in Wael' });
    await waitFor(() => byRole(page.root, 'dialog') === null, 'the booking modal to close');
  });
});

describe('physio appointments: one appointment', () => {
  async function openDetail() {
    const page = await open();
    await press(calendarEvent(page.root));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'), 'the appointment dialog');
    return { page, dialog };
  }

  it('opens the details of the appointment that was clicked', async () => {
    const { dialog } = await openDetail();

    expect(hasText(dialog, 'Ali Haddad')).toBe(true);
    expect(hasText(dialog, 'Follow-up')).toBe(true);
    expect(hasText(dialog, 'Clinic')).toBe(true);
  });

  it('offers every status except the current one, and only reverting when allowed', async () => {
    const { dialog } = await openDetail();

    expect(byRole(dialog, 'button', '✓ Complete')).not.toBeNull();
    expect(byRole(dialog, 'button', 'Missed')).not.toBeNull();
    expect(byRole(dialog, 'button', 'Cancel')).not.toBeNull();
    expect(byRole(dialog, 'button', 'Scheduled')).toBeNull();
  });

  it('sets the status with the appointment id, then closes and reloads the feed', async () => {
    const { page, dialog } = await openDetail();
    page.api.on('POST /physio/calendar/appointments/:id/status', { data: { saved: true } });
    const before = page.api.calls(FEED).length;

    await press(byRole(dialog, 'button', '✓ Complete'));

    await waitFor(() => page.api.last('POST /physio/calendar/appointments/:id/status'));
    expect(page.api.last('POST /physio/calendar/appointments/:id/status')?.url).toBe('/physio/calendar/appointments/a1/status');
    expect(page.api.last('POST /physio/calendar/appointments/:id/status')?.data).toEqual({ status: 'completed' });
    await waitFor(() => page.api.calls(FEED).length > before, 'a feed reload');
    await waitFor(() => byRole(page.root, 'dialog') === null, 'the dialog to close');
  });

  it('edits the appointment from its actions menu: the form opens filled and saves with PUT', async () => {
    const { page, dialog } = await openDetail();
    page.api.on('PUT /physio/calendar/appointments/:id', { data: { saved: true } });

    await key(byRole(dialog, 'button', 'Appointment actions'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Edit'), 'the actions menu'));
    const form = await waitFor(() => byRole(page.root, 'dialog', /Edit appointment/), 'the edit form');

    expect((byLabel(form, 'Notes') as HTMLTextAreaElement).value).toBe('');
    await typeInto(byLabel(form, 'Notes'), 'Bring scans');
    await press(byRole(form, 'radio', 'PM'));
    await press(byRole(form, 'button', 'Save appointment'));

    await waitFor(() => page.api.last('PUT /physio/calendar/appointments/:id'));
    expect(page.api.last('PUT /physio/calendar/appointments/:id')?.url).toBe('/physio/calendar/appointments/a1');
    expect(page.api.last('PUT /physio/calendar/appointments/:id')?.data).toMatchObject({
      newDate: '2026-06-10',
      newTimeHour: '9',
      newTimeMinute: '00',
      newTimePeriod: 'PM',
      newDuration: '45',
      newType: 'followup',
      newLocationType: 'clinic',
      newTherapistLocationId: 'L1',
      newNotes: 'Bring scans',
      selectedPatientId: 'p1',
      newPatient: 'Ali Haddad',
      confirm_capacity: false,
    });
    expect(page.api.last('PUT /physio/calendar/appointments/:id')?.data).not.toHaveProperty('id');
    await waitFor(() => byRole(page.root, 'dialog') === null, 'the edit form to close');
  });

  it('leaves only the notes open when editing a cancelled appointment', async () => {
    const page = await open({}, URL, [
      { id: 'a1', title: 'Ali Haddad', start: '2026-06-10T09:00:00', end: '2026-06-10T09:45:00', extendedProps: { appointment_id: 'a1', detail: detail({ statusValue: 'cancelled', statusLabel: 'Cancelled', displayStatusValue: 'cancelled' }) } },
    ]);
    await press(calendarEvent(page.root));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'), 'the appointment dialog');

    await key(byRole(dialog, 'button', 'Appointment actions'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Edit'), 'the actions menu'));
    const form = await waitFor(() => byRole(page.root, 'dialog', /Edit appointment/), 'the edit form');

    expect(hasText(form, 'only its notes can change')).toBe(true);
    expect((byLabel(form, /^Appointment type/) as HTMLSelectElement).disabled).toBe(true);
    expect((byLabel(form, 'Notes') as HTMLTextAreaElement).disabled).toBe(false);
  });

  it('deletes only after a confirmation', async () => {
    const { page, dialog } = await openDetail();
    page.api.on('DELETE /physio/calendar/appointments/:id', { data: { deleted: true } });

    await key(byRole(dialog, 'button', 'Appointment actions'), 'Enter');
    await press(await waitFor(() => byRole(page.root, 'menuitem', 'Delete'), 'the actions menu'));
    expect(page.api.calls('DELETE /physio/calendar/appointments/:id')).toHaveLength(0);

    const ask = await waitFor(() => allByRole(page.root, 'alertdialog')[0] ?? null, 'the delete confirmation');
    await press(byRole(ask, 'button', 'Delete'));
    await waitFor(() => page.api.last('DELETE /physio/calendar/appointments/:id'));
    expect(page.api.last('DELETE /physio/calendar/appointments/:id')?.url).toBe('/physio/calendar/appointments/a1');
  });
});

describe('physio appointments: booking requests', () => {
  const row = (extra: Record<string, unknown> = {}) => ({
    id: 'r1',
    name: 'Rima Khoury',
    typeLabel: 'Follow-up',
    dateLabel: 'Fri, 12 Jun',
    timeLabel: '10:00 AM',
    durationLabel: '45 min',
    locationName: 'Hamra clinic',
    phone: '+961 70 000 000',
    conflictText: null,
    strikes: 2,
    strikesLabel: '2',
    canAccept: true,
    needsChoice: false,
    timeLeft: '23h left',
    accept: { lead: 'Rima Khoury', choices: [], name: 'Rima Khoury' },
    ...extra,
  });

  async function drawer(rows: unknown[]) {
    const page = await renderPage(<AppointmentsPage />, {
      path: `${URL}&booking_requests=1`,
      routes: {
        [FEED]: feed(),
        'GET /physio/booking-requests': requestSheet(rows),
      },
    });
    const panel = await waitFor(() => byRole(page.root, 'dialog', 'Booking requests'), 'the requests drawer');
    return { page, panel };
  }

  it('opens from the URL and lists the waiting requests', async () => {
    const { page, panel } = await drawer([row()]);

    await waitFor(() => hasText(panel, 'Rima Khoury'));
    expect(page.api.calls('GET /physio/booking-requests')).toHaveLength(1);
  });

  it('accepts a request with its id and an empty choice when none is needed', async () => {
    const { page, panel } = await drawer([row()]);
    page.api.on('POST /physio/booking-requests/:id/accept', { data: { result: 'accepted', message: 'Accepted.' } });

    await press(await waitFor(() => byRole(panel, 'button', 'Accept')));

    await waitFor(() => page.api.last('POST /physio/booking-requests/:id/accept'));
    expect(page.api.last('POST /physio/booking-requests/:id/accept')?.url).toBe('/physio/booking-requests/r1/accept');
    expect(page.api.last('POST /physio/booking-requests/:id/accept')?.data).toEqual({ choice: '', full_name: 'Rima Khoury' });
  });

  it('rejects with the reason the therapist picked', async () => {
    const { page, panel } = await drawer([row()]);
    page.api.on('POST /physio/booking-requests/reject', { data: { rejected: 1, skipped: 0, expired: 0 } });

    await press(await waitFor(() => byRole(panel, 'button', 'Reject')));
    const ask = await waitFor(() => allByRole(page.root, 'alertdialog')[0] ?? null, 'the reject confirmation');
    await choose(byLabel(ask, 'Reason'), 'other');
    await typeInto(byRole(ask, 'textbox'), 'Fully booked');
    await press(byRole(ask, 'button', 'Reject'));

    await waitFor(() => page.api.last('POST /physio/booking-requests/reject'));
    expect(page.api.last('POST /physio/booking-requests/reject')?.data).toEqual({ ids: ['r1'], reason: 'other', text: 'Fully booked' });
  });

  it('offers a no-show reset only for a request with strikes', async () => {
    const { page, panel } = await drawer([row({ id: 'r1', strikes: 2 }), row({ id: 'r2', name: 'Zed Aoun', strikes: 0, strikesLabel: '0' })]);
    page.api.on('POST /physio/booking-requests/:id/reset-strikes', { removed: 2, message: 'Reset.' });

    await waitFor(() => hasText(panel, 'Zed Aoun'));
    const resets = allByRole(panel, 'button', 'Reset no-shows');
    expect(resets).toHaveLength(1);

    await press(resets[0]);
    await waitFor(() => page.api.last('POST /physio/booking-requests/:id/reset-strikes'));
    expect(page.api.last('POST /physio/booking-requests/:id/reset-strikes')?.url).toBe('/physio/booking-requests/r1/reset-strikes');
  });

  it('opens the drawer from the toolbar button, which counts what is waiting', async () => {
    const page = await renderPage(<AppointmentsPage />, {
      path: URL,
      routes: { [FEED]: feed(), 'GET /physio/booking-requests': requestSheet([row()]) },
    });
    const button = await waitFor(() => byRole(page.root, 'button', 'Booking requests, 1 waiting'), 'the requests button');
    await press(button);
    await waitFor(() => byRole(page.root, 'dialog', 'Booking requests'), 'the requests drawer');
  });
});

describe('physio appointments: small-screen agendas', () => {
  const BELOW_LG = '(max-width: 1023px)';
  const PHONE = '(max-width: 767px)';
  const events = [
    { id: 'a1', title: 'Ali Haddad', start: '2026-06-10T09:00:00', end: '2026-06-10T09:45:00', extendedProps: { appointment_id: 'a1', detail: detail() } },
    { id: 'a2', title: 'Omar Fares', start: '2026-06-11T14:30:00', end: '2026-06-11T15:00:00', extendedProps: { appointment_id: 'a2', detail: detail({ id: 'a2', patientName: 'Omar Fares', date: '2026-06-11' }) } },
  ];
  let restore = () => {};
  afterEach(() => restore());

  it('opens the week as a per-day agenda below 1024, with a day section for every day of the week', async () => {
    restore = mockMedia([BELOW_LG], 800);
    const page = await openWeek({ events });

    const sections = allByRole(page.root, 'region');
    expect(sections.map((section) => nameOf(section)).filter((name) => /^(Sun|Mon|Tue|Wed|Thu|Fri|Sat), Jun/.test(name))).toHaveLength(7);
    expect(hasText(page.root, 'Appointments grouped by day. Tap an appointment for details.')).toBe(true);
    expect([...page.root.querySelectorAll('p')].filter((node) => node.textContent === 'No appointments')).toHaveLength(5);
    expect(page.root.querySelector('#appointments-calendar')?.hasAttribute('hidden')).toBe(true);
  });

  it('opens the same detail as the calendar chip from an agenda row', async () => {
    restore = mockMedia([BELOW_LG], 800);
    const page = await openWeek({ events });

    await press(byRole(page.root, 'button', '9:00 AM, Ali Haddad, Follow-up, Scheduled'));

    const dialog = await waitFor(() => byRole(page.root, 'dialog'), 'the detail modal');
    expect(hasText(dialog, 'Ali Haddad')).toBe(true);
  });

  it('switches to the week grid and back to the agenda', async () => {
    restore = mockMedia([BELOW_LG], 800);
    const page = await openWeek({ events });

    await press(byRole(page.root, 'radio', 'Week grid'));
    expect(page.root.querySelector('#appointments-calendar')?.hasAttribute('hidden')).toBe(false);
    expect(byRole(page.root, 'button', '9:00 AM, Ali Haddad, Follow-up, Scheduled')).toBeNull();

    await press(byRole(page.root, 'radio', 'Agenda'));
    expect(page.root.querySelector('#appointments-calendar')?.hasAttribute('hidden')).toBe(true);
    expect(byRole(page.root, 'button', '9:00 AM, Ali Haddad, Follow-up, Scheduled')).not.toBeNull();
  });

  it('keeps the grid without a switch from 1024', async () => {
    restore = mockMedia([], 1280);
    const page = await open({ events });

    expect(byRole(page.root, 'radio', 'Week grid')).toBeNull();
    expect(page.root.querySelector('#appointments-calendar')?.hasAttribute('hidden')).toBe(false);
  });

  it('shows count buttons in the phone month, lists the chosen day and opens a row', async () => {
    restore = mockMedia([BELOW_LG, PHONE], 390);
    const page = await open({ events });
    await press(byRole(page.root, 'radio', 'Month'));

    const day = await waitFor(() => byRole(page.root, 'button', /^Thu, Jun 11, 1 appointment$/), 'the 11 June count button');
    // Today (10 June) is chosen by default.
    expect(byRole(page.root, 'button', /^Wed, Jun 10/)?.getAttribute('aria-pressed')).toBe('true');
    expect(byRole(page.root, 'button', '9:00 AM, Ali Haddad, Follow-up, Scheduled')).not.toBeNull();

    await press(day);
    expect(day.getAttribute('aria-pressed')).toBe('true');
    expect(byRole(page.root, 'dialog')).toBeNull();
    await press(byRole(page.root, 'button', '2:30 PM, Omar Fares, Follow-up, Scheduled'));
    expect(await waitFor(() => byRole(page.root, 'dialog'), 'the detail modal')).not.toBeNull();
  });

  it('books for the chosen day from the phone month', async () => {
    restore = mockMedia([BELOW_LG, PHONE], 390);
    const page = await open({ events });
    await press(byRole(page.root, 'radio', 'Month'));
    await press(await waitFor(() => byRole(page.root, 'button', /^Thu, Jun 11/), 'the 11 June count button'));

    await press(byRole(byRole(page.root, 'region', 'Appointments on the selected day') as HTMLElement, 'button', 'Add Appointment'));

    const dialog = await waitFor(() => byRole(page.root, 'dialog', 'New appointment'), 'the booking form');
    page.api.on('POST /physio/calendar/appointments', { saved: true });
    await bookWalkIn(page.root, dialog, 'Walk-in Wael');
    await press(byRole(dialog, 'button', 'Save appointment'));
    await waitFor(() => page.api.last('POST /physio/calendar/appointments'));
    expect(page.api.last('POST /physio/calendar/appointments')?.data).toMatchObject({ newDate: '2026-06-11' });
  });
});
