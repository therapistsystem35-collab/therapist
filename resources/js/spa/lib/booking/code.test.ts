// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { mountBookingScreen, press, recorded, renderBookingScreen, textOf, typeInto } from './testing';

afterEach(() => {
  vi.useRealTimers();
});

describe('code screen', () => {
  it('asks for the code, says it never tells if the number is known, and gives the clinic number', () => {
    const html = renderBookingScreen(recorded('code'));
    const text = textOf(html);

    expect(text).toContain('Enter the code');
    expect(text).toContain('If the number can receive WhatsApp, a code is on its way.');
    expect(html).toContain('autoComplete="one-time-code"');
    expect(html).toContain('href="tel:+9611345678"');
  });

  it('posts the digits only, at most six', async () => {
    const submit = vi.fn(async () => undefined);
    const { root, unmount } = await mountBookingScreen(recorded('code'), { submit });

    await typeInto(root.querySelector('#code'), '12 34-567');
    expect(root.querySelector<HTMLInputElement>('#code')?.value).toBe('123456');

    const { act } = await import('react');
    await act(async () => {
      root.querySelector('form')?.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    });

    expect(submit).toHaveBeenCalledWith('/book/{slug}/code', { code: '123456' });
    unmount();
  });

  it('holds "Send a new code" for the cooldown, then goes back to the details step', async () => {
    vi.useFakeTimers();
    const go = vi.fn();
    const payload = recorded('code');
    payload.props.cooldown = 2;
    const { root, unmount } = await mountBookingScreen(payload, { go });
    const resend = root.querySelector('[data-resend]');

    expect(resend?.textContent).toBe('New code in 0:02');
    await press(resend);
    expect(go).not.toHaveBeenCalled();

    const { act } = await import('react');
    await act(async () => {
      vi.advanceTimersByTime(1000);
    });
    await act(async () => {
      vi.advanceTimersByTime(1000);
    });

    expect(resend?.textContent).toBe('Send a new code');
    await press(resend);
    expect(go).toHaveBeenCalledWith('/book/{slug}/details');
    unmount();
  });

  it('shows the server\'s "1 try left" and wait messages under the field, in English and Arabic (HUS-172)', () => {
    const en = recorded('code');
    en.props.errors = { code: ['That code is not right. Please check the WhatsApp message and type it again. 1 try left.'] };
    expect(textOf(renderBookingScreen(en))).toContain('1 try left.');

    const ar = recorded('code', 'ar');
    ar.props.errors = { code: ['الرمز غير صحيح. يرجى التأكد من رسالة واتساب وإدخاله مجدداً. المحاولات المتبقية: 1.'] };
    const html = renderBookingScreen(ar);
    expect(textOf(html)).toContain('المحاولات المتبقية: 1.');
    expect(html).toContain('aria-invalid="true"');
    expect(html).toContain('dir="rtl"');
  });

  it('shows a wrong code under the field', () => {
    const payload = recorded('code');
    payload.props.errors = { code: ['That code is not right. 2 tries left.'] };

    expect(renderBookingScreen(payload)).toContain('aria-invalid="true"');
  });
});
