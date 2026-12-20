// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { renderPage } from '@/test/renderPage';
import { AppointmentStatusPill, AppointmentTypeBadge, LocationChip, PaymentPill } from './Pill';

describe('Pill', () => {
  it('keeps the status pill and type badge data attributes', async () => {
    const page = await renderPage(
      <>
        <AppointmentStatusPill status="missed">Missed</AppointmentStatusPill>
        <AppointmentTypeBadge type="follow-up">Follow-up</AppointmentTypeBadge>
      </>,
      { panel: null },
    );

    expect(page.root.querySelector('[data-slot="appointment-status"]')?.getAttribute('data-status')).toBe('missed');
    expect(page.root.querySelector('[data-slot="appointment-type"]')?.getAttribute('data-type')).toBe('follow-up');
  });

  it('draws a different glyph for a clinic and a private location', async () => {
    const page = await renderPage(
      <>
        <LocationChip kind="clinic">Main clinic</LocationChip>
        <LocationChip kind="private">Home visit</LocationChip>
      </>,
      { panel: null },
    );
    const clinic = page.root.querySelector('[data-kind="clinic"] svg');
    const home = page.root.querySelector('[data-kind="private"] svg');

    expect(clinic?.getAttribute('class')).toContain('lucide-building-2');
    expect(home?.getAttribute('class')).toContain('lucide-house');
    expect(clinic?.getAttribute('aria-hidden')).toBe('true');
  });

  it('draws the session and day payment pills by size', async () => {
    const page = await renderPage(
      <>
        <PaymentPill paid>Paid</PaymentPill>
        <PaymentPill paid={false} size="day" title="Fees: $40">Not paid</PaymentPill>
      </>,
      { panel: null },
    );
    const pills = page.root.querySelectorAll('[data-slot="payment-pill"]');

    expect(pills[0]?.className).toContain('bg-payment-paid');
    expect(pills[0]?.className).toContain('rounded-[20px]');
    expect(pills[1]?.className).toContain('bg-appt-day-unpaid');
    expect(pills[1]?.getAttribute('title')).toBe('Fees: $40');
  });
});
