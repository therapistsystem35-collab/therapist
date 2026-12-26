/** "2026-11-04" moved by a number of days, in the same form. */
export function shiftDate(date: string, days: number): string {
  const day = new Date(`${date}T00:00:00Z`);
  day.setUTCDate(day.getUTCDate() + days);

  return day.toISOString().slice(0, 10);
}

/**
 * The open day the arrow keys move to from `current` (open days in date order). Left and right go to the
 * open day before or after (mirrored on an Arabic page), up and down to the open day a week away or the
 * nearest one past it, Home and End to the first and last. Null for any other key.
 */
export function nextOpenDay(days: readonly string[], current: string, key: string, rtl: boolean): string | null | undefined {
  const index = days.indexOf(current);

  switch (key) {
    case 'ArrowRight':
      return days[index + (rtl ? -1 : 1)];
    case 'ArrowLeft':
      return days[index + (rtl ? 1 : -1)];
    case 'ArrowDown': {
      const target = shiftDate(current, 7);
      return days.find((day) => day >= target);
    }
    case 'ArrowUp': {
      const target = shiftDate(current, -7);
      return [...days].reverse().find((day) => day <= target);
    }
    case 'Home':
      return days[0];
    case 'End':
      return days[days.length - 1];
    default:
      return null;
  }
}

/** "m:ss" for the resend countdown. */
export function countdown(seconds: number): string {
  return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
}
