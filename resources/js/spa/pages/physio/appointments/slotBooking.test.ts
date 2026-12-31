import { describe, expect, it } from 'vitest';
import { isSameDayRange, slotBooking } from './slotBooking';

const at = (iso: string): Date => new Date(`${iso}Z`);

describe('slotBooking', () => {
  it('turns a clicked slot into its day and 12-hour start, leaving the length to the form default', () => {
    expect(slotBooking(at('2026-06-10T15:30:00'))).toEqual({
      newDate: '2026-06-10', newTimeHour: '3', newTimeMinute: '30', newTimePeriod: 'PM',
    });
  });

  it('adds the dragged length in minutes', () => {
    expect(slotBooking(at('2026-06-10T09:00:00'), at('2026-06-10T10:30:00'))).toEqual({
      newDate: '2026-06-10', newTimeHour: '9', newTimeMinute: '00', newTimePeriod: 'AM', newDuration: '90',
    });
  });

  it('writes noon as 12 PM and midnight as 12 AM', () => {
    expect(slotBooking(at('2026-06-10T12:00:00'))).toMatchObject({ newTimeHour: '12', newTimePeriod: 'PM' });
    expect(slotBooking(at('2026-06-10T00:00:00'))).toMatchObject({ newTimeHour: '12', newTimePeriod: 'AM' });
  });
});

describe('isSameDayRange', () => {
  it('allows a timed range on one day, including one ending at midnight', () => {
    expect(isSameDayRange({ start: at('2026-06-10T09:00:00'), end: at('2026-06-10T10:00:00'), allDay: false })).toBe(true);
    expect(isSameDayRange({ start: at('2026-06-10T23:00:00'), end: at('2026-06-11T00:00:00'), allDay: false })).toBe(true);
  });

  it('refuses a range across two days and an all-day span', () => {
    expect(isSameDayRange({ start: at('2026-06-10T22:00:00'), end: at('2026-06-11T01:00:00'), allDay: false })).toBe(false);
    expect(isSameDayRange({ start: at('2026-06-10T00:00:00'), end: at('2026-06-11T00:00:00'), allDay: true })).toBe(false);
  });
});
