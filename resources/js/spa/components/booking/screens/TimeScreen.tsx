import { useRef, useState, type ReactNode } from 'react';
import { CalendarDaysIcon, ChevronDownIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { cn } from '@/lib/cn';
import { bookingAlertClass, bookingButtonClass, bookingChipClass, bookingChipInputClass, bookingChipsClass, bookingMetaClass, bookingPartClass } from '@/lib/booking/classes';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, DayLabel, Progress, Slot } from '@/lib/booking/types';
import { BookingProgress } from '@/shells/booking/BookingHeading';
import { BookingCalendar, type CalendarMonth } from '../../../shells/booking/BookingCalendar';
import { BusySection } from '../../../shells/booking/BusySection';
import { BookingActionBar } from '../../../shells/booking/BookingActionBar';
import { BookingContinueNote } from '../../../shells/booking/BookingContinueNote';
import { BookingSlotCheck } from '../../../shells/booking/BookingSlotCheck';
import { ErrorSummary } from './parts';
import { StatusPage } from './StatusScreen';

export interface TimeProps extends BookingProps {
  slug: string;
  progress: Progress;
  calendar: CalendarMonth;
  date: string | null;
  dateCarbon: DayLabel | null;
  /** "Wed 4 Nov": the day on the bar's one line. */
  dateShort?: string | null;
  /** How many days ahead the clinic takes bookings. */
  horizonDays?: number;
  grouped: Partial<Record<'morning' | 'afternoon' | 'evening', Slot[]>>;
  selectedTime: string | null;
  nextDate: { date: string; carbon: DayLabel; month: string } | null;
  duration: number;
  zoneLabel: string;
  hasAny: boolean;
  notice: string | null;
}

const PARTS = ['morning', 'afternoon', 'evening'] as const;

/** The times of the picked day (partials/times): grouped by part of the day, then Continue. */
function Times({ props }: { props: TimeProps }): ReactNode {
  const { t } = useT();
  const { submit, pending, go, loadTimes } = useBookingActions();
  const [time, setTime] = useState(props.selectedTime ?? '');
  const [synced, setSynced] = useState({ date: props.date, selectedTime: props.selectedTime });
  const any = PARTS.some((part) => (props.grouped?.[part] ?? []).length > 0);

  if (synced.date !== props.date || synced.selectedTime !== props.selectedTime) {
    setSynced({ date: props.date, selectedTime: props.selectedTime });
    setTime(props.selectedTime ?? '');
  }

  const picked = time === '' ? null : (PARTS.flatMap((part) => props.grouped?.[part] ?? []).find((slot) => slot.start_time === time) ?? null);
  const next = props.nextDate;
  const nextHref = next ? `/book/${props.slug}/time?date=${next.date}&month=${next.month}` : '';
  const nextInMonth = next !== null && props.calendar.weeks.flat().some((day) => day.date === next.date && day.inMonth && day.open);

  return (
    <section className="scroll-mt-4" aria-labelledby="times-title" data-times>
      <h2 id="times-title" className="mt-0 mb-1 text-lg font-bold">
        {props.dateCarbon ? t('booking.time.available_on', { date: props.dateCarbon.day }) : t('booking.time.available_title')}
      </h2>
      {props.dateCarbon ? (
        <p className={bookingMetaClass}>
          <span>{t('booking.time.session', { minutes: t('booking.minutes', { count: props.duration }) })}</span>
          <span>{t('booking.zone_hint', { zone: props.zoneLabel })}</span>
        </p>
      ) : null}

      {!any ? (
        <div className={bookingAlertClass('warn', 'mt-2')} role="status" data-no-slots>
          <p className="m-0 font-semibold">{props.dateCarbon ? t('booking.time.no_slots') : t('booking.time.no_slots_month')}</p>
          {next ? (
            <p className="mt-3 mb-0">
              <a
                className={bookingButtonClass('secondary')}
                href={nextHref}
                data-next-day={next.date}
                onClick={(event) => {
                  event.preventDefault();
                  if (nextInMonth) {
                    void loadTimes(next.date, next.month);
                  } else {
                    go(nextHref);
                  }
                }}
              >
                {t('booking.time.next_day', { date: next.carbon.day })}
              </a>
            </p>
          ) : null}
        </div>
      ) : (
        <>
          {PARTS.map((part) => {
            const slots = props.grouped?.[part] ?? [];

            return slots.length > 0 ? (
              <fieldset key={part} className="m-0 mt-5 border-0 p-0" data-part={part}>
                <legend className={cn(bookingPartClass, 'w-full')}>{t(`booking.time.${part}`)}</legend>
                <div className={bookingChipsClass}>
                  {slots.map((slot) => (
                    <label key={slot.start_time} className={bookingChipClass}>
                      <input
                        className={bookingChipInputClass}
                        type="radio"
                        data-slot
                        name="time"
                        value={slot.start_time}
                        checked={time === slot.start_time}
                        onChange={() => setTime(slot.start_time)}
                      />
                      {time === slot.start_time ? <BookingSlotCheck /> : null}
                      <span>{slot.label}</span>
                    </label>
                  ))}
                </div>
              </fieldset>
            ) : null;
          })}
          <BookingActionBar sticky={picked !== null}>
            <BookingContinueNote picked={picked !== null}>
              {picked
                ? t('booking.time.chosen', { day: props.dateShort ?? props.dateCarbon?.day ?? '', time: picked.label, duration: t('booking.minutes', { count: picked.duration_min }) })
                : t('booking.time.pick_hint')}
            </BookingContinueNote>
            <button
              type="button"
              className={bookingButtonClass('primary')}
              disabled={picked === null}
              aria-disabled={picked === null ? 'true' : undefined}
              aria-busy={pending ? 'true' : undefined}
              onClick={() => picked && void submit(`/book/${props.slug}/time`, { date: props.date, time })}
              data-continue
            >
              {t('booking.continue')}
            </button>
          </BookingActionBar>
        </>
      )}
    </section>
  );
}

/** Pick a day and a time. */
export function TimeScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { loadTimes, timesLoading, go } = useBookingActions();
  const props = payload.props as TimeProps;
  const firstDate = useRef(props.date);
  const [expanded, setExpanded] = useState(!props.date);
  const calendarToggle = useRef<HTMLButtonElement>(null);
  const days = props.calendar.weeks.flat().filter((day) => day.inMonth && day.open);
  const selected = days.findIndex((day) => day.date === props.date);
  const start = Math.max(0, Math.min(selected - 1, days.length - 3));
  const pickDay = (date: string) => {
    if (expanded) calendarToggle.current?.focus({ preventScroll: true });
    setExpanded(false);
    if (date !== props.date || timesLoading) void loadTimes(date, props.calendar.month);
  };
  // The replaced times are not a live region, so this line says what is loading, then what loaded.
  const said = timesLoading
    ? t('booking.time.loading')
    : props.date !== firstDate.current && props.dateCarbon
      ? t('booking.time.available_on', { date: props.dateCarbon.day })
      : '';

  return (
    <div className="w-full" data-screen="time">
      <BookingProgress progress={props.progress} title={t('booking.time.title')} />
      <ErrorSummary props={props} />
      {props.notice ? (
        <div className={bookingAlertClass('warn')} role="status" data-booking-notice>
          {props.notice}
        </div>
      ) : null}
      {!props.hasAny ? (
        <StatusPage icon="clock" title={t('booking.time.no_days')} lead={t('booking.time.no_days_next')} props={props} />
      ) : (
        <div className="grid min-w-0 gap-5">
          <div className="grid gap-2">
            <div className="flex items-center justify-between gap-2">
              <span className="font-bold">{expanded ? props.dateShort : props.calendar.label}</span>
              <button
                type="button"
                ref={calendarToggle}
                className="inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-sm font-bold text-tl-primary hover:bg-tl-tint"
                aria-expanded={expanded}
                aria-controls="booking-month"
                onClick={() => setExpanded(!expanded)}
              >
                <CalendarDaysIcon className="size-4" aria-hidden="true" />
                {t(expanded ? 'booking.time.close_calendar' : 'booking.time.choose_date')}
                <ChevronDownIcon className={cn('size-4', expanded && 'rotate-180')} aria-hidden="true" />
              </button>
            </div>
            {!expanded && days.length > 0 ? (
              <div className="grid grid-cols-3 gap-2">
                {days.slice(start, start + 3).map((day) => (
                  <button
                    type="button"
                    key={day.date}
                    data-quick-date={day.date}
                    aria-label={day.label}
                    aria-pressed={day.date === props.date}
                    className="flex min-h-16 flex-col items-center justify-center rounded-brand-control border border-tl-line bg-tl-surface text-sm font-semibold hover:border-tl-primary aria-pressed:border-tl-primary aria-pressed:bg-tl-primary aria-pressed:text-tl-surface"
                    onClick={() => pickDay(day.date)}
                  >
                    {props.calendar.weekdays[(new Date(day.date).getUTCDay() + 6) % 7]}
                    <span className="text-lg leading-tight font-bold">{day.day}</span>
                  </button>
                ))}
              </div>
            ) : null}
            <div id="booking-month" hidden={!expanded}>
              <BookingCalendar
                key={props.calendar.month}
                calendar={props.calendar}
                slug={props.slug}
                picked={props.date}
                horizonDays={props.horizonDays}
                onPick={pickDay}
                onMonth={go}
              />
            </div>
          </div>
          <p className="sr-only" role="status" aria-live="polite" data-times-status>
            {said}
          </p>
          <BusySection busy={timesLoading} label={t('booking.time.loading')}>
            <Times props={props} />
          </BusySection>
        </div>
      )}
    </div>
  );
}
