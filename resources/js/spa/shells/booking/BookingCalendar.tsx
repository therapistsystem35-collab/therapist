import { useRef, useState, type KeyboardEvent, type MouseEvent } from 'react';
import { ChevronLeftIcon, ChevronRightIcon } from '@/components/common/icons';
import { useLocale, useT } from '@/lib/i18n/I18nProvider';
import { nextOpenDay } from '@/lib/booking/calendar';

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

const DAY = 'flex h-11 min-w-11 items-center justify-center rounded-md text-sm tabular-nums';

/**
 * The month of the time step (partials/calendar): Monday first, open days are links. The month is one
 * tab stop; the arrow keys move between open days, Home and End to the first and last. A plain click
 * loads that day's times in place (`onPick`); a modified click follows the link.
 */
export function BookingCalendar({
  calendar,
  slug,
  picked,
  onPick,
  onMonth,
}: {
  calendar: CalendarMonth;
  slug: string;
  picked: string | null;
  onPick: (date: string) => void;
  onMonth: (href: string) => void;
}) {
  const { t } = useT();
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
    const glyph = icon === 'prev' ? <ChevronLeftIcon aria-hidden="true" /> : <ChevronRightIcon aria-hidden="true" />;
    const box = 'flex size-11 items-center justify-center rounded-md border border-border rtl:[&_svg]:rotate-180';

    return href ? (
      <a
        className={`${box} text-primary hover:bg-muted`}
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
      <span className={`${box} text-muted-foreground opacity-50`} aria-disabled="true" aria-label={label} role="link" data-cal-nav={icon}>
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
      <table ref={grid} className="w-full table-fixed border-separate border-spacing-y-1 text-center max-[359px]:-mx-7 max-[359px]:w-[calc(100%+3.5rem)] max-[359px]:max-w-none" aria-label={calendar.label} aria-describedby="cal-keys-hint" onKeyDown={keys}>
        <thead>
          <tr>
            {calendar.weekdays.map((weekday) => (
              <th key={weekday} scope="col" className="pb-1.5 text-xs font-semibold text-muted-foreground">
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
                    <span className={DAY} aria-hidden="true" />
                  ) : day.open ? (
                    <a
                      className={`${DAY} mx-auto font-semibold ${day.date === picked ? 'bg-primary text-primary-foreground' : 'bg-primary/12 text-primary hover:bg-primary/20'} ${day.today ? 'underline underline-offset-4' : ''}`}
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
                    <span className={`${DAY} mx-auto border border-dashed border-border text-muted-foreground`} data-day-beyond={day.date}>
                      {day.day}
                      <span className="sr-only">, {t('booking.time.day_beyond')}</span>
                    </span>
                  ) : (
                    <span className={`${DAY} mx-auto text-muted-foreground ${day.past ? 'line-through opacity-60' : ''} ${day.today ? 'underline underline-offset-4' : ''}`} data-day-off={day.date}>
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
      <p className="mt-2 mb-0 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-xs leading-5 text-muted-foreground" aria-hidden="true">
        <span className="inline-flex items-center gap-2">
          <span className="flex size-6 items-center justify-center rounded bg-primary/12 text-[0.7rem] font-semibold text-primary">12</span>
          {t('booking.time.legend_open')}
        </span>
        {calendar.hasBeyond ? (
          <span className="inline-flex items-center gap-2">
            <span className="flex size-6 items-center justify-center rounded border border-dashed border-border text-[0.7rem]">28</span>
            {t('booking.time.legend_beyond')}
          </span>
        ) : null}
        <span className="inline-flex items-center gap-2">
          <span className="inline-block size-1.5 rounded-full bg-muted-foreground" />
          {t('booking.time.legend_today')}
        </span>
      </p>
    </section>
  );
}
