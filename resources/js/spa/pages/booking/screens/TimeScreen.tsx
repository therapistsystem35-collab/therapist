import { useRef, useState, type ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, DayLabel, Progress, Slot } from '@/lib/booking/types';
import { BookingProgress } from '../../../shells/booking/BookingHeading';
import { BookingCalendar, type CalendarMonth } from '../../../shells/booking/BookingCalendar';
import { BusySection } from '../../../shells/booking/BusySection';
import { BookingActionBar } from '../../../shells/booking/BookingActionBar';
import { ErrorSummary } from './parts';
import { StatusPage } from './StatusScreen';

export interface TimeProps extends BookingProps {
  slug: string;
  progress: Progress;
  calendar: CalendarMonth;
  date: string | null;
  dateCarbon: DayLabel | null;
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

  const next = props.nextDate;
  const nextHref = next ? `/book/${props.slug}/time?date=${next.date}&month=${next.month}` : '';
  const nextInMonth = next !== null && props.calendar.weeks.flat().some((day) => day.date === next.date && day.inMonth && day.open);

  return (
    <section className="tlb-times scroll-mt-4" aria-labelledby="times-title" data-times>
      <h2 id="times-title" className="mt-0 mb-1 text-lg font-bold">
        {props.dateCarbon ? t('booking.time.available_on', { date: props.dateCarbon.day }) : t('booking.time.available_title')}
      </h2>
      {props.dateCarbon ? (
        <p className="mt-0 mb-4 text-sm text-tl-muted">
          <span className="block">{t('booking.time.session', { minutes: t('booking.minutes', { count: props.duration }) })}</span>
          <span className="block">{t('booking.zone_hint', { zone: props.zoneLabel })}</span>
        </p>
      ) : null}

      {!any ? (
        <div className="tlb-alert tlb-alert--warn mt-2" role="status" data-no-slots>
          <p className="m-0 font-semibold">{props.dateCarbon ? t('booking.time.no_slots') : t('booking.time.no_slots_month')}</p>
          {next ? (
            <p className="mt-3 mb-0">
              <a
                className="tlb-btn tlb-btn--secondary"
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
              <fieldset key={part} className="m-0 mb-4 border-0 p-0" data-part={part}>
                <legend className="mb-2 p-0 text-[0.95rem] font-semibold text-tl-muted">{t(`booking.time.${part}`)}</legend>
                <div className="tlb-chips">
                  {slots.map((slot) => (
                    <label key={slot.start_time} className="tlb-chip">
                      <input
                        type="radio"
                        data-slot
                        name="time"
                        value={slot.start_time}
                        checked={time === slot.start_time}
                        onChange={() => setTime(slot.start_time)}
                      />
                      <span>{slot.label}</span>
                    </label>
                  ))}
                </div>
              </fieldset>
            ) : null;
          })}
          <BookingActionBar className="tlb-continue">
            <button
              type="button"
              className="tlb-btn tlb-btn--primary"
              disabled={time === ''}
              aria-busy={pending ? 'true' : undefined}
              onClick={() => void submit(`/book/${props.slug}/time`, { date: props.date, time })}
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
        <div className="tlb-alert tlb-alert--warn" role="status" data-booking-notice>
          {props.notice}
        </div>
      ) : null}
      {!props.hasAny ? (
        <StatusPage icon="clock" title={t('booking.time.no_days')} lead={t('booking.time.no_days_next')} props={props} />
      ) : (
        <div className="grid gap-8">
          <BookingCalendar
            calendar={props.calendar}
            slug={props.slug}
            picked={props.date}
            onPick={(date) => void loadTimes(date, props.calendar.month)}
            onMonth={go}
          />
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
