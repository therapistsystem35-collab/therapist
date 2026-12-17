// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { bodyOf, reply, type Handler, type RecordedRequest } from '@/test/api';
import { byLabel, byRole, choose, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { BookingCopy, BookingOptions, BookingRow, BookingTherapistOption } from '../../lib/api/patient/booking';
import { BookAppointmentPage } from './BookAppointmentPage';

const BOOKING = '/patient/booking';

const copy: BookingCopy = {
  title: 'Book appointment',
  home: 'Home',
  back: 'Back to your treatment',
  noneTitle: 'No therapist takes bookings yet',
  noneLead: 'Ask your therapist to turn on online booking.',
  heading: 'Choose a time',
  therapist: 'Therapist',
  with: 'With :name',
  who: 'Who is the appointment for?',
  fileNumber: 'File number',
  location: 'Location',
  at: 'At :name',
  day: 'Day',
  noDays: 'No open days right now.',
  pickDay: 'Pick a day',
  lengthZone: ':minutes minutes · :zone',
  consent: 'I agree to the cancellation policy',
  confirm: 'Request this time',
  bookingsTitle: 'Your bookings',
  forName: 'For :name',
  startsSoon: 'Starts soon',
  cancelRequest: 'Cancel request',
  cancelRequestConfirm: 'Cancel this request?',
  cancelAppointment: 'Cancel appointment',
  cancelAppointmentConfirm: 'Cancel this appointment?', savedTitle: 'Your appointment is booked', savedLink: 'Save this link', savedCopy: 'Copy link', savedCopied: 'Link copied', savedWhatsApp: 'Save to my WhatsApp', savedDone: 'Done',
};

const maya: BookingTherapistOption = { id: 't1', name: 'Dr. Maya Saab', patients: [{ id: 'p1', name: 'Rana', label: 'Rana Haddad', fileNo: 'F-102' }], locations: [{ id: 'loc1', name: 'Hamra Clinic' }] };
const omar: BookingTherapistOption = {
  id: 't2',
  name: 'Dr. Omar Khalil',
  patients: [{ id: 'p1', name: 'Rana', label: 'Rana Haddad (me)', fileNo: '' }, { id: 'p2', name: 'Karim', label: 'Karim Haddad (son)', fileNo: 'F-200' }],
  locations: [{ id: 'loc2', name: 'Achrafieh' }, { id: 'loc3', name: 'Jounieh' }],
};

const options = (therapists: BookingTherapistOption[]): { data: BookingOptions } => ({ data: { therapists, copy } });

const days = (request: RecordedRequest) => ({ data: { days: request.params?.locationId === 'none' ? [] : [{ date: '2026-11-09', label: 'Mon, Nov 9' }, { date: '2026-11-10', label: 'Tue, Nov 10' }] } });
const slots = { data: { zone: 'Asia/Beirut', duration: 45, slots: [{ start: '10:00', label: '10:00 AM' }, { start: '11:00', label: '11:00 AM' }] } };

const row = (id: string, extra: Partial<BookingRow> = {}): BookingRow => ({
  requestId: id,
  when: 'Mon, Nov 9 · 10:00 AM',
  forName: null,
  meta: 'Hamra Clinic',
  state: 'pending',
  statusText: 'Waiting for confirmation',
  insideCutoff: false,
  canCancelRequest: true,
  canCancelAppointment: false,
  canChange: false,
  changeLimitReached: false,
  change: null,
  ...extra,
});

const changeable = row('r3', {
  state: 'confirmed', statusText: 'Confirmed', canCancelRequest: false, canCancelAppointment: true, canChange: true,
  change: { therapistId: 't1', locationId: 'loc1', date: '2026-11-09', time: '10:00' },
});

const open = (routes: Record<string, Handler> = {}) =>
  renderPage(<BookAppointmentPage />, {
    path: '/patient-dashboard/book-appointment',
    panel: 'patient',
    routes: {
      [`GET ${BOOKING}/options`]: options([maya]),
      [`GET ${BOOKING}/days`]: days,
      [`GET ${BOOKING}/slots`]: slots,
      [`GET ${BOOKING}/mine`]: { data: { rows: [] } },
      ...routes,
    },
  });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => hasText(page.root, 'Choose a time'), 'the booking form');
  return page;
}

async function pickTime(root: HTMLElement) {
  await waitFor(() => byLabel(root, 'Day'), 'the days');
  await choose(byLabel(root, 'Day'), '2026-11-09');
  await press(await waitFor(() => byRole(root, 'radio', '10:00 AM'), 'the times'));
}

describe('patient BookAppointmentPage', () => {
  it('books a time with the one therapist and location, and shows the outcome', async () => {
    const page = await loaded({ [`POST ${BOOKING}`]: { data: { status: 'ok', message: 'Request sent. Dr. Maya will confirm soon.', clearTime: true, clearConsent: false } } });
    expect(page.meta().title).toBe('Book appointment');
    expect(hasText(page.root, 'With Dr. Maya Saab')).toBe(true);
    expect(hasText(page.root, 'At Hamra Clinic')).toBe(true);
    expect(hasText(page.root, 'File number F-102')).toBe(true);

    await pickTime(page.root);
    expect(page.api.last(`GET ${BOOKING}/slots`)?.params).toEqual({ therapistId: 't1', locationId: 'loc1', date: '2026-11-09' });
    expect(hasText(page.root, '45 minutes · Asia/Beirut')).toBe(true);
    await press(byRole(page.root, 'checkbox', 'I agree to the cancellation policy'));
    await press(byRole(page.root, 'button', 'Request this time'));

    await waitFor(() => hasText(page.root, 'Request sent. Dr. Maya will confirm soon.'));
    const body = bodyOf<Record<string, unknown>>(page.api.last(`POST ${BOOKING}`));
    expect(body).toMatchObject({ therapistId: 't1', locationId: 'loc1', patientId: 'p1', date: '2026-11-09', time: '10:00', consent: true });
    expect(body.idempotencyKey).toMatch(/^[0-9a-f-]{36}$/);
    expect(byRole(page.root, 'button', 'Request this time')).toBeNull();
  });

  it('keeps the chosen time but clears the consent when the server asks', async () => {
    const page = await loaded({ [`POST ${BOOKING}`]: { data: { status: 'warn', message: 'Please agree to the policy first.', clearTime: false, clearConsent: true } } });

    await pickTime(page.root);
    await press(byRole(page.root, 'checkbox', 'I agree to the cancellation policy'));
    await press(byRole(page.root, 'button', 'Request this time'));

    await waitFor(() => hasText(page.root, 'Please agree to the policy first.'));
    expect(byRole(page.root, 'radio', '10:00 AM')?.getAttribute('aria-checked')).toBe('false');
  });

  it('switches therapist, then picks who it is for and where', async () => {
    const page = await loaded({ [`GET ${BOOKING}/options`]: options([maya, omar]) });

    await choose(byLabel(page.root, 'Therapist'), 't2');
    await waitFor(() => byLabel(page.root, 'Who is the appointment for?'));
    expect(hasText(page.root, 'File number')).toBe(false);
    await choose(byLabel(page.root, 'Who is the appointment for?'), 'p2');
    expect(hasText(page.root, 'File number F-200')).toBe(true);
    await choose(byLabel(page.root, 'Location'), 'loc3');

    await waitFor(() => page.api.calls(`GET ${BOOKING}/days`).some((request) => request.params?.locationId === 'loc3'));
    expect(page.api.last(`GET ${BOOKING}/days`)?.params).toEqual({ therapistId: 't2', locationId: 'loc3' });
  });

  it('says when no therapist takes bookings, or no day is open', async () => {
    const none = await open({ [`GET ${BOOKING}/options`]: options([]) });
    await waitFor(() => hasText(none.root, 'No therapist takes bookings yet'));
    none.unmount();

    const closed = await loaded({ [`GET ${BOOKING}/options`]: options([{ ...maya, locations: [{ id: 'none', name: 'Closed clinic' }] }]) });
    await waitFor(() => hasText(closed.root, 'No open days right now.'));
  });

  it('lists the bookings and cancels a request or an appointment after confirming', async () => {
    const page = await loaded({
      [`GET ${BOOKING}/mine`]: { data: { rows: [row('r1'), row('r2', { state: 'confirmed', statusText: 'Confirmed', canCancelRequest: false, canCancelAppointment: true, forName: 'Karim', insideCutoff: true })] } },
      [`POST ${BOOKING}/requests/:id/cancel`]: { data: { title: 'Request cancelled', status: 'success' } },
      [`POST ${BOOKING}/requests/:id/cancel-appointment`]: { data: { title: 'Appointment cancelled', status: 'success' } },
    });
    await waitFor(() => hasText(page.root, 'Your bookings'));
    expect(hasText(page.root, 'For Karim · Hamra Clinic · Starts soon')).toBe(true);

    await press(byRole(page.root, 'button', 'Cancel request'));
    let dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Cancel this request?')).toBe(true);
    await press(byRole(dialog, 'button', 'Cancel request'));
    await waitFor(() => page.api.calls(`POST ${BOOKING}/requests/:id/cancel`).length === 1);
    expect(page.api.last(`POST ${BOOKING}/requests/:id/cancel`)?.url).toBe(`${BOOKING}/requests/r1/cancel`);

    await waitFor(() => !byRole(page.root, 'alertdialog'), 'the confirmation to close');
    await press(byRole(page.root, 'button', 'Cancel appointment'));
    dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    await press(byRole(dialog, 'button', 'Cancel appointment'));
    await waitFor(() => page.api.calls(`POST ${BOOKING}/requests/:id/cancel-appointment`).length === 1);
    expect(page.api.last(`POST ${BOOKING}/requests/:id/cancel-appointment`)?.url).toBe(`${BOOKING}/requests/r2/cancel-appointment`);
  });

  it('changes a confirmed appointment to a new day and time at the same place (Phase 3.2)', async () => {
    const page = await loaded({
      [`GET ${BOOKING}/mine`]: { data: { rows: [changeable, row('r4', { state: 'confirmed', statusText: 'Confirmed', canCancelRequest: false, canCancelAppointment: true, changeLimitReached: true })] } },
      [`POST ${BOOKING}/requests/:id/change`]: { data: { title: 'Your appointment time has changed. The clinic has been told.', status: 'success', retry: false } },
    });
    await waitFor(() => hasText(page.root, 'Your bookings'));
    expect(page.root.querySelectorAll('[data-change-time]')).toHaveLength(1);
    expect(hasText(page.root, 'To change this time again, please contact the clinic.')).toBe(true);

    await press(byRole(page.root, 'button', 'Change time'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'), 'the change dialog');
    expect(hasText(dialog, 'Now: Mon, Nov 9 · 10:00 AM')).toBe(true);
    await choose(await waitFor(() => byLabel(dialog, 'New day'), 'the days'), '2026-11-10');
    await press(await waitFor(() => byRole(dialog, 'radio', '11:00 AM'), 'the times'));
    expect(page.api.last(`GET ${BOOKING}/slots`)?.params).toEqual({ therapistId: 't1', locationId: 'loc1', date: '2026-11-10' });
    await press(byRole(dialog, 'button', 'Save the new time'));

    await waitFor(() => page.api.calls(`POST ${BOOKING}/requests/:id/change`).length === 1);
    const call = page.api.last(`POST ${BOOKING}/requests/:id/change`);
    expect(call?.url).toBe(`${BOOKING}/requests/r3/change`);
    expect(bodyOf(call)).toEqual({ locationId: 'loc1', date: '2026-11-10', time: '11:00' });
    await waitFor(() => !byRole(page.root, 'dialog'), 'the dialog to close');
  });

  it('keeps the dialog open and asks again when the new time was just taken', async () => {
    const page = await loaded({
      [`GET ${BOOKING}/mine`]: { data: { rows: [changeable] } },
      [`POST ${BOOKING}/requests/:id/change`]: { data: { title: 'That time was just taken. Your appointment is unchanged. Pick another time.', status: 'warning', retry: true } },
    });
    await press(await waitFor(() => byRole(page.root, 'button', 'Change time')));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    await choose(await waitFor(() => byLabel(dialog, 'New day')), '2026-11-09');
    await press(await waitFor(() => byRole(dialog, 'radio', '11:00 AM')));
    await press(byRole(dialog, 'button', 'Save the new time'));

    await waitFor(() => hasText(dialog, 'That time was just taken. Your appointment is unchanged. Pick another time.'));
    expect(byRole(page.root, 'dialog')).not.toBeNull();
    expect(byRole(dialog, 'radio', '11:00 AM')?.getAttribute('aria-checked')).toBe('false');
  });

  it('offers Change time in Arabic', async () => {
    const page = await renderPage(<BookAppointmentPage />, {
      path: '/patient-dashboard/book-appointment',
      panel: 'patient',
      locale: 'ar',
      routes: {
        [`GET ${BOOKING}/options`]: options([maya]),
        [`GET ${BOOKING}/days`]: days,
        [`GET ${BOOKING}/slots`]: slots,
        [`GET ${BOOKING}/mine`]: { data: { rows: [changeable, row('r4', { changeLimitReached: true })] } },
      },
    });
    await press(await waitFor(() => byRole(page.root, 'button', 'تغيير الموعد'), 'the Arabic button'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    expect(hasText(dialog, 'تغيير موعدك')).toBe(true);
    expect(byRole(dialog, 'button', 'حفظ الموعد الجديد')).not.toBeNull();
    expect(hasText(page.root, 'لتغيير هذا الموعد مرة أخرى، يرجى التواصل مع العيادة.')).toBe(true);
  });

  it('shows a retryable error when the options fail', async () => {
    const page = await open({ [`GET ${BOOKING}/options`]: reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on(`GET ${BOOKING}/options`, options([maya]));
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, 'Choose a time'));
  });
});
