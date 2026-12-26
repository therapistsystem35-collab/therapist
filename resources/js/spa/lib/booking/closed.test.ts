import { describe, expect, it } from 'vitest';
import type { BookingPayload } from './types';
import { recorded, renderBookingScreen } from './testing';

const textOf = (html: string): string => html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');

function closed(locale: 'en' | 'ar', props: Record<string, unknown>): BookingPayload {
  const payload = recorded('closed', locale);
  payload.props = {
    ...payload.props,
    closedKind: 'off',
    clinicPhone: '',
    clinicLinks: undefined,
    contacts: undefined,
    ...props,
  } as BookingPayload['props'];

  return payload;
}

const ONE = { clinicPhone: '+961 70 123 456', clinicLinks: { call: 'tel:+96170123456', whatsApp: 'https://wa.me/96170123456' } };
const MULTI = {
  contacts: [
    { name: 'Hamra Clinic', phone: '+961 70 123 456', call: 'tel:+96170123456', whatsApp: 'https://wa.me/96170123456' },
    { name: 'Achrafieh Clinic', phone: '+961 3 555 777', call: 'tel:+9613555777', whatsApp: 'https://wa.me/9613555777' },
  ],
};

describe('booking is off page', () => {
  it('en: title, lead with the therapist, Call with the number, WhatsApp', () => {
    const html = renderBookingScreen(closed('en', ONE));
    const text = textOf(html);

    expect(text).toContain('Online booking is off for now');
    expect(text).toContain('Dr. Margarete Carter is not taking online bookings right now. To book an appointment, contact them directly.');
    expect(html).toContain('href="tel:+96170123456"');
    expect(html).toContain('href="https://wa.me/96170123456"');
    expect(text).toContain('Call +961 70 123 456');
    expect(text).toContain('WhatsApp');
    expect(html).not.toContain('data-closed-no-phone');
  });

  it('ar: Arabic copy, Western digits, the number kept left to right', () => {
    const html = renderBookingScreen(closed('ar', ONE));
    const text = textOf(html);

    expect(text).toContain('الحجز عبر الإنترنت متوقف حالياً');
    expect(text).toContain('لا يستقبل حجوزات عبر الإنترنت حالياً. لحجز موعد، تواصل معه مباشرة.');
    expect(text).toContain('اتصل +961 70 123 456');
    expect(text).toContain('واتساب');
    expect(html).toMatch(/dir="ltr"[^>]*data-clinic-number/);
  });

  it('uses the "not available" title for the unavailable kind', () => {
    expect(textOf(renderBookingScreen(closed('en', { ...ONE, closedKind: 'unavailable' })))).toContain('Online booking is not available right now');
    expect(textOf(renderBookingScreen(closed('ar', { ...ONE, closedKind: 'unavailable' })))).toContain('الحجز عبر الإنترنت غير متاح حالياً');
  });

  it('lists each location with its own Call and WhatsApp buttons', () => {
    const html = renderBookingScreen(closed('en', MULTI));
    const text = textOf(html);

    expect(html.match(/data-closed-contact(?!s)/g)).toHaveLength(2);
    expect(text).toContain('Hamra Clinic Call +961 70 123 456 WhatsApp');
    expect(text).toContain('Achrafieh Clinic Call +961 3 555 777 WhatsApp');
    expect(html).toContain('href="tel:+9613555777"');
    expect(html).toContain('href="https://wa.me/9613555777"');
    expect(html).not.toContain('data-closed-no-phone');
  });

  it('with no phone: the fallback line and no buttons', () => {
    for (const [locale, line] of [['en', 'Please contact the clinic directly.'], ['ar', 'يرجى التواصل مع العيادة مباشرة.']] as const) {
      const html = renderBookingScreen(closed(locale, {}));

      expect(textOf(html)).toContain(line);
      expect(html).not.toContain('data-clinic-buttons');
      expect(html).not.toContain('tel:');
    }
  });
});
