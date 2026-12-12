import { useState, type ReactNode } from 'react';
import { ChevronRightIcon, MapPinIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { cn } from '@/lib/cn';
import { bookingChoiceClass, bookingChoiceStretchClass, bookingPillClass, bookingTapLinkClass } from '@/lib/booking/classes';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, Place, Progress } from '@/lib/booking/types';
import { BookingProgress } from '../../../shells/booking/BookingHeading';
import { ErrorSummary } from './parts';

export interface LocationRow {
  location: Place;
  nextDate: string | null;
  nextTime: string | null;
  nextText: string | null;
}

export interface LocationProps extends BookingProps {
  slug: string;
  progress: Progress;
  rows: LocationRow[];
  directions: Record<string, string | null>;
  selected: number | null;
  soonestId: number | string | null;
}

/** Which location. Choosing one goes straight on. */
export function LocationScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  const props = payload.props as LocationProps;
  const [picked, setPicked] = useState<number | string | null>(null);

  return (
    <div className="w-full" data-screen="location">
      <BookingProgress progress={props.progress} title={t('booking.location.title')} />
      <ErrorSummary props={props} />
      <div className="grid gap-3" aria-busy={pending ? 'true' : undefined} data-choices>
        {props.rows.map(({ location, nextDate, nextText }) => {
          const open = nextDate !== null;
          const chosen = open && props.selected !== null && String(props.selected) === String(location.id);
          const directions = props.directions?.[String(location.id)] ?? null;
          const hasAddress = location.address.trim() !== '';
          const described = (hasAddress ? `loc-${location.id}-address ` : '') + `loc-${location.id}-next`;

          return (
            <div
              key={location.id}
              className={bookingChoiceClass('flex-col gap-1 p-4 pe-12 sm:py-5 sm:ps-5')}
              data-picked={picked === location.id ? '' : undefined}
              data-chosen={chosen ? 'true' : 'false'}
              data-location-row
              data-location-closed={open ? undefined : ''}
            >
              <button
                type="button"
                className={cn(bookingChoiceStretchClass, 'cursor-pointer border-0 bg-transparent p-0 text-start text-lg font-bold text-inherit disabled:cursor-not-allowed')}
                disabled={!open}
                aria-describedby={described}
                aria-pressed={chosen}
                data-location-choice
                onClick={() => {
                  if (!pending) {
                    setPicked(location.id);
                    void submit(`/book/${props.slug}/location`, { location_id: location.id });
                  }
                }}
              >
                <span className="inline-flex flex-wrap items-center gap-1.5">
                  <MapPinIcon className="size-5 flex-none text-tl-primary" aria-hidden="true" />
                  {location.name}
                  {chosen ? <span className="sr-only">, {t('booking.location.chosen')}</span> : null}
                  {String(props.soonestId) === String(location.id) ? (
                    <span className={cn(bookingPillClass, 'px-2.5 py-0.5 text-xs font-bold')} data-soonest>
                      {t('booking.location.soonest')}
                    </span>
                  ) : null}
                </span>
              </button>
              {open ? (
                <ChevronRightIcon className="pointer-events-none absolute end-4 top-1/2 size-5 -translate-y-1/2 text-tl-muted rtl:rotate-180" aria-hidden="true" />
              ) : null}
              {hasAddress ? (
                <span className="text-sm text-tl-muted" id={`loc-${location.id}-address`}>
                  {location.address}
                </span>
              ) : null}
              <span id={`loc-${location.id}-next`} className={open ? 'text-sm font-semibold text-tl-green-dark' : 'text-sm text-tl-muted'} data-next>
                {open ? t('booking.location.next_available', { when: nextText ?? '' }) : t('booking.location.none')}
              </span>
              {directions ? (
                <a
                  className={cn(bookingTapLinkClass, 'relative z-10 -mt-1 -mb-3 w-fit text-sm font-semibold')}
                  href={directions}
                  rel="noopener noreferrer"
                  target="_blank"
                  aria-label={t('booking.get_directions_to', { name: location.name })}
                >
                  {t('booking.get_directions')}
                </a>
              ) : null}
            </div>
          );
        })}
      </div>
    </div>
  );
}
