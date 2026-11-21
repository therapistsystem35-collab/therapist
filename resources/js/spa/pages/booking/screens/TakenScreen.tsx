import { useState, type ReactNode } from 'react';
import { useT } from '@/lib/i18n/I18nProvider';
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
      <h1 className={`mt-0 mb-2 ${BOOKING_H1}`}>{t('booking.taken.title')}</h1>

      {props.slots.length > 0 ? (
        <>
          <p className="mt-0 mb-2 text-tl-muted">{t('booking.taken.lead')}</p>
          <p className="mt-0 mb-5 text-sm text-tl-muted" data-taken-facts>
            <span className="block">{t('booking.time.session', { minutes: t('booking.minutes', { count: props.duration }) })}</span>
            <span className="block">{t('booking.zone_hint', { zone: props.zoneLabel })}</span>
          </p>
          {byDay(props.slots).map(([date, slots]) => (
            <fieldset key={date} className="m-0 mb-4 border-0 p-0" data-taken-day={date}>
              <legend className="mb-2 p-0 text-[0.95rem] font-semibold text-tl-muted">{props.slotDays?.[date] ?? date}</legend>
              <div className="tlb-chips">
                {slots.map((item) => {
                  const value = `${item.date}|${item.start_time}`;

                  return (
                    <label key={value} className="tlb-chip">
                      <input type="radio" data-slot name="slot" value={value} checked={slot === value} onChange={() => setSlot(value)} />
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
              className="tlb-btn tlb-btn--primary"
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
          <p className="mt-0 mb-5 text-tl-muted">{t('booking.taken.none')}</p>
          <PhoneButtons props={props} quiet />
        </>
      )}

      <p className="mt-5 mb-0">
        <a className="tlb-btn tlb-btn--secondary" href={other} onClick={inPlace(other)}>
          {t('booking.taken.pick_other_day')}
        </a>
      </p>
    </div>
  );
}
