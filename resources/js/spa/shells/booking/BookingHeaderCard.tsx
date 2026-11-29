import { MapPinIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { cn } from '@/lib/cn';
import { bookingLinkClass, bookingTapLinkClass } from '@/lib/booking/classes';
import type { BookingPayload } from '@/lib/booking/types';
import { BookingLink } from './BookingLink';

/** A photo is a round avatar even when the picture has its own white or transparent background: a hairline ring on top. */
const avatarPhotoClass =
  "relative size-12 flex-none overflow-hidden rounded-full bg-tl-tint sm:size-14 after:content-[''] after:absolute after:inset-0 after:rounded-[inherit] after:shadow-tl-avatar-ring";

/** Who the patient books with, and where (the head card). */
export function BookingHeaderCard({ payload }: { payload: BookingPayload }) {
  const { t } = useT();
  const { therapist, therapistName, header } = payload.props;
  const name = therapist ? (therapistName ?? therapist.name) : t('booking.brand');
  const mode = header?.mode ?? 'auto';
  const location = header?.location ?? null;

  return (
    <section className="tlb-headcard flex flex-col gap-3" aria-label={t('booking.online_booking')} data-booking-headcard>
      <div className="flex min-w-0 items-center gap-3">
        {header?.photoUrl ? (
          <span className={avatarPhotoClass}>
            <img className="size-full origin-top scale-125 object-cover object-top" src={header.photoUrl} alt="" width={56} height={56} data-therapist-photo />
          </span>
        ) : (
          <span className="inline-flex size-12 flex-none items-center justify-center rounded-full bg-tl-blue-dark text-base font-bold text-white sm:size-14 sm:text-lg" aria-hidden="true" data-therapist-initials>
            {therapist?.initials ?? 'T'}
          </span>
        )}
        <div className="min-w-0">
          <p className="m-0 truncate text-lg leading-tight font-bold" data-therapist-name>
            {name}
          </p>
          {mode === 'chosen' && location ? (
            <p className="m-0 mt-0.5 flex min-w-0 flex-wrap items-center gap-x-3 text-sm text-tl-muted" data-header-chosen>
              <span className="inline-flex min-w-0 items-center gap-1">
                <MapPinIcon className="size-4 flex-none" aria-hidden="true" />
                <span className="truncate font-semibold text-tl-text">{location.name}</span>
              </span>
              {header?.changeUrl ? (
                <BookingLink href={header.changeUrl} className={cn(bookingLinkClass, '-my-3 inline-flex min-h-11 items-center font-semibold')}>
                  {t('booking.time.change_location')}
                </BookingLink>
              ) : null}
            </p>
          ) : mode === 'auto' && !location && (header?.locationCount ?? 0) > 1 ? (
            <p className="m-0 mt-0.5 inline-flex items-center gap-1 text-sm text-tl-muted" data-header-locations>
              <MapPinIcon className="size-4 flex-none" aria-hidden="true" />
              {t('booking.landing.locations_count', { count: header?.locationCount ?? 0 })}
            </p>
          ) : null}
        </div>
      </div>
      {mode === 'auto' && location ? (
        <div
          className="grid min-w-0 grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-2 text-sm sm:grid-cols-[auto_minmax(0,1fr)] sm:gap-x-2.5 sm:rounded-brand-control sm:border sm:border-tl-border sm:bg-tl-tint sm:px-3.5 sm:py-2.5"
          data-header-location
        >
          <MapPinIcon className="size-5 flex-none text-tl-blue sm:row-span-3 sm:self-start" aria-hidden="true" />
          <p className="m-0 truncate font-bold">{location.name}</p>
          {location.address.trim() !== '' ? <p className="m-0 hidden text-tl-muted sm:col-start-2 sm:block">{location.address}</p> : null}
          {header?.directions ? (
            <a className={cn(bookingTapLinkClass, '-my-2 font-semibold sm:col-start-2')} href={header.directions} rel="noopener noreferrer" target="_blank">
              {t('booking.get_directions')}
            </a>
          ) : null}
        </div>
      ) : null}
    </section>
  );
}
