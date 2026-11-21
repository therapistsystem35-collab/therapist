// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, choose, hasText, key, press, submit, typeInto, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { BookingSettingsPayload } from '../../../lib/api/physio/settings';
import { BookingPanel } from './BookingTab';
import { bookingSettings, settingsPayload } from './testing';

const BOOKING = '/physio/settings/booking';
const SECTION = '/settings?section=booking';

const open = (payload: BookingSettingsPayload = bookingSettings(), routes: Record<string, Handler> = {}) =>
  renderPage(<BookingPanel />, {
    path: SECTION,
    routes: {
      [`GET ${BOOKING}`]: { data: payload },
      'GET /physio/settings': { data: settingsPayload() },
      [`PUT ${BOOKING}`]: { data: payload },
      [`POST ${BOOKING}/blocks`]: { data: { blocks: [] } },
      ...routes,
    },
  });

async function loaded(page: Awaited<ReturnType<typeof open>>) {
  await waitFor(() => hasText(page.root, 'Hamra Clinic'), 'the booking settings');
  return page;
}

async function ready(page: Awaited<ReturnType<typeof open>>, text: string) {
  await waitFor(() => hasText(page.root, text), text);
  return page;
}

const saveBar = (root: HTMLElement) => root.querySelector<HTMLElement>('#booking-savebar');
const saveButton = (root: HTMLElement) => byRole(saveBar(root)!, 'button', 'Save changes');
/** Named by its `<label for>`, which the dom helpers do not read for buttons. */
const acceptSwitch = (root: HTMLElement) => root.querySelector<HTMLElement>('[role="switch"]#booking-enabled');
const switchOf = (root: HTMLElement, id: string) => root.querySelector<HTMLElement>(`[role="switch"]#${id}`);

async function openMenu(root: HTMLElement, trigger: string, menu: string) {
  await key(byRole(root, 'button', trigger), 'Enter');
  return waitFor(() => byRole(root, 'menu', menu) ?? byRole(root, 'menu'), `the ${trigger} menu`);
}

async function quickFill(root: HTMLElement, item: string) {
  const menu = await openMenu(root, 'Quick fill', 'Quick fill');
  await press(byRole(menu, 'menuitem', item));
}

async function openMore(root: HTMLElement) {
  await press(byRole(root, 'button', /More options/));
  await waitFor(() => byLabel(root, /^Booking closes/), 'the more options');
}

let writeText: ReturnType<typeof vi.fn>;

beforeEach(() => {
  writeText = vi.fn(async () => undefined);
  Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
});

afterEach(() => {
  delete (navigator as { clipboard?: unknown }).clipboard;
});

describe('BookingPanel', () => {
  it('shows a skeleton while it loads, and Try again when it fails', async () => {
    const page = await renderPage(<BookingPanel />, { path: SECTION, routes: { [`GET ${BOOKING}`]: () => new Promise(() => undefined), 'GET /physio/settings': { data: settingsPayload() } } });
    expect(page.root.querySelector('[aria-busy="true"]')).not.toBeNull();
    page.unmount();

    const failed = await renderPage(<BookingPanel />, { path: SECTION, routes: { [`GET ${BOOKING}`]: { status: 500, data: {} }, 'GET /physio/settings': { data: settingsPayload() } } });
    await waitFor(() => byRole(failed.root, 'button', 'Try again'), 'the error state');
  });

  it('shows the page status, the link, the zone and the hours of each location', async () => {
    const page = await loaded(await open());

    expect(hasText(page.root, 'Your booking page')).toBe(true);
    expect(hasText(page.root, 'Patients can book you online.')).toBe(true);
    const live = byRole(page.root, 'link', 'Open page');
    expect(live?.getAttribute('href')).toBe('https://theralink.test/book/maya');
    expect(live?.getAttribute('target')).toBe('_blank');
    expect(hasText(page.root, 'theralink.test/book/maya')).toBe(true);
    expect(hasText(page.root, '12 bookings this month')).toBe(true);
    expect(hasText(page.root, 'Asia/Beirut')).toBe(true);
    expect(acceptSwitch(page.root)?.getAttribute('aria-checked')).toBe('true');
    expect(byRole(page.root, 'list', 'Setup steps')).toBeNull();
  });

  it('shares the link on WhatsApp and downloads the QR code as PNG or SVG', async () => {
    const page = await loaded(await open());

    expect(byRole(page.root, 'link', 'Share on WhatsApp')?.getAttribute('href')).toBe(`https://wa.me/?text=${encodeURIComponent('https://theralink.test/book/maya')}`);
    expect(byRole(page.root, 'link', 'Download QR code as PNG')?.getAttribute('href')).toBe('/api/physio/settings/booking/qr?format=png');
    expect(byRole(page.root, 'link', 'Download QR code as SVG')?.getAttribute('href')).toBe('/api/physio/settings/booking/qr?format=svg');
  });

  it('names every hours box, and says when there is no time off', async () => {
    const page = await loaded(await open());

    expect((byLabel(page.root, 'Monday start time') as HTMLInputElement).value).toBe('10:00');
    expect((byLabel(page.root, 'Monday end time') as HTMLInputElement).value).toBe('14:00');
    expect(byRole(page.root, 'button', 'Remove Monday hours')).not.toBeNull();
    expect(hasText(page.root, 'Closed')).toBe(true);
    expect(hasText(page.root, 'No upcoming time off.')).toBe(true);
  });

  it('shows the save bar only once something changed, and the status then points to it', async () => {
    const page = await loaded(await open());

    expect(saveBar(page.root)).toBeNull();
    await quickFill(page.root, 'Weekdays 9 to 5');

    expect(hasText(saveBar(page.root)!, 'You have unsaved changes.')).toBe(true);
    expect(hasText(page.root, 'Changes not saved yet.')).toBe(true);
    expect(byRole(page.root, 'link', 'Save changes')?.getAttribute('href')).toBe('#booking-savebar');
  });

  it('copies the booking link', async () => {
    const page = await loaded(await open());

    await press(byRole(page.root, 'button', 'Copy link'));

    expect(writeText).toHaveBeenCalledWith('https://theralink.test/book/maya');
    expect(byRole(page.root, 'button', 'Copied')).not.toBeNull();
  });

  it('flags unsaved changes, then saves the form, the locations and the hours', async () => {
    const page = await loaded(await open());

    await press(acceptSwitch(page.root));
    await quickFill(page.root, 'Weekdays 9 to 5');
    await press(saveButton(page.root));

    await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
    const body = bodyOf<Pick<BookingSettingsPayload, 'form' | 'locations' | 'hours'>>(page.api.last(`PUT ${BOOKING}`));
    expect(body.form.enabled).toBe(false);
    expect(body.locations).toEqual([{ id: 'loc1', name: 'Hamra Clinic', address: 'Hamra Street', offered: true, capacity: 1 }]);
    expect(body.hours.loc1).toEqual({
      '1': [{ start: '09:00', end: '17:00' }],
      '2': [{ start: '09:00', end: '17:00' }],
      '3': [{ start: '09:00', end: '17:00' }],
      '4': [{ start: '09:00', end: '17:00' }],
      '5': [{ start: '09:00', end: '17:00' }],
      '6': [],
      '0': [],
    });
  });

  it("copies Monday's hours to every day", async () => {
    const page = await loaded(await open());

    await quickFill(page.root, 'Copy to all days');
    await press(saveButton(page.root));

    await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
    const hours = bodyOf<Pick<BookingSettingsPayload, 'hours'>>(page.api.last(`PUT ${BOOKING}`)).hours.loc1;
    expect(Object.values(hours)).toEqual(Array(7).fill([{ start: '10:00', end: '14:00' }]));
  });

  it('opens a day with 9 to 5, adds the next free range, and caps a day at six', async () => {
    const page = await loaded(await open());

    await press(switchOf(page.root, 'booking-day-loc1-2'));
    expect((byLabel(page.root, 'Tuesday start time') as HTMLInputElement).value).toBe('09:00');
    expect((byLabel(page.root, 'Tuesday end time') as HTMLInputElement).value).toBe('17:00');

    await press(byRole(page.root, 'button', 'Add hours on Tuesday'));
    expect(allByRole(page.root, 'textbox', 'Tuesday start time')).toHaveLength(0);
    const starts = Array.from(page.root.querySelectorAll<HTMLInputElement>('input[type="time"]')).filter((box) => box.getAttribute('aria-label') === 'Tuesday start time');
    expect(starts.map((box) => box.value)).toEqual(['09:00', '18:00']);
    expect(starts[0].getAttribute('step')).toBe('900');

    // 18:00 to 20:00, 21:00 to 23:00, 23:00 to 23:45, then the day has no room left.
    for (let added = 0; added < 3; added += 1) await press(byRole(page.root, 'button', 'Add hours on Tuesday'));
    expect(hasText(page.root, 'Tuesday: there is no time left after the last range.')).toBe(true);
  });

  it('allows at most six ranges on a day', async () => {
    const six = Array.from({ length: 6 }, (_, at) => ({ start: `${String(at * 2).padStart(2, '0')}:00`, end: `${String(at * 2).padStart(2, '0')}:30` }));
    const page = await loaded(await open(bookingSettings({ hours: { loc1: { '1': six } } })));

    await press(byRole(page.root, 'button', 'Add hours on Monday'));

    expect(hasText(page.root, 'Monday: at most 6 time ranges per day.')).toBe(true);
    expect(allByRole(page.root, 'button', /^Remove Monday hours, range/)).toHaveLength(6);
  });

  it('marks a broken range and does not save until it is fixed', async () => {
    const page = await loaded(await open());

    await typeInto(byLabel(page.root, 'Monday end time'), '09:00');
    expect(hasText(page.root, 'The end time must be after the start time.')).toBe(true);
    await press(saveButton(page.root));

    expect(page.api.calls(`PUT ${BOOKING}`)).toHaveLength(0);
    expect(hasText(saveBar(page.root)!, 'Fix the times marked in red, then save again.')).toBe(true);
  });

  it('puts the session lengths in pills, with Custom and a stepper', async () => {
    const page = await loaded(await open());

    expect(allByRole(page.root, 'radio').length).toBeGreaterThanOrEqual(14);
    await press(allByRole(page.root, 'radio', /^75/)[0]);
    await press(allByRole(page.root, 'radio', /Custom/)[1]);
    expect(hasText(page.root, '15 to 180, in steps of 5')).toBe(true);
    const box = byLabel(page.root, 'Returning patients session length in minutes') as HTMLInputElement;
    expect(box.value).toBe('45');
    await press(byRole(page.root, 'button', '5 minutes more'));
    await press(saveButton(page.root));

    await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
    const form = bodyOf<Pick<BookingSettingsPayload, 'form'>>(page.api.last(`PUT ${BOOKING}`)).form;
    expect(form.new_duration_min).toBe(75);
    expect(form.returning_duration_min).toBe(50);
  });

  it('keeps a saved value that is not one of the choices, shows it, and saves it unchanged', async () => {
    const odd = bookingSettings();
    odd.form = { ...odd.form, buffer_min: 20, new_duration_min: 50, horizon_days: 45 };
    const page = await loaded(await open(odd));

    // Nothing changed on load.
    expect(saveBar(page.root)).toBeNull();
    // The length 50 is not a pill: Custom is chosen with 50 in the stepper.
    expect((byLabel(page.root, 'New patients session length in minutes') as HTMLInputElement).value).toBe('50');
    await openMore(page.root);
    const buffer = byLabel(page.root, /^Break between sessions/) as HTMLSelectElement;
    expect(buffer.value).toBe('20');
    expect(Array.from(buffer.options).map((option) => option.value)).toEqual(['0', '5', '10', '15', '20', '30', '45', '60']);
    expect(Array.from((byLabel(page.root, /^Patients can book up to/) as HTMLSelectElement).options).map((option) => option.value)).toContain('45');

    await press(acceptSwitch(page.root));
    await press(saveButton(page.root));
    await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
    const form = bodyOf<Pick<BookingSettingsPayload, 'form'>>(page.api.last(`PUT ${BOOKING}`)).form;
    expect(form).toMatchObject({ buffer_min: 20, new_duration_min: 50, horizon_days: 45, enabled: false });
  });

  it('keeps the options of More options hidden until opened, then saves a changed option', async () => {
    const page = await loaded(await open());

    expect(byLabel(page.root, /^Booking closes/)).toBeNull();
    await openMore(page.root);
    expect((byLabel(page.root, /^Booking closes/) as HTMLSelectElement).value).toBe('12');
    expect((byLabel(page.root, /^Upcoming bookings per patient/) as HTMLInputElement).value).toBe('2');
    expect(byLabel(page.root, /^Email me about online bookings/)?.getAttribute('aria-checked')).toBe('true');

    await choose(byLabel(page.root, /^Booking closes/), '24');
    await typeInto(byLabel(page.root, /^Upcoming bookings per patient/), '4');
    await press(saveButton(page.root));

    await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
    expect(bodyOf<Pick<BookingSettingsPayload, 'form'>>(page.api.last(`PUT ${BOOKING}`)).form).toMatchObject({ min_notice_hours: 24, max_upcoming_per_phone: 4 });
  });

  it('Discard puts the form back to the server copy at once, without asking', async () => {
    const page = await loaded(await open());

    await press(acceptSwitch(page.root));
    expect(acceptSwitch(page.root)?.getAttribute('aria-checked')).toBe('false');
    await press(byRole(saveBar(page.root)!, 'button', 'Discard'));

    expect(acceptSwitch(page.root)?.getAttribute('aria-checked')).toBe('true');
    expect(saveBar(page.root)).toBeNull();
    expect(byRole(page.root, 'dialog')).toBeNull();
    expect(page.api.calls(`PUT ${BOOKING}`)).toHaveLength(0);
  });

  it('does not wipe unsaved edits when the server copy refreshes', async () => {
    const page = await loaded(await open());

    await press(acceptSwitch(page.root));
    const block = { id: 'b9', label: 'Conference', start_date: '2026-12-01', end_date: '2026-12-01', start_time: null, end_time: null };
    page.api.on(`GET ${BOOKING}`, { data: bookingSettings({ blocks: [block] }) });
    await page.client.invalidateQueries({ queryKey: ['physio', 'settings', 'booking'] });

    await waitFor(() => hasText(page.root, 'Conference'), 'the refreshed time off');
    expect(acceptSwitch(page.root)?.getAttribute('aria-checked')).toBe('false');
    expect(saveBar(page.root)).not.toBeNull();
  });

  it('says why the switch is off, and what is missing', async () => {
    const base = bookingSettings();
    const off = { ...base.form, enabled: false };
    const status = { state: 'switched_off', tone: 'warning' as const, text: 'Off, turn on Accept online bookings.', link_label: 'Go to the switch', month_line: '' };
    const none = await ready(await open({ ...base, form: off, locations: [], hours: {}, page_status: status }), 'No locations yet');
    expect(acceptSwitch(none.root)?.hasAttribute('disabled')).toBe(true);
    expect(hasText(none.root, 'Add a location under the Practice tab first.')).toBe(true);
    expect(byRole(none.root, 'link', 'Go to the switch')?.getAttribute('href')).toBe('#booking-enabled');
    none.unmount();

    const idle = await loaded(await open({ ...base, form: off, locations: [{ ...base.locations[0], offered: false }], page_status: status }));
    expect(acceptSwitch(idle.root)?.hasAttribute('disabled')).toBe(true);
    expect(hasText(idle.root, 'Turn on "Offered online" for a location below first.')).toBe(true);
    idle.unmount();

    const unhoused = await loaded(await open({ ...base, form: off, hours: {}, page_status: { ...status, state: 'no_hours', text: 'No hours set for any offered location.', link_label: 'Set your hours' } }));
    expect(acceptSwitch(unhoused.root)?.hasAttribute('disabled')).toBe(true);
    expect(hasText(unhoused.root, 'Set hours for Hamra Clinic below first.')).toBe(true);
    expect(byRole(unhoused.root, 'list', 'Setup steps')).not.toBeNull();
    expect(byRole(unhoused.root, 'link', 'Set your hours')?.getAttribute('href')).toBe('#booking-where-and-when');

    await quickFill(unhoused.root, 'Weekdays 9 to 5');
    expect(acceptSwitch(unhoused.root)?.hasAttribute('disabled')).toBe(false);
    expect(hasText(unhoused.root, 'Set hours for Hamra Clinic below first.')).toBe(false);
  });

  it('goes to the Practice tab from the empty state', async () => {
    const page = await ready(await open(bookingSettings({ locations: [], hours: {} })), 'No locations yet');

    await press(byRole(page.root, 'button', 'Go to Practice'));
    expect(page.location().search).toBe('?section=practice');
  });

  it('resets the link after confirming and shows the new one', async () => {
    const page = await loaded(await open(bookingSettings(), { [`POST ${BOOKING}/link/reset`]: { data: { url: 'https://theralink.test/book/maya-2', display: 'theralink.test/book/maya-2' } } }));
    const menu = await openMenu(page.root, 'More link actions', 'More link actions');
    await press(byRole(menu, 'menuitem', 'Reset link…'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));

    expect(hasText(dialog, 'Reset your booking link?')).toBe(true);
    expect(hasText(dialog, 'Your old link will stop working. Anyone with it will see that the link is no longer active.')).toBe(true);
    expect(byRole(dialog, 'button', 'Keep my link')).not.toBeNull();
    page.api.on(`GET ${BOOKING}`, { data: bookingSettings({ link: { url: 'https://theralink.test/book/maya-2', display: 'theralink.test/book/maya-2' } }) });
    await press(byRole(dialog, 'button', 'Reset link'));

    await waitFor(() => page.api.calls(`POST ${BOOKING}/link/reset`).length === 1);
    await waitFor(() => hasText(page.root, 'theralink.test/book/maya-2'));
  });

  it('keeps the link when the reset is declined', async () => {
    const page = await loaded(await open());
    const menu = await openMenu(page.root, 'More link actions', 'More link actions');
    await press(byRole(menu, 'menuitem', 'Reset link…'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));

    await press(byRole(dialog, 'button', 'Keep my link'));
    await waitForGone(() => byRole(page.root, 'alertdialog'));
    expect(page.api.calls(`POST ${BOOKING}/link/reset`)).toHaveLength(0);
  });

  it('adds time off at once when it runs into nothing', async () => {
    const page = await loaded(await open(bookingSettings(), { [`POST ${BOOKING}/blocks/preview`]: { data: { appointments: [], requests: [] } } }));

    await press(byRole(page.root, 'button', 'Add time off'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    await submit(dialog.querySelector('form'));

    await waitFor(() => page.api.calls(`POST ${BOOKING}/blocks`).length === 1);
    expect(bodyOf(page.api.last(`POST ${BOOKING}/blocks/preview`))).toMatchObject({ kind: 'full_day', location_id: '' });
    await waitForGone(() => byRole(page.root, 'dialog'), 'the time-off form');
  });

  it('lists what time off runs into, and can reject the waiting requests with it', async () => {
    const page = await loaded(
      await open(bookingSettings(), {
        [`POST ${BOOKING}/blocks/preview`]: { data: { appointments: [{ date: 'Mon 9 Nov', time: '10:00', patient: 'Rana Haddad' }], requests: [{ id: 'r1', date: 'Mon 9 Nov', time: '11:00', patient: 'Omar Khalil' }] } },
        [`POST ${BOOKING}/blocks/reject-all`]: { data: { rejected: 1 } },
      }),
    );

    await press(byRole(page.root, 'button', 'Add time off'));
    const dialog = await waitFor(() => byRole(page.root, 'dialog'));
    await submit(dialog.querySelector('form'));

    await waitFor(() => hasText(dialog, 'Omar Khalil, Mon 9 Nov at 11:00'));
    expect(hasText(dialog, 'Rana Haddad, Mon 9 Nov at 10:00')).toBe(true);
    expect(page.api.calls(`POST ${BOOKING}/blocks`)).toHaveLength(0);

    await press(byRole(dialog, 'button', 'Reject all'));
    await waitFor(() => page.api.calls(`POST ${BOOKING}/blocks/reject-all`).length === 1);
    expect(page.api.calls(`POST ${BOOKING}/blocks`)).toHaveLength(0);
  });

  it('removes time off after confirming', async () => {
    const block = { id: 'b1', label: 'Summer holiday', start_date: '2026-08-01', end_date: '2026-08-15', start_time: null, end_time: null };
    const page = await loaded(await open(bookingSettings({ blocks: [block] }), { [`DELETE ${BOOKING}/blocks/:id`]: { data: { blocks: [] } } }));
    const row = byRole(byRole(page.root, 'list', 'Time off')!, 'listitem');
    expect(hasText(row!, 'Summer holiday')).toBe(true);
    expect(hasText(row!, /Sat 1 Aug 2026 to Sat 15 Aug 2026/)).toBe(true);

    await press(byRole(row!, 'button', /^Remove time off /));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Remove this time off?')).toBe(true);
    expect(hasText(dialog, 'Patients will be able to book this time again.')).toBe(true);
    await press(byRole(dialog, 'button', 'Remove time off'));

    await waitFor(() => page.api.calls(`DELETE ${BOOKING}/blocks/:id`).length === 1);
    expect(page.api.last(`DELETE ${BOOKING}/blocks/:id`)?.url).toBe(`${BOOKING}/blocks/b1`);
  });

  it('asks before leaving the section with unsaved changes: Keep editing stays, Discard leaves', async () => {
    const page = await loaded(await open());

    await press(acceptSwitch(page.root));
    await page.visit('/settings?section=practice');
    const ask = await waitFor(() => byRole(page.root, 'alertdialog'), 'the leave question');
    expect(hasText(ask, 'Leave without saving?')).toBe(true);
    expect(page.location().search).toBe('?section=booking');

    await press(byRole(ask, 'button', 'Keep editing'));
    await waitForGone(() => byRole(page.root, 'alertdialog'));
    expect(page.location().search).toBe('?section=booking');
    expect(acceptSwitch(page.root)?.getAttribute('aria-checked')).toBe('false');

    await page.visit('/settings?section=practice');
    await press(byRole(await waitFor(() => byRole(page.root, 'alertdialog')), 'button', 'Discard'));
    await waitFor(() => page.location().search === '?section=practice');
  });

  it('leaves without asking when nothing changed', async () => {
    const page = await loaded(await open());

    await page.visit('/settings?section=practice');

    expect(byRole(page.root, 'alertdialog')).toBeNull();
    expect(page.location().search).toBe('?section=practice');
  });
});
