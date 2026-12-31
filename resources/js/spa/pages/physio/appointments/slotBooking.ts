import type { CalendarBookingFields } from '@/lib/api/physio/appointments';

export type SlotBooking = Pick<CalendarBookingFields, 'newDate' | 'newTimeHour' | 'newTimeMinute' | 'newTimePeriod'> & {
  newDuration?: string;
};

const twoDigits = (n: number): string => String(n).padStart(2, '0');

/**
 * The booking fields for a spot picked on the week/day grid: its day and 12-hour start time and, for a dragged
 * range, its length in minutes. The calendar runs in UTC (offset-less wall clocks), so the UTC parts are the wall time.
 */
export function slotBooking(start: Date, end: Date | null = null): SlotBooking {
  const hour24 = start.getUTCHours();
  const fields: SlotBooking = {
    newDate: `${start.getUTCFullYear()}-${twoDigits(start.getUTCMonth() + 1)}-${twoDigits(start.getUTCDate())}`,
    newTimeHour: String(hour24 % 12 === 0 ? 12 : hour24 % 12),
    newTimeMinute: twoDigits(start.getUTCMinutes()),
    newTimePeriod: hour24 < 12 ? 'AM' : 'PM',
  };
  if (end !== null) {
    fields.newDuration = String(Math.round((end.getTime() - start.getTime()) / 60_000));
  }

  return fields;
}

/** A drag may only cover time on one day: no all-day spans, and no ranges that run past midnight into the next day. */
export function isSameDayRange(span: { start: Date; end: Date; allDay: boolean }): boolean {
  if (span.allDay) {
    return false;
  }
  const lastMoment = new Date(span.end.getTime() - 1);

  return lastMoment.getUTCFullYear() === span.start.getUTCFullYear()
    && lastMoment.getUTCMonth() === span.start.getUTCMonth()
    && lastMoment.getUTCDate() === span.start.getUTCDate();
}
