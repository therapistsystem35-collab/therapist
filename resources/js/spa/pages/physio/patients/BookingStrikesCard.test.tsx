// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { reply, type Handler } from '@/test/api';
import { byRole, hasText, press, waitFor } from '@/test/dom';
import { renderPage } from '@/test/renderPage';
import { BookingStrikesCard } from './BookingStrikesCard';

const STRIKES = 'GET /physio/patients/p1/booking-strikes';

const open = (routes: Record<string, Handler>) => renderPage(<BookingStrikesCard patientId="p1" />, { routes });

describe('BookingStrikesCard', () => {
  it('counts the missed online bookings and resets them', async () => {
    const page = await open({ [STRIKES]: { data: { available: true, strikes: 2 } }, 'POST /physio/patients/p1/booking-strikes/reset': { data: { removed: 2 } } });
    await waitFor(() => hasText(page.root, '2 missed online bookings.'));

    await press(byRole(page.root, 'button', 'Reset no-shows'));

    await waitFor(() => page.api.calls('POST /physio/patients/p1/booking-strikes/reset').length === 1);
  });

  it('says there are none, without a reset', async () => {
    const page = await open({ [STRIKES]: { data: { available: true, strikes: 0 } } });

    await waitFor(() => hasText(page.root, 'No missed online bookings.'));
    expect(byRole(page.root, 'button', 'Reset no-shows')).toBeNull();
  });

  it('shows nothing when online booking is not available', async () => {
    const page = await open({ [STRIKES]: { data: { available: false, strikes: 0 } } });
    await waitFor(() => page.api.calls(STRIKES).length === 1);

    expect(hasText(page.root, 'Online booking')).toBe(false);
  });

  it('shows a retryable error when the count fails', async () => {
    const page = await open({ [STRIKES]: reply(500, {}) });
    await waitFor(() => byRole(page.root, 'alert'));

    page.api.on(STRIKES, { data: { available: true, strikes: 1 } });
    await press(byRole(page.root, 'button', 'Try again'));
    await waitFor(() => hasText(page.root, '1 missed online booking.'));
  });
});
