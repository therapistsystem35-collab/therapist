import { intlLocale } from '@/lib/dates/format';
import { normalizeLocale } from '@/lib/i18n/translator';
import type { CalendarView } from '@/lib/api/physio/appointments';

export type CalendarPeriod = { view: CalendarView; start: Date; end: Date };

const locale = () => intlLocale(normalizeLocale(typeof document !== 'undefined' ? document.documentElement.lang : null));

const format = (date: Date, options: Intl.DateTimeFormatOptions) => new Intl.DateTimeFormat(locale(), { timeZone: 'UTC', ...options }).format(date);

/**
 * The visible range for the toolbar: `label` is short ("Nov 2026", "Nov 16 – Nov 22", "Fri, Nov 20"), `full` is the
 * tooltip form with the year. `start` and `end` are the first and last visible day (FullCalendar's calendar is in UTC wall clock).
 */
export function periodLabel({ view, start, end }: CalendarPeriod): { label: string; full: string } {
  if (view === 'month') {
    return { label: format(start, { month: 'short', year: 'numeric' }), full: format(start, { month: 'long', year: 'numeric' }) };
  }
  if (view === 'week') {
    const short = { month: 'short', day: 'numeric' } as const;

    return {
      label: `${format(start, short)} – ${format(end, short)}`,
      full: `${format(start, short)} – ${format(end, { ...short, year: 'numeric' })}`,
    };
  }

  return {
    label: format(start, { weekday: 'short', month: 'short', day: 'numeric' }),
    full: format(start, { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' }),
  };
}
