// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { LOCALE_SWITCH_EVENT } from '@/shells/BookingLayout';
import { mountBookingScreen, press, recorded, renderBookingScreen, textOf, typeInto } from './testing';

afterEach(() => {
  window.sessionStorage.clear();
});

describe('details screen', () => {
  it('new patient: name without a child hint and the phone, no booking code', () => {
    const html = renderBookingScreen(recorded('details-new'));
    const text = textOf(html);

    expect(text).toContain('Step 3 of 4');
    expect(html).toContain('id="full_name"');
    expect(text).not.toContain("Booking for a child? Enter the child's name.");
    expect(html).toContain('id="phone-local"');
    expect(html).not.toContain('id="booking_code"');
    expect(text).not.toContain("We'll send a code on WhatsApp.");
  });

  it('returning patient: phone and booking code, never the file number, no name, and where to find the code', () => {
    const html = renderBookingScreen(recorded('details-returning'));
    const text = textOf(html);

    expect(html).toContain('id="booking_code"');
    expect(html).toContain('name="booking_code"');
    expect(html).not.toContain('file_number');
    expect(html).not.toContain('id="full_name"');
    expect(text).toContain('Booking code');
    expect(text).not.toMatch(/file number/i);
    expect(text).not.toMatch(/whatsapp/i);
    expect(text).toContain('Your booking code is on your profile page in the patient portal.');
    expect(text).not.toContain("Don't know your booking code?");
  });

  it('returning patient in Arabic: the booking code wording, not the file number', () => {
    const text = textOf(renderBookingScreen(recorded('details-returning', 'ar')));

    expect(text).toContain('رمز الحجز');
    expect(text).toContain('تجد رمز الحجز في صفحة ملفك الشخصي في بوابة المريض.');
    expect(text).not.toContain('رقم ملف');
    expect(text).not.toContain('واتساب');
  });

  it('can switch before lookup unless new bookings are paused', async () => {
    const submit = vi.fn(async () => undefined);
    const payload = recorded('details-returning');
    const { root, unmount } = await mountBookingScreen(payload, { submit });
    await press(root.querySelector('[data-continue-new]'));
    expect(submit).toHaveBeenCalledWith('/book/{slug}/details/new', {});
    unmount();
    payload.props.newPaused = true;
    expect(renderBookingScreen(payload)).not.toContain('data-continue-new');
  });

  it('posts the booking code under its own name, never as a file number', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(recorded('details-returning'), { submit });

    await typeInto(root.querySelector('#booking_code'), 'a7k4 m9qd');
    await typeInto(root.querySelector('#phone-local'), '71 765 432');
    await press(root.querySelector('[data-turnstile-submit]'));

    expect(submit).toHaveBeenCalledWith('/book/{slug}/details', expect.objectContaining({ booking_code: 'a7k4 m9qd', phone: '+96171765432' }));
    expect((submit.mock.calls[0] as unknown[] | undefined)?.[1]).not.toHaveProperty('file_number');
    unmount();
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

  it('after no match: says so, Try again clears the booking code, or go on as a new patient', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(recorded('details-nomatch'), { submit });

    expect(root.querySelector('[data-file-no-match]')).not.toBeNull();
    await typeInto(root.querySelector('#booking_code'), 'WRONG-1');
    await press(root.querySelector('[data-try-again]'));
    expect(root.querySelector<HTMLInputElement>('#booking_code')?.value).toBe('');
    expect(document.activeElement?.id).toBe('booking_code');

    await press(root.querySelector('[data-continue-new]'));
    expect(submit).toHaveBeenCalledWith('/book/{slug}/details/new', {});
    unmount();
  });

  it('once locked: no form, only the way on as a new patient', () => {
    const payload = recorded('details-nomatch');
    payload.props.locked = true;
    const html = renderBookingScreen(payload);

    expect(html).not.toContain('id="booking_code"');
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

describe('details screen after Back from the review (HUS-170)', () => {
  /** The details payload as the server answers it after Back: the answers come from the flow state, not `old`. */
  function afterBack(locale: 'en' | 'ar' = 'en') {
    const payload = recorded('details-new', locale);
    Object.assign(payload.props, { fullName: 'Lina Khoury', bookingFor: 'child', bookerName: 'Rima Khoury', phoneNational: '71 123 456', old: null, errors: null });

    return payload;
  }

  it('shows the name, who it is for, the booker and the phone that were typed before', async () => {
    const { root, unmount } = await mountBookingScreen(afterBack());

    expect(root.querySelector<HTMLInputElement>('#full_name')?.value).toBe('Lina Khoury');
    expect(root.querySelector('#full_name-hint')?.textContent).toContain("Enter the child's name");
    expect(root.querySelector<HTMLInputElement>('input[name="booking_for"][value="child"]')?.checked).toBe(true);
    expect(root.querySelector<HTMLInputElement>('#booker_name')?.value).toBe('Rima Khoury');
    expect(root.querySelector<HTMLInputElement>('#phone')?.value).toBe('+96171123456');
    unmount();
  });

  it('sends the kept answers unchanged when the patient continues', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(afterBack(), { submit });

    await press(root.querySelector('[data-turnstile-submit]'));

    expect(submit).toHaveBeenCalledWith('/book/{slug}/details', expect.objectContaining({
      full_name: 'Lina Khoury', booking_for: 'child', booker_name: 'Rima Khoury', phone: '+96171123456', country: 'LB',
    }));
    unmount();
  });

  it('keeps them in Arabic too', async () => {
    const { root, unmount } = await mountBookingScreen(afterBack('ar'));

    expect(root.querySelector<HTMLInputElement>('#full_name')?.value).toBe('Lina Khoury');
    expect(root.querySelector<HTMLInputElement>('#booker_name')?.value).toBe('Rima Khoury');
    unmount();
  });

  it('offers only the countries the server allows in the phone country picker (HUS-174)', async () => {
    const payload = recorded('details-new');
    const all = (payload.props.countries as { code: string }[]);
    const lb = all.find((country) => country.code === 'LB');
    expect(lb).toBeDefined();
    payload.props.countries = [lb, { ...lb, code: 'AE', name: 'United Arab Emirates', dial: '971', flag: '🇦🇪', example: '50 123 4567' }];
    // jsdom has no scrollIntoView; the open list scrolls the selected country into view.
    Element.prototype.scrollIntoView ??= vi.fn();
    const { root, unmount } = await mountBookingScreen(payload);

    await press(root.querySelector('#country'));
    const { act } = await import('react');
    let options: Element[] = [];
    for (let i = 0; i < 50 && options.length === 0; i++) {
      await act(async () => {
        await new Promise((resolve) => setTimeout(resolve, 20));
      });
      const list = Array.from(document.querySelectorAll('[role="listbox"]')).find((box) => (box.textContent ?? '').includes('+961'));
      options = list ? Array.from(list.querySelectorAll('[role="option"]')) : [];
    }

    expect(options).toHaveLength(2);
    expect(options.map((option) => option.textContent ?? '').join(' ')).toContain('United Arab Emirates');
    unmount();
  });
});

