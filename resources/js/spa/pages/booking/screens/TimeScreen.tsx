import { useRef, useState, type ReactNode } from 'react';
import { Alert } from '@/components/common/Alert';
import { Button, ButtonLink } from '@/components/common/Button';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Text } from '@/components/common/Text';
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
    <section className="flex flex-col gap-4" aria-labelledby="times-title" data-times>
      <div className="flex flex-col gap-1">
        <h2 id="times-title">{props.dateCarbon ? t('booking.time.available_on', { date: props.dateCarbon.day }) : t('booking.time.available_title')}</h2>
        {props.dateCarbon ? (
          <Text size="sm" tone="muted" as="div">
            <span className="flex flex-col">
              <span>{t('booking.time.session', { minutes: t('booking.minutes', { count: props.duration }) })}</span>
              <span>{t('booking.zone_hint', { zone: props.zoneLabel })}</span>
            </span>
          </Text>
        ) : null}
      </div>

      {!any ? (
        <div role="status" data-no-slots>
          <Alert tone="warning" title={props.dateCarbon ? t('booking.time.no_slots') : t('booking.time.no_slots_month')}>
            {next ? (
              <ButtonLink
                to={nextHref}
                variant="secondary"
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
              </ButtonLink>
            ) : null}
          </Alert>
        </div>
      ) : (
        <div className="flex flex-col gap-4">
          {PARTS.map((part) => {
            const slots = props.grouped?.[part] ?? [];

            return slots.length > 0 ? (
              <fieldset key={part} className="flex flex-col gap-2" data-part={part}>
                <legend>{t(`booking.time.${part}`)}</legend>
                <SegmentedControl
                  label={t(`booking.time.${part}`)}
                  value={time}
                  options={slots.map((slot) => ({ value: slot.start_time, label: slot.label }))}
                  onChange={setTime}
                />
              </fieldset>
            ) : null;
          })}
          <BookingActionBar>
            <Button
              type="button"
              disabled={time === ''}
              busy={pending}
              busyLabel={t('booking.please_wait')}
              onClick={() => void submit(`/book/${props.slug}/time`, { date: props.date, time })}
              data-continue
            >
              {t('booking.continue')}
            </Button>
          </BookingActionBar>
        </div>
      )}
    </section>
  );
}

/** Pick a day and a time (booking/time.blade.php). */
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
    <div className="flex w-full flex-col" data-screen="time">
      <BookingProgress progress={props.progress} title={t('booking.time.title')} />
      <ErrorSummary props={props} />
      {props.notice ? (
        <div role="status" data-booking-notice>
          <Alert tone="warning">{props.notice}</Alert>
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
