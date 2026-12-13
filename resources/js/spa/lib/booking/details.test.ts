// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { LOCALE_SWITCH_EVENT } from '@/shells/BookingLayout';
import { mountBookingScreen, press, recorded, renderBookingScreen, textOf, typeInto } from './testing';

afterEach(() => {
  window.sessionStorage.clear();
});

describe('details screen', () => {
  it('new patient: name with its hint and the phone, no file number', () => {
    const html = renderBookingScreen(recorded('details-new'));
    const text = textOf(html);

    expect(text).toContain('Step 3 of 4');
    expect(html).toContain('id="full_name"');
    expect(text).toContain("Booking for a child? Enter the child's name.");
    expect(html).toContain('id="phone-local"');
    expect(html).not.toContain('id="file_number"');
    expect(text).not.toContain("We'll send a code on WhatsApp.");
  });

  it('returning patient: phone and file number, no name, and the clinic number to ask for it', () => {
    const html = renderBookingScreen(recorded('details-returning'));

    expect(html).toContain('id="file_number"');
    expect(html).not.toContain('id="full_name"');
    expect(textOf(html)).toContain("You'll find it on your appointment card or in the patient portal.");
    expect(html).toContain('href="tel:+9611345678"');
  });

  it('posts the answers with the phone in international form, the fields the server reads', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(recorded('details-new'), { submit });

    await typeInto(root.querySelector('#full_name'), 'Sara Aoun');
    await typeInto(root.querySelector('#phone-local'), '71 765 432');
    await press(root.querySelector('[data-turnstile-submit]'));

    expect(submit).toHaveBeenCalledWith('/book/{slug}/details', {
      booking_for: 'me',
      booker_name: '',
      full_name: 'Sara Aoun',
      phone: '+96171765432',
      country: 'LB',
      'cf-turnstile-response': '',
      website: '',
    });
    unmount();
  });

  it('after no match: says so, Try again clears the file number, or go on as a new patient', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(recorded('details-nomatch'), { submit });

    expect(root.querySelector('[data-file-no-match]')).not.toBeNull();
    await typeInto(root.querySelector('#file_number'), 'WRONG-1');
    await press(root.querySelector('[data-try-again]'));
    expect(root.querySelector<HTMLInputElement>('#file_number')?.value).toBe('');
    expect(document.activeElement?.id).toBe('file_number');

    await press(root.querySelector('[data-continue-new]'));
    expect(submit).toHaveBeenCalledWith('/book/{slug}/details/new', {});
    unmount();
  });

  it('once locked: no form, only the way on as a new patient', () => {
    const payload = recorded('details-nomatch');
    payload.props.locked = true;
    const html = renderBookingScreen(payload);

    expect(html).not.toContain('id="file_number"');
    expect(html).not.toContain('data-try-again');
    expect(html).toContain('data-continue-new');
  });

  it('with the code step: says a code comes on WhatsApp, and the button sends it', () => {
    const text = textOf(renderBookingScreen(recorded('details-otp')));

    expect(text).toContain("We'll send a code on WhatsApp.");
    expect(text).toContain('Send code');
  });

  it('after a failed step: each error once, under its field or in the summary, the typed answers back, the first field focused', async () => {
    const payload = recorded('details-new');
    payload.props.errors = { full_name: ['Enter the patient name.'], other: ['Something else went wrong.'] };
    payload.props.old = { full_name: 'S', phone: '71 765 432' };
    const { root, unmount } = await mountBookingScreen(payload);

    expect(root.querySelector('#full_name-error')?.textContent).toBe('Enter the patient name.');
    expect(root.querySelector('[data-errors]')?.textContent).not.toContain('Enter the patient name.');
    expect(root.querySelector('[data-errors]')?.textContent).toContain('Something else went wrong.');
    expect(root.querySelector('#full_name')?.getAttribute('aria-invalid')).toBe('true');
    expect(root.querySelector<HTMLInputElement>('#full_name')?.value).toBe('S');
    expect(root.querySelector<HTMLInputElement>('#phone')?.value).toBe('+96171765432');
    expect(document.activeElement?.id).toBe('full_name');
    unmount();
  });

  it('keeps what was typed across the language switch, once', async () => {
    const first = await mountBookingScreen(recorded('details-new'));
    await typeInto(first.root.querySelector('#full_name'), 'Rami Khoury');
    window.dispatchEvent(new Event(LOCALE_SWITCH_EVENT));
    first.unmount();

    const again = await mountBookingScreen(recorded('details-new', 'ar'));
    expect(again.root.querySelector<HTMLInputElement>('#full_name')?.value).toBe('Rami Khoury');
    expect(window.sessionStorage.length).toBe(0);
    again.unmount();
  });
});
