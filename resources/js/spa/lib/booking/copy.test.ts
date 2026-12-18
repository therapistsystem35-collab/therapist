import { describe, expect, it } from 'vitest';
import { recorded, renderBookingScreen, textOf } from './testing';
import type { BookingPayload } from './types';

/*
 * The copy each screen state shows. Pest asserts the state the server sends (screen, kind, flags in
 * tests/Feature/Domains/Booking); these assert the words the React screens draw for it.
 */

function text(payload: BookingPayload): string {
  return textOf(renderBookingScreen(payload));
}

function withProps(name: string, props: Record<string, unknown>, locale: 'en' | 'ar' = 'en'): BookingPayload {
  const payload = recorded(name, locale);
  Object.assign(payload.props, props);

  return payload;
}

function count(haystack: string, needle: string): number {
  return haystack.split(needle).length - 1;
}

describe('booking shell', () => {
  it('names the brand once in the footer, with Terms and Privacy', () => {
    const page = text(recorded('landing'));

    expect(count(page, 'Powered by')).toBe(1);
    expect(page).toContain('Terms');
    expect(page).toContain('Privacy');
  });

  it('says how many locations when none is chosen yet', () => {
    expect(text(recorded('landing'))).toContain('Available at 2 locations');
  });
});

describe('landing', () => {
  it('says booking is quick', () => {
    expect(text(recorded('landing'))).toContain('Booking takes about two minutes.');
  });

  it('says when a choice has no online time', () => {
    expect(text(withProps('landing', { typeNext: { new: null, returning: 'Today, 6:30 PM' } }))).toContain('No online times available');
  });

  it('shows the pause on the new patient choice', () => {
    const paused = text(withProps('landing', { newPaused: true }));

    expect(paused).toContain('Not accepting new requests right now');
    expect(paused).toContain('The clinic has many requests waiting.');
  });
});

describe('status screens', () => {
  it('closed and inactive have their own titles', () => {
    expect(text(recorded('closed'))).toContain('Online booking is off for now');
    expect(text(recorded('inactive'))).toContain('This link is no longer active');
  });

  it.each([
    ['rate_limited', 'Too many attempts'],
    ['blocked', 'Online booking is not available for this number. Please contact the clinic directly.'],
    ['pending_limit', 'You already have a request waiting'],
    ['link_paused', 'Not accepting new requests right now'],
    ['closed', 'Not accepting online bookings'],
  ])('notice %s says so', (kind, title) => {
    expect(text(withProps('notice', { kind }))).toContain(title);
  });
});

describe('steps', () => {
  it('shows Step N of M with a Back link', () => {
    const time = text(recorded('time'));

    expect(time).toContain('Step 2 of 4');
    expect(time).toContain('Back');
  });
});

describe('time', () => {
  it('shows the zone and the session length once', () => {
    const time = text(recorded('time'));

    expect(count(time, 'Times are in Beirut time.')).toBe(1);
    expect(count(time, 'Session length: 60 min')).toBe(1);
  });

  it('says no times are left that day and offers the next day', () => {
    const empty = text(withProps('time', { grouped: {} }));

    expect(empty).toContain('No times left this day. Try another day.');
    expect(empty).toContain('Next available day: Thursday 5 November');
  });
});

describe('details', () => {
  it('asks a new patient for the name, without a child hint for self', () => {
    const details = text(recorded('details-new'));

    expect(details).toContain('Full name');
    expect(details).not.toContain("Booking for a child? Enter the child's name.");
    expect(details).not.toContain("We'll send a code on WhatsApp.");
  });

  it('with codes on, says a code comes on WhatsApp', () => {
    const details = text(recorded('details-otp'));

    expect(details).toContain("We'll send a code on WhatsApp.");
    expect(details).toContain('Send code');
  });

  it('after a miss: try again, or continue as a new patient', () => {
    const miss = text(recorded('details-nomatch'));

    expect(miss).toContain("We couldn't find a file with these details.");
    expect(miss).toContain('Check your mobile number and booking code and try again. No booking code yet? Ask your therapist for an activation link, or continue as a new patient.');
    expect(miss).toContain('Try again');
    expect(miss).toContain('Continue as a new patient');
  });

  it('when locked: only continue as a new patient or contact the clinic', () => {
    const locked = text(withProps('details-nomatch', { locked: true }));

    expect(locked).toContain('Please continue as a new patient or contact the clinic.');
    expect(locked).not.toContain('Try again');
  });
});

describe('review and done', () => {
  it('review asks for the policy consent and sends the request', () => {
    const review = text(recorded('review'));

    expect(review).toContain('I agree to the cancellation policy');
    expect(review).toContain('Send request');
  });

  it('done (pending) says the clinic confirms, with the link to keep and the clinic buttons', () => {
    const done = text(recorded('done-pending'));

    expect(done).toContain('The clinic will contact you to confirm the time.');
    expect(done).toContain('Manage your booking');
    expect(done).toContain('Save this link to check or cancel your booking.');
    expect(done).toContain('WhatsApp the clinic');
  });

  it('done names the location once with its directions link', () => {
    const payload = recorded('done-pending');
    const summary = payload.props.summary as Record<string, unknown>;
    summary.location = { id: '1', name: 'Hamra Clinic', address: 'Hamra Street 5, Beirut' };
    const done = text(payload);

    expect(count(done, 'Hamra Clinic')).toBe(1);
    expect(count(done, 'Get directions')).toBe(1);
  });
});

describe('taken', () => {
  it('offers other times with the session length', () => {
    const taken = text(recorded('taken'));

    expect(taken).toContain('This time was just taken');
    expect(taken).toContain('Session length: 60 min');
  });

  it('with nothing free: pick another day or contact the clinic', () => {
    const none = text(withProps('taken', { slots: [] }));

    expect(none).toContain('There are no other free times in the coming days.');
    expect(none).toContain('Please pick another day or contact the clinic.');
  });
});

describe('Arabic', () => {
  it.each([
    'landing', 'location', 'time', 'details-new', 'details-otp', 'details-returning', 'details-nomatch', 'code',
    'review', 'done-pending', 'done-confirmed', 'taken', 'notice', 'closed', 'inactive',
  ])('%s is Arabic with no raw translation key', (name) => {
    const page = text(recorded(name, 'ar'));

    expect(page).toMatch(/\p{Script=Arabic}{3,}/u);
    expect(page).not.toMatch(/booking\.[a-z_]+\.[a-z_]+/);
  });

  it('draws the miss and the taken screen in Arabic', () => {
    expect(text(recorded('details-nomatch', 'ar'))).toContain('لم نجد ملفاً بهذه البيانات.');

    const taken = text(recorded('taken', 'ar'));
    expect(taken).toContain('تم حجز هذا الوقت للتو');
    // Western digits across the booking flow (main.tsx sets numerals=latn for the booking portal).
    expect(taken).toContain('مدة الجلسة: 60 دقيقة');
  });
});
