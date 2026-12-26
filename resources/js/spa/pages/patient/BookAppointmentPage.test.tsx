// @vitest-environment jsdom
import { act } from 'react';
import { describe, expect, it } from 'vitest';
import { bodyOf, reply, type Handler, type RecordedRequest } from '@/test/api';
import { byLabel, byRole, choose, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { BookingCopy, BookingOptions, BookingRow, BookingTherapistOption } from '../../lib/api/patient/booking';
import { BookAppointmentPage, OnlineBookingPage, VisitsPage } from './BookAppointmentPage';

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

const maya: BookingTherapistOption = { id: 't1', key: 'k-t1', cutoffHours: 24, name: 'Dr. Maya Saab', patients: [{ id: 'p1', key: 'k-p1', personKey: 'k-u1', name: 'Rana', label: 'Rana Haddad', fileNo: 'F-102' }], locations: [{ id: 'loc1', key: 'k-loc1', name: 'Hamra Clinic' }] };
const omar: BookingTherapistOption = {
  id: 't2',
  key: 'k-t2',
  cutoffHours: 24,
  name: 'Dr. Omar Khalil',
  patients: [{ id: 'p1', key: 'k-p1', personKey: 'k-u1', name: 'Rana', label: 'Rana Haddad (me)', fileNo: '' }, { id: 'p2', key: 'k-p2', personKey: 'k-u2', name: 'Karim', label: 'Karim Haddad (son)', fileNo: 'F-200' }],
  locations: [{ id: 'loc2', key: 'k-loc2', name: 'Achrafieh' }, { id: 'loc3', key: 'k-loc3', name: 'Jounieh' }],
};

const options = (therapists: BookingTherapistOption[]): { data: BookingOptions } => ({ data: { therapists, copy } });

const days = (request: RecordedRequest) => ({ data: { days: request.params?.locationId === 'none' ? [] : [{ date: '2026-11-09', label: 'Mon, Nov 9' }, { date: '2026-11-10', label: 'Tue, Nov 10' }] } });
const slots = { data: { zone: 'Asia/Beirut', duration: 45, slots: [{ start: '10:00', label: '10:00 AM' }, { start: '11:00', label: '11:00 AM' }] } };

const row = (id: string, extra: Partial<BookingRow> = {}): BookingRow => ({
  personKey: null,
  patientName: null,
  therapistName: 'Dr. Maya Saab',
  location: 'Hamra Clinic',
  zone: 'Asia/Beirut',
  zoneLabel: null,
  cutoffHours: 24,
  duration: 45,
  start: null,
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
  it('keeps the chosen clinic when going back and clears the previous day and time when switching clinics', async () => {
    const { root, api } = await renderPage(<OnlineBookingPage />, {
      path: '/patient-dashboard/online-booking',
      panel: 'patient',
      routes: {
        [`GET ${BOOKING}/options`]: options([{ ...maya, locations: omar.locations }]),
        [`GET ${BOOKING}/days`]: days,
        [`GET ${BOOKING}/slots`]: slots,
      },
    });
    const clinic = await waitFor(() => byRole(root, 'radio', 'Jounieh'));
    expect(byRole(root, 'button', 'Continue')?.hasAttribute('disabled')).toBe(true);
    await press(clinic);
    await press(byRole(root, 'button', 'Continue'));
    await pickTime(root);
    await press(byRole(root, 'button', 'Back'));
    expect(byRole(root, 'radio', 'Jounieh')?.getAttribute('aria-checked')).toBe('true');
    await press(byRole(root, 'radio', 'Achrafieh'));
    await press(byRole(root, 'button', 'Continue'));
    const day = await waitFor(() => byLabel(root, 'Day'));
    expect((day as HTMLSelectElement).value).toBe('');
    expect(api.last(`GET ${BOOKING}/days`)?.params?.locationId).toBe('loc2');
    expect(byRole(root, 'radio', '10:00 AM')).toBeNull();
    expect(byRole(root, 'button', 'Review booking')?.hasAttribute('disabled')).toBe(true);
  });

  it('keeps a pending request distinct from a confirmed visit and lets the patient book again', async () => {
    const message = 'Request sent. The clinic will contact you to confirm.';
    const { root, api } = await renderPage(<OnlineBookingPage />, {
      path: '/patient-dashboard/online-booking',
      panel: 'patient',
      routes: {
        [`GET ${BOOKING}/options`]: options([maya]),
        [`GET ${BOOKING}/days`]: days,
        [`GET ${BOOKING}/slots`]: slots,
        [`POST ${BOOKING}`]: { data: { status: 'ok', message, clearTime: true, clearConsent: true } },
      },
    });
    await press(await waitFor(() => byRole(root, 'button', 'Continue')));
    await pickTime(root);
    await press(byRole(root, 'button', 'Review booking'));
    await press(byRole(root, 'checkbox', copy.consent));
    await press(byRole(root, 'button', copy.confirm));
    await waitFor(() => hasText(root, message));
    expect(byRole(root, 'alertdialog')).toBeNull();
    expect(byRole(root, 'button', 'Continue')).toBeNull();
    expect(byRole(root, 'link', 'View visits')?.getAttribute('href')).toBe('/patient-dashboard/visits');
    await press(byRole(root, 'button', 'Book another appointment'));
    expect(hasText(root, 'Step 1 of 3')).toBe(true);
    expect(hasText(root, message)).toBe(false);
    expect(api.calls(`POST ${BOOKING}`)).toHaveLength(1);
  });

  it('offers a picker for long clinic lists and shows the private link only in the confirmed booking dialog', async () => {
    const locations = Array.from({ length: 5 }, (_, i) => ({ id: 'loc' + i, key: 'clinic' + i, name: 'Clinic ' + i }));
    const saved = { when: 'Mon, Nov 9 · 10:00 AM', location: 'Clinic 4', url: 'https://example.test/manage/sample', whatsAppUrl: 'https://example.test/share' };
    const { root, api } = await renderPage(<OnlineBookingPage />, {
      path: '/patient-dashboard/online-booking',
      panel: 'patient',
      routes: {
        [`GET ${BOOKING}/options`]: options([{ ...maya, locations }]),
        [`GET ${BOOKING}/days`]: days,
        [`GET ${BOOKING}/slots`]: slots,
        [`POST ${BOOKING}`]: { data: { status: 'ok', message: 'Appointment confirmed.', saved, clearTime: true, clearConsent: true } },
      },
    });
    await choose(await waitFor(() => byLabel(root, 'Location')), 'clinic4');
    await press(byRole(root, 'button', 'Continue'));
    await pickTime(root);
    await press(byRole(root, 'button', 'Review booking'));
    await press(byRole(root, 'checkbox', copy.consent));
    await press(byRole(root, 'button', copy.confirm));
    const dialog = await waitFor(() => byRole(root, 'alertdialog'));
    expect(bodyOf(api.last(`POST ${BOOKING}`))).toMatchObject({ locationId: 'loc4' });
    expect(hasText(dialog, saved.when)).toBe(true);
    expect(dialog.querySelector<HTMLInputElement>('[data-saved-link]')?.value).toBe(saved.url);
    await press(byRole(dialog, 'button', copy.savedDone));
    await waitFor(() => !byRole(root, 'alertdialog'));
    expect(root.innerHTML).not.toContain(saved.url);
    expect(hasText(root, 'Appointment confirmed.')).toBe(true);
  });

  it('reviews a booking, renews the action tokens and recovers when a time is taken', async () => {
    let version = 1;
    const page = await renderPage(<OnlineBookingPage />, {
      path: '/patient-dashboard/online-booking', panel: 'patient',
      routes: {
        [`GET ${BOOKING}/options`]: () => options([{
          ...maya, key: 'therapist', id: 't'+version, cutoffHours: 12,
          patients: [{ ...maya.patients[0], id: 'p'+version, key: 'file' }],
          locations: [{ name: 'Hamra Clinic', key: 'clinic', id: 'loc'+version }],
        }]),
        [`GET ${BOOKING}/days`]: days,
        [`GET ${BOOKING}/slots`]: slots,
        [`POST ${BOOKING}`]: { data: {status:'warn', message:'This time was just taken.', clearTime:true, clearConsent:true} }
      }
    });
    await press(await waitFor(()=>byRole(page.root,'button','Continue')));
    await pickTime(page.root);
    await press(byRole(page.root,'button','Review booking'));
    expect(hasText(page.root,'Step 3 of 3')).toBe(true);
    expect(byRole(page.root,'heading','Review booking')).not.toBeNull();
    expect(page.root.querySelector('header [role=progressbar]')?.getAttribute('aria-valuenow')).toBe('3');
    const details=[...page.root.querySelectorAll('dl')].find((list)=>list.textContent?.startsWith('Patient'));
    expect(details?.textContent).toContain('PatientRana');
    expect(details?.textContent).toContain('TherapistDr. Maya Saab');
    expect(details?.textContent).toContain('LocationHamra Clinic');
    expect(hasText(page.root,'at least 12 hours')).toBe(true);
    expect(byRole(page.root,'button',copy.confirm)?.hasAttribute('disabled')).toBe(true);
    await press(byRole(page.root,'checkbox',copy.consent));
    version++;
    await act(async () => {await page.client.invalidateQueries()});
    await waitFor(()=>page.api.last(`GET ${BOOKING}/slots`)?.params?.therapistId==='t2');
    await press(await waitFor(()=>byRole(page.root,'button',copy.confirm)));
    await waitFor(()=>hasText(page.root,'This time was just taken.'));
    expect(hasText(page.root,'Step 2 of 3')).toBe(true);
    expect(bodyOf(page.api.last(`POST ${BOOKING}`))).toMatchObject({therapistId:'t2',patientId:'p2',locationId:'loc2',time:'10:00'});
    expect(page.api.calls(`POST ${BOOKING}`)).toHaveLength(1);
  });

  it('puts the nearest confirmed visit first and separates requests from read-only history', async () => {
    const page = await renderPage(<VisitsPage />, {
      path: '/patient-dashboard/visits',
      panel: 'patient',
      routes: {
        'GET /patient/home': { data: { people: [{ key: 'self', name: 'Rana', self: true, patientId: 'p1' }] } },
        [`GET ${BOOKING}/options`]: options([maya]),
        [`GET ${BOOKING}/mine`]: { data: { rows: [
          row('past', { state: 'completed', statusText: 'Completed', canCancelRequest: false }),
          row('request'),
          { ...changeable, requestId: 'later', start: 200, when: 'Wednesday' },
          { ...changeable, requestId: 'other', start: 50, personKey: 'child', when: 'Monday' },
          { ...changeable, start: 100, when: 'Tuesday', personKey: 'self', zone: 'Asia/Beirut', zoneLabel: 'Beirut time', duration: 45 },
        ] } },
      },
    });
    await waitFor(() => hasText(page.root, 'Tuesday'));
    expect(hasText(page.root, 'My profile')).toBe(false);
    expect(byRole(page.root, 'combobox', 'Switch profile')).toBeNull();
    const cards = page.root.querySelectorAll('article');
    expect(cards).toHaveLength(4);
    expect(cards[0].textContent).toContain('Tuesday');
    expect(cards[0].textContent).toContain('45 min · Beirut time');
    expect(cards[1].textContent).toContain('Wednesday');
    expect(cards[2].textContent).toContain('Waiting for confirmation');
    expect(cards[3].textContent).toContain('Completed');
    expect(cards[3].querySelector('summary,button')).toBeNull();
    expect(hasText(page.root, 'Booking requests')).toBe(true);
    expect(hasText(page.root, 'History')).toBe(true);
    expect(byRole(page.root, 'link', 'Online booking')?.getAttribute('href')).toBe('/patient-dashboard/online-booking');
  });

  it('keeps the booking link available when the selected profile has no visits', async () => {
    const page = await renderPage(<VisitsPage />, {
      path: '/patient-dashboard/visits',
      panel: 'patient',
      routes: {
        'GET /patient/home': { data: { people: [] } },
        [`GET ${BOOKING}/options`]: options([maya]),
        [`GET ${BOOKING}/mine`]: { data: { rows: [] } },
      },
    });
    await waitFor(() => hasText(page.root, 'No online bookings for this profile yet.'));
    expect(byRole(page.root, 'link', 'Online booking')).not.toBeNull();
    expect(page.root.querySelector('article')).toBeNull();
  });

  it('keeps existing visits available when no therapist takes new bookings and lets patients keep an appointment', async () => {
    const page = await renderPage(<VisitsPage />, {
      path:'/patient-dashboard/visits',panel:'patient',
      routes:{
        'GET /patient/home': {data:{people:[]}},
        [`GET ${BOOKING}/options`]: options([]),
        [`GET ${BOOKING}/mine`]: {data:{rows:[{...changeable,patientName:'Rana Haddad'}]}}
      }
    });
    await waitFor(()=>hasText(page.root,'Rana Haddad'));
    expect(byRole(page.root,'link','Online booking')).toBeNull();
    await press(page.root.querySelector('summary'));
    await press(byRole(page.root,'button',copy.cancelAppointment));
    const dialog = await waitFor(()=>byRole(page.root,'alertdialog'));
    expect(hasText(dialog,'Rana Haddad')).toBe(true);
    expect(hasText(dialog,'Cancel this appointment?')).toBe(true);
    expect(hasText(dialog,'The clinic will be notified')).toBe(true);
    expect(hasText(dialog,changeable.when!)).toBe(true);
    await press(byRole(dialog,'button','Keep appointment'));
    expect(byRole(page.root,'alertdialog')).toBeNull();
    expect(page.api.calls(`POST ${BOOKING}/requests/:id/cancel-appointment`)).toHaveLength(0);
  });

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

    await choose(byLabel(page.root, 'Therapist'), 'k-t2');
    await waitFor(() => byLabel(page.root, 'Who is the appointment for?'));
    expect(hasText(page.root, 'File number')).toBe(false);
    await choose(byLabel(page.root, 'Who is the appointment for?'), 'k-p2');
    expect(hasText(page.root, 'File number F-200')).toBe(true);
    await choose(byLabel(page.root, 'Location'), 'k-loc3');

    await waitFor(() => page.api.calls(`GET ${BOOKING}/days`).some((request) => request.params?.locationId === 'loc3'));
    expect(page.api.last(`GET ${BOOKING}/days`)?.params).toEqual({ therapistId: 't2', locationId: 'loc3' });
  });

  it('says when no therapist takes bookings, or no day is open', async () => {
    const none = await open({ [`GET ${BOOKING}/options`]: options([]) });
    await waitFor(() => hasText(none.root, 'No therapist takes bookings yet'));
    none.unmount();

    const closed = await loaded({ [`GET ${BOOKING}/options`]: options([{ ...maya, locations: [{ id: 'none', key: 'k-none', name: 'Closed clinic' }] }]) });
    await waitFor(() => hasText(closed.root, 'No open days right now.'));
  });

  it('lists the bookings and cancels a request or an appointment after confirming', async () => {
    const page = await loaded({
      [`GET ${BOOKING}/mine`]: { data: { rows: [row('r1'), row('r2', { state: 'confirmed', statusText: 'Confirmed', canCancelRequest: false, canCancelAppointment: true, forName: 'Karim', insideCutoff: true })] } },
      [`POST ${BOOKING}/requests/:id/cancel`]: { data: { title: 'Request cancelled', status: 'success' } },
      [`POST ${BOOKING}/requests/:id/cancel-appointment`]: { data: { title: 'Appointment cancelled', status: 'success' } },
    });
    await waitFor(() => hasText(page.root, 'Your bookings'));
    const appointment = byRole(page.root,'button','Cancel appointment')?.closest('article');
    expect(appointment?.textContent).toContain('Karim');
    expect(appointment?.textContent).toContain('Hamra Clinic');
    expect(appointment?.textContent).toContain('Starts soon');

    await press(byRole(page.root, 'button', 'Cancel request'));
    let dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Cancel this request?')).toBe(true);
    expect(hasText(dialog, 'The clinic will no longer be able to confirm this request.')).toBe(true);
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
