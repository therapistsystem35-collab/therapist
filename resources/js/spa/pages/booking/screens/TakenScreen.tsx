import { useState, type ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
import { cn } from '@/lib/cn';
import { bookingButtonClass, bookingChipClass, bookingChipInputClass, bookingChipsClass, bookingMetaClass, bookingPartClass } from '@/lib/booking/classes';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, Slot } from '@/lib/booking/types';
import { BOOKING_H1 } from '../../../shells/booking/BookingHeading';
import { BookingActionBar } from '../../../shells/booking/BookingActionBar';
import { PhoneButtons, useInPlace } from './parts';

export interface TakenProps extends BookingProps {
  slug: string;
  slots: Slot[];
  slotDays: Record<string, string>;
  duration: number;
  zoneLabel: string;
}

/** The asked day first, nearest time first, then the next days: in the order the server sent them. */
function byDay(slots: Slot[]): Array<[string, Slot[]]> {
  const days = new Map<string, Slot[]>();
  for (const slot of slots) {
    days.set(slot.date, [...(days.get(slot.date) ?? []), slot]);
  }

  return [...days.entries()];
}

/** "This time was just taken": the nearest free times instead. */
export function TakenScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  const inPlace = useInPlace();
  const props = payload.props as TakenProps;
  const [slot, setSlot] = useState('');
  const other = `/book/${props.slug}/time`;

  return (
    <div className="w-full" data-screen="taken">
      <h1 className={cn(BOOKING_H1, 'mt-0 mb-2')}>{t('booking.taken.title')}</h1>

      {props.slots.length > 0 ? (
        <>
          <p className="mt-0 mb-2 text-base text-tl-muted">{t('booking.taken.lead')}</p>
          <p className={cn(bookingMetaClass, 'mb-6')} data-taken-facts>
            <span>{t('booking.time.session', { minutes: t('booking.minutes', { count: props.duration }) })}</span>
            <span>{t('booking.zone_hint', { zone: props.zoneLabel })}</span>
          </p>
          {byDay(props.slots).map(([date, slots]) => (
            <fieldset key={date} className="m-0 mt-5 border-0 p-0" data-taken-day={date}>
              <legend className={cn(bookingPartClass, 'w-full')}>{props.slotDays?.[date] ?? date}</legend>
              <div className={bookingChipsClass}>
                {slots.map((item) => {
                  const value = `${item.date}|${item.start_time}`;

                  return (
                    <label key={value} className={bookingChipClass}>
                      <input className={bookingChipInputClass} type="radio" data-slot name="slot" value={value} checked={slot === value} onChange={() => setSlot(value)} />
                      <span>{item.label}</span>
                    </label>
                  );
                })}
              </div>
            </fieldset>
          ))}
          <BookingActionBar>
            <button
              type="button"
              className={bookingButtonClass('primary')}
              disabled={slot === ''}
              aria-busy={pending ? 'true' : undefined}
              onClick={() => void submit(`/book/${props.slug}/time`, { slot })}
              data-continue
            >
              {t('booking.continue')}
            </button>
          </BookingActionBar>
        </>
      ) : (
        <>
          <p className="mt-0 mb-6 text-base text-tl-muted">{t('booking.taken.none')}</p>
          <PhoneButtons props={props} quiet />
        </>
      )}

      <p className="mt-5 mb-0">
        <a className={bookingButtonClass('secondary')} href={other} onClick={inPlace(other)}>
          {t('booking.taken.pick_other_day')}
        </a>
      </p>
    </div>
  );
}
