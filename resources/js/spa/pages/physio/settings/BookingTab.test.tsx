// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { bodyOf, type Handler } from '@/test/api';
import { allByRole, byLabel, byRole, hasText, press, submit, waitFor, waitForGone } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { BookingSettingsPayload } from '../../../lib/api/physio/settings';
import { BookingPanel } from './BookingTab';
import { bookingSettings } from './testing';

const BOOKING = '/physio/settings/booking';

const open = (payload: BookingSettingsPayload = bookingSettings(), routes: Record<string, Handler> = {}) =>
  renderPage(<BookingPanel />, {
    routes: {
      [`GET ${BOOKING}`]: { data: payload },
      [`PUT ${BOOKING}`]: { data: payload },
      [`POST ${BOOKING}/blocks`]: { data: { blocks: [] } },
      ...routes,
    },
  });

async function loaded(page: Awaited<ReturnType<typeof open>>) {
  await waitFor(() => hasText(page.root, 'Hamra Clinic'), 'the booking settings');
  return page;
}

const saveButton = (root: HTMLElement) => byRole(root.querySelector('#booking-savebar')!, 'button', 'Save changes');
/** Named by its `<label for>`, which the dom helpers do not read for buttons. */
const acceptSwitch = (root: HTMLElement) => root.querySelector<HTMLElement>('[role="switch"]#booking-enabled');

let writeText: ReturnType<typeof vi.fn>;

beforeEach(() => {
  writeText = vi.fn(async () => undefined);
  Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
});

afterEach(() => {
  delete (navigator as { clipboard?: unknown }).clipboard;
});

describe('BookingPanel', () => {
  it('shows the page status, the link and the hours of each location', async () => {
    const page = await loaded(await open());

    expect(hasText(page.root, 'Patients can book you online.')).toBe(true);
    expect(byRole(page.root, 'link', 'Open page')?.getAttribute('href')).toBe('https://theralink.test/book/maya');
    expect(hasText(page.root, 'theralink.test/book/maya')).toBe(true);
    expect(hasText(page.root, '12 bookings this month')).toBe(true);
    expect(acceptSwitch(page.root)?.getAttribute('aria-checked')).toBe('true');
  });

  it('names every rule and every hours box, and says when there is no time off', async () => {
    const page = await loaded(await open());

    expect((byLabel(page.root, /^New patient \(minutes\)/) as HTMLInputElement).value).toBe('60');
    expect((byLabel(page.root, /^Upcoming bookings per patient/) as HTMLInputElement).value).toBe('2');
    expect((byLabel(page.root, 'Monday, from') as HTMLInputElement).value).toBe('10:00');
    expect((byLabel(page.root, 'Monday, until') as HTMLInputElement).value).toBe('14:00');
    expect(byRole(page.root, 'button', 'Remove Monday hours')).not.toBeNull();
    expect(hasText(page.root, 'No time off planned.')).toBe(true);
  });

  it('keeps Save in a bar the unsaved-changes link points to, with a note once something changed', async () => {
    const page = await loaded(await open());
    const bar = page.root.querySelector('#booking-savebar');

    expect(bar?.getAttribute('aria-label')).toBe('Save changes');
    expect(hasText(bar!, 'You have unsaved changes')).toBe(false);
    await press(byRole(page.root, 'button', 'Weekdays 9 to 5'));
    expect(hasText(bar!, 'You have unsaved changes')).toBe(true);
    expect(byRole(page.root, 'link', 'Save changes')?.getAttribute('href')).toBe('#booking-savebar');
  });

  it('copies the booking link', async () => {
    const page = await loaded(await open());

    await press(byRole(page.root, 'button', 'Copy'));

    expect(writeText).toHaveBeenCalledWith('https://theralink.test/book/maya');
    expect(byRole(page.root, 'button', 'Copied')).not.toBeNull();
  });

  it('flags unsaved changes, then saves the form, the locations and the hours', async () => {
    const page = await loaded(await open());

    await press(acceptSwitch(page.root));
    expect(hasText(page.root, 'Changes not saved yet.')).toBe(true);
    await press(byRole(page.root, 'button', 'Weekdays 9 to 5'));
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

    await press(byRole(page.root, 'button', 'Copy to all days'));
    await press(saveButton(page.root));

    await waitFor(() => page.api.calls(`PUT ${BOOKING}`).length === 1);
    const hours = bodyOf<Pick<BookingSettingsPayload, 'hours'>>(page.api.last(`PUT ${BOOKING}`)).hours.loc1;
    expect(Object.values(hours)).toEqual(Array(7).fill([{ start: '10:00', end: '14:00' }]));
  });

  it('resets the link after confirming and shows the new one', async () => {
    const page = await loaded(await open(bookingSettings(), { [`POST ${BOOKING}/link/reset`]: { data: { url: 'https://theralink.test/book/maya-2', display: 'theralink.test/book/maya-2' } } }));

    await press(byRole(page.root, 'button', 'Reset link'));
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    await press(byRole(dialog, 'button', 'Reset link'));

    await waitFor(() => hasText(page.root, 'theralink.test/book/maya-2'));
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
    expect(hasText(row!, '2026-08-01 – 2026-08-15')).toBe(true);
    expect(hasText(row!, 'Summer holiday')).toBe(true);

    const removes = allByRole(page.root, 'button', 'Remove');
    await press(removes[removes.length - 1]);
    const dialog = await waitFor(() => byRole(page.root, 'alertdialog'));
    expect(hasText(dialog, 'Patients will be able to book 2026-08-01 – 2026-08-15 again.')).toBe(true);
    await press(byRole(dialog, 'button', 'Remove'));

    await waitFor(() => page.api.calls(`DELETE ${BOOKING}/blocks/:id`).length === 1);
    expect(page.api.last(`DELETE ${BOOKING}/blocks/:id`)?.url).toBe(`${BOOKING}/blocks/b1`);
  });
});
