import { useState, type ReactNode } from 'react';
import { Button, ButtonLink } from '@/components/common/Button';
import { SegmentedControl } from '@/components/common/SegmentedControl';
import { Text } from '@/components/common/Text';
import { useT } from '@/lib/i18n/I18nProvider';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, Slot } from '@/lib/booking/types';
import { BookingTitle } from '../../../shells/booking/BookingHeading';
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

/** "This time was just taken" (booking/taken.blade.php): the nearest free times instead. */
export function TakenScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  const inPlace = useInPlace();
  const props = payload.props as TakenProps;
  const [slot, setSlot] = useState('');
  const other = `/book/${props.slug}/time`;

  return (
    <div className="flex w-full flex-col gap-4" data-screen="taken">
      <BookingTitle title={t('booking.taken.title')} lead={props.slots.length > 0 ? t('booking.taken.lead') : t('booking.taken.none')} />

      {props.slots.length > 0 ? (
        <>
          <Text size="sm" tone="muted" as="div">
            <span className="flex flex-col" data-taken-facts>
              <span>{t('booking.time.session', { minutes: t('booking.minutes', { count: props.duration }) })}</span>
              <span>{t('booking.zone_hint', { zone: props.zoneLabel })}</span>
            </span>
          </Text>
          {byDay(props.slots).map(([date, slots]) => (
            <fieldset key={date} className="flex flex-col gap-2" data-taken-day={date}>
              <legend>{props.slotDays?.[date] ?? date}</legend>
              <SegmentedControl
                label={props.slotDays?.[date] ?? date}
                value={slot}
                options={slots.map((item) => ({ value: `${item.date}|${item.start_time}`, label: item.label }))}
                onChange={setSlot}
              />
            </fieldset>
          ))}
          <Button
            disabled={slot === ''}
            busy={pending}
            busyLabel={t('booking.please_wait')}
            onClick={() => void submit(`/book/${props.slug}/time`, { slot })}
            data-continue
          >
            {t('booking.continue')}
          </Button>
        </>
      ) : (
        <PhoneButtons props={props} quiet />
      )}

      <div className="flex">
        <ButtonLink to={other} variant="secondary" onClick={inPlace(other)}>
          {t('booking.taken.pick_other_day')}
        </ButtonLink>
      </div>
    </div>
  );
}
