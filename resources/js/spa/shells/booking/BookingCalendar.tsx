import { useRef, useState, type KeyboardEvent, type MouseEvent } from 'react';
import { ChevronLeftIcon, ChevronRightIcon } from '@/components/common/icons';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import { nextOpenDay } from '@/lib/booking/calendar';
import { cn } from '@/lib/cn';
import { bookingCalGridClass, bookingCalNavClass, bookingDayClass, bookingSwatchClass } from '@/lib/booking/classes';

export interface CalendarDay {
  date: string;
  day: number;
  inMonth: boolean;
  open: boolean;
  today: boolean;
  past: boolean;
  beyond: boolean;
  selected: boolean;
  label: string;
}

export interface CalendarMonth {
  label: string;
  hasBeyond: boolean;
  month: string;
  prev: string | null;
  next: string | null;
  weekdays: string[];
  weeks: CalendarDay[][];
}

/**
 * The month of the time step (partials/calendar): Monday first, open days are links. The month is one
 * tab stop; the arrow keys move between open days, Home and End to the first and last. A plain click
 * loads that day's times in place (`onPick`); a modified click follows the link.
 */
export function BookingCalendar({
  calendar,
  slug,
  picked,
  horizonDays,
  onPick,
  onMonth,
}: {
  calendar: CalendarMonth;
  slug: string;
  picked: string | null;
  /** Days ahead the clinic takes bookings; said under the last bookable month. */
  horizonDays?: number;
  onPick: (date: string) => void;
  onMonth: (href: string) => void;
}) {
  const { t, tChoice } = useT();
  const { dir } = useLocale();
  const openDays = calendar.weeks.flat().filter((day) => day.inMonth && day.open).map((day) => day.date);
  const [focusDay, setFocusDay] = useState<string | null>(picked && openDays.includes(picked) ? picked : (openDays[0] ?? null));
  const grid = useRef<HTMLTableElement>(null);
  const timeUrl = (query: string) => `/book/${slug}/time?${query}`;

  const keys = (event: KeyboardEvent<HTMLTableElement>) => {
    const current = (event.target as HTMLElement).closest<HTMLElement>('[data-cal-day]')?.dataset.calDay;
    if (!current || event.altKey || event.ctrlKey || event.metaKey) {
      return;
    }

    const next = nextOpenDay(openDays, current, event.key, dir === 'rtl');
    if (next === null) {
      return;
    }

    event.preventDefault();
    if (next) {
      setFocusDay(next);
      grid.current?.querySelector<HTMLElement>(`[data-cal-day="${next}"]`)?.focus();
    }
  };

  const plain = (event: MouseEvent) => !(event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0);

  const nav = (href: string | null, label: string, icon: 'prev' | 'next') => {
    const glyph =
      icon === 'prev' ? (
        <ChevronLeftIcon className="size-5 rtl:rotate-180" aria-hidden="true" />
      ) : (
        <ChevronRightIcon className="size-5 rtl:rotate-180" aria-hidden="true" />
      );

    return href ? (
      <a
        className={bookingCalNavClass}
        href={href}
        aria-label={label}
        onClick={(event) => {
          if (plain(event)) {
            event.preventDefault();
            onMonth(href);
          }
        }}
        data-cal-nav={icon}
      >
        {glyph}
      </a>
    ) : (
      <span className={bookingCalNavClass} aria-disabled="true" aria-label={label} role="link" data-cal-nav={icon}>
        {glyph}
      </span>
    );
  };

  return (
    <section aria-label={t('booking.time.choose_date')} data-booking-calendar>
      <div className="mb-3 flex items-center justify-between gap-2">
        {nav(calendar.prev ? timeUrl(`month=${calendar.prev}`) : null, t('booking.time.prev_month'), 'prev')}
        <p className="m-0 text-base font-bold" aria-live="polite" data-cal-month={calendar.month}>
          {calendar.label}
        </p>
        {nav(calendar.next ? timeUrl(`month=${calendar.next}`) : null, t('booking.time.next_month'), 'next')}
      </div>
      <p id="cal-keys-hint" hidden>
        {t('booking.time.keys_hint')}
      </p>
      <table ref={grid} className={cn(bookingCalGridClass, 'table-fixed border-separate border-spacing-x-0 border-spacing-y-1 text-center')} aria-label={calendar.label} aria-describedby="cal-keys-hint" data-cal-grid onKeyDown={keys}>
        <thead>
          <tr>
            {calendar.weekdays.map((weekday) => (
              <th key={weekday} scope="col" className="pb-1.5 text-xs font-semibold text-tl-muted">
                {weekday}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {calendar.weeks.map((week) => (
            <tr key={week[0]?.date}>
              {week.map((day) => (
                <td key={day.date} className="p-0">
                  {!day.inMonth ? (
                    <span className={bookingDayClass('blank')} aria-hidden="true" />
                  ) : day.open ? (
                    <a
                      className={bookingDayClass('open', { today: day.today })}
                      href={timeUrl(`date=${day.date}&month=${calendar.month}`)}
                      aria-current={day.date === picked ? 'true' : undefined}
                      aria-label={day.label}
                      tabIndex={day.date === focusDay ? 0 : -1}
                      data-cal-day={day.date}
                      onClick={(event) => {
                        if (plain(event)) {
                          event.preventDefault();
                          setFocusDay(day.date);
                          onPick(day.date);
                        }
                      }}
                    >
                      {day.day}
                    </a>
                  ) : day.beyond ? (
                    <span className={bookingDayClass('beyond')} aria-disabled="true" data-day-beyond={day.date}>
                      {day.day}
                      <span className="sr-only">, {t('booking.time.day_beyond')}</span>
                    </span>
                  ) : (
                    <span className={bookingDayClass('off', { past: day.past, today: day.today })} aria-disabled="true" data-day-off={day.date}>
                      {day.day}
                      <span className="sr-only">, {t('booking.time.day_closed')}</span>
                    </span>
                  )}
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
      {calendar.next === null && horizonDays && horizonDays > 0 ? (
        <p className="mt-3 mb-0 text-sm text-tl-muted" data-cal-horizon>
          {tChoice('booking.time.horizon', horizonDays)}
        </p>
      ) : null}
      <p className="mt-3 mb-0 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-xs leading-5 text-tl-muted [word-spacing:0.2em]" aria-hidden="true">
        <span className="inline-flex items-center gap-2">
          <span className={bookingSwatchClass.open} />
          {t('booking.time.legend_open')}
        </span>
        {calendar.hasBeyond ? (
          <span className="inline-flex items-center gap-2">
            <span className={bookingSwatchClass.beyond} />
            {t('booking.time.legend_beyond')}
          </span>
        ) : null}
        <span className="inline-flex items-center gap-2">
          <span className={bookingSwatchClass.today} />
          {t('booking.time.legend_today')}
        </span>
      </p>
    </section>
  );
}
