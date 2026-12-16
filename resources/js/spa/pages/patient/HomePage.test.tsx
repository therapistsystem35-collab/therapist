// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { reply, type Handler } from '@/test/api';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import type { HomeRelationship, PatientHome } from '../../lib/api/patient/home';
import { HomePage } from './HomePage';

const HOME = 'GET /patient/home';

const relationship = (id: string, name: string, extra: Partial<HomeRelationship> = {}): HomeRelationship => ({
  encryptedId: id,
  status: 'approved',
  therapist: { name, type: 'Sports physio', phone: '+96170123456', phoneDisplay: '+961 70 123 456', email: 'maya@example.test' },
  isActive: true,
  caseCount: 2,
  countdownValue: null,
  countdownUnit: null,
  expired: false,
  bookingCode: 'A7K4M9QD',
  bookingFor: null,
  ...extra,
});

function home(extra: Partial<PatientHome> = {}): { data: PatientHome } {
  return {
    data: {
      guardian: null,
      notices: [],
      canBook: true,
      stats: { therapists: 1, active: 1, files: 4 },
      relationships: [relationship('enc/r1', 'Dr. Maya Saab')],
      ...extra,
    },
  };
}

const open = (routes: Record<string, Handler> = {}) =>
  renderPage(<HomePage />, { path: '/patient-dashboard', route: '/patient-dashboard/*', panel: 'patient', routes: { [HOME]: home(), ...routes } });

async function loaded(routes: Record<string, Handler> = {}) {
  const page = await open(routes);
  await waitFor(() => hasText(page.root, 'With active care'), 'the home');
  return page;
}

describe('patient HomePage', () => {
  it('shows the booking code on the care team card with a copy button (HUS-90)', async () => {
    const writeText = vi.fn(async () => undefined);
    Object.defineProperty(window.navigator, 'clipboard', { value: { writeText }, configurable: true });
    const page = await loaded();

    expect(hasText(page.root, 'Booking code')).toBe(true);
    expect(hasText(page.root, 'A7K4M9QD')).toBe(true);
    expect(hasText(page.root, "enter your phone and this code on the clinic's booking page")).toBe(true);
    await press(byRole(page.root, 'button', 'Copy booking code'));
    expect(writeText).toHaveBeenCalledWith('A7K4M9QD');
  });

  it('names the ward on a guardian card and shows no code row without a code', async () => {
    const page = await loaded({
      [HOME]: home({
        relationships: [
          relationship('r1', 'Dr. One', { bookingCode: 'C9DE4FGH', bookingFor: 'Lina' }),
          relationship('r2', 'Dr. Two', { bookingCode: null }),
        ],
      }),
    });

    expect(hasText(page.root, 'Booking code for Lina')).toBe(true);
    expect(hasText(page.root, 'C9DE4FGH')).toBe(true);
    expect(document.querySelectorAll('[data-booking-code]')).toHaveLength(1);
  });

  it('says the booking code in Arabic', async () => {
    const page = await renderPage(<HomePage />, { path: '/patient-dashboard', route: '/patient-dashboard/*', panel: 'patient', locale: 'ar', routes: { [HOME]: home() } });
    await waitFor(() => hasText(page.root, 'رمز الحجز'), 'the Arabic code label');

    expect(byRole(page.root, 'button', 'نسخ رمز الحجز')).not.toBeNull();
  });

  it('shows the counts and an approved therapist with contact links and the way into the record', async () => {
    const page = await loaded();

    expect(page.meta().title).toBe('Home');
    expect(byRole(page.root, 'img', '1 connected therapist')).not.toBeNull();
    expect(hasText(page.root, 'Therapist')).toBe(true);
    expect(hasText(page.root, '2 cases on record')).toBe(true);
    expect(byRole(page.root, 'link', /\+961 70 123 456/)?.getAttribute('href')).toBe('tel:+96170123456');
    expect(byRole(page.root, 'link', /maya@example.test/)?.getAttribute('href')).toBe('mailto:maya@example.test');

    await press(byRole(page.root, 'link', 'View treatment cases with Dr. Maya Saab'));
    expect(page.location().pathname).toBe('/patient-dashboard/therapist/enc%2Fr1');
  });

  it('uses the right plural for cases, the countdown and the counts', async () => {
    const page = await loaded({
      [HOME]: home({
        stats: { therapists: 2, active: 1, files: 1 },
        relationships: [
          relationship('r1', 'Dr. One', { caseCount: 1 }),
          relationship('r2', 'Dr. Two', { status: 'pending', countdownValue: 1, countdownUnit: 'hour', caseCount: 0 }),
        ],
      }),
    });

    expect(hasText(page.root, '1 case on record')).toBe(true);
    expect(hasText(page.root, '1 hour remaining to approve')).toBe(true);
    expect(byRole(page.root, 'img', '2 connected therapists')).not.toBeNull();
    expect(byRole(page.root, 'img', '1 total file')).not.toBeNull();
  });

  it('names a therapist without a name "Your therapist"', async () => {
    const base = relationship('enc/r1', 'x');
    const page = await loaded({ [HOME]: home({ relationships: [{ ...base, therapist: { ...base.therapist, name: null } }] }) });

    expect(byRole(page.root, 'link', 'View treatment cases with Your therapist')).not.toBeNull();
  });

  it('goes to booking only when the patient can book', async () => {
    const page = await loaded();
    await press(byRole(page.root, 'button', 'Book an appointment'));
    expect(page.location().pathname).toBe('/patient-dashboard/book-appointment');
    page.unmount();

    const noBooking = await loaded({ [HOME]: home({ canBook: false }) });
    expect(byRole(noBooking.root, 'button', 'Book an appointment')).toBeNull();
  });

  it('approves or declines a pending reports request', async () => {
    const pending = relationship('r2', 'Dr. Omar Khalil', { status: 'pending', countdownValue: 3, countdownUnit: 'day', caseCount: 0 });
    const page = await loaded({
      [HOME]: home({ relationships: [pending] }),
      'POST /patient/relationships/r2/approve': home({ relationships: [{ ...pending, status: 'approved' }] }),
      'POST /patient/relationships/r2/decline': { data: { updated: true } },
    });
    expect(hasText(page.root, 'Pending approval')).toBe(true);
    expect(hasText(page.root, '3 days remaining to approve')).toBe(true);

    await press(byRole(page.root, 'button', 'Decline'));
    await waitFor(() => page.api.calls('POST /patient/relationships/r2/decline').length === 1);

    await press(byRole(page.root, 'button', 'Approve'));
    await waitFor(() => page.api.calls('POST /patient/relationships/r2/approve').length === 1);
  });

  it('offers nothing to press on an expired, waiting or declined request', async () => {
    const page = await loaded({
      [HOME]: home({
        relationships: [
          relationship('r3', 'Dr. Expired', { status: 'pending', expired: true }),
          relationship('r4', 'Dr. Waiting', { status: 'not_applicable' }),
          relationship('r5', 'Dr. Declined', { status: 'declined' }),
        ],
      }),
    });

    expect(byRole(page.root, 'button', /^Expired$/)?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Awaiting access')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Unavailable')?.hasAttribute('disabled')).toBe(true);
    expect(byRole(page.root, 'button', 'Approve')).toBeNull();
  });

  it('shows whose account a guardian is viewing, and dismisses a care team notice', async () => {
    const page = await loaded({
      [HOME]: home({ guardian: { firstName: 'Lina' }, notices: [{ patientId: 'n1', title: 'New therapist', message: 'Dr. Maya joined your care team.' }] }),
      'POST /patient/relationships/n1/dismiss-notice': { data: { updated: true } },
    });

    expect(hasText(page.root, "Viewing: Lina's account")).toBe(true);
    expect(hasText(page.root, 'Dr. Maya joined your care team.')).toBe(true);
    await press(byRole(page.root, 'button', 'Dismiss notice'));
    await waitFor(() => page.api.calls('POST /patient/relationships/n1/dismiss-notice').length === 1);
  });

  it('says there are no reports yet without a care team, and retries a failed load', async () => {
    const empty = await loaded({ [HOME]: home({ relationships: [], stats: { therapists: 0, active: 0, files: 0 } }) });
    expect(hasText(empty.root, 'No reports yet')).toBe(true);
    empty.unmount();

    const failed = await open({ [HOME]: reply(500, {}) });
    await waitFor(() => byRole(failed.root, 'alert'));
    failed.api.on(HOME, home());
    await press(byRole(failed.root, 'button', 'Try again'));
    await waitFor(() => hasText(failed.root, 'Dr. Maya Saab'));
  });
});
