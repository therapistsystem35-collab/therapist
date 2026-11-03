import type { ReactNode } from 'react';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { IconTile } from '@/components/common/IconTile';
import { RowButton } from '@/components/common/RowButton';
import { MapPinIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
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

/** Which location (booking/location.blade.php). Choosing one goes straight on. */
export function LocationScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  const props = payload.props as LocationProps;

  return (
    <div className="flex w-full flex-col" data-screen="location">
      <BookingProgress progress={props.progress} title={t('booking.location.title')} />
      <ErrorSummary props={props} />
      <div className="grid gap-3">
        {props.rows.map(({ location, nextDate, nextText }) => {
          const open = nextDate !== null;
          const chosen = open && props.selected !== null && String(props.selected) === String(location.id);
          const directions = props.directions?.[String(location.id)] ?? null;
          const title = (
            <span className="flex flex-wrap items-center gap-2">
              {location.name}
              {chosen ? <span className="sr-only">, {t('booking.location.chosen')}</span> : null}
              {String(props.soonestId) === String(location.id) ? (
                <span data-soonest>
                  <Badge tone="success">{t('booking.location.soonest')}</Badge>
                </span>
              ) : null}
            </span>
          );
          const meta = (
            <span className="flex flex-col gap-1">
              {location.address.trim() !== '' ? <span>{location.address}</span> : null}
              <span data-next>{open ? t('booking.location.next_available', { when: nextText ?? '' }) : t('booking.location.none')}</span>
            </span>
          );

          return (
            <div key={location.id} className="flex flex-col gap-1" data-location-row>
              {open ? (
                <RowButton
                  leading={
                    <IconTile>
                      <MapPinIcon aria-hidden="true" />
                    </IconTile>
                  }
                  title={title}
                  meta={meta}
                  selected={chosen}
                  onClick={() => {
                    if (!pending) {
                      void submit(`/book/${props.slug}/location`, { location_id: location.id });
                    }
                  }}
                />
              ) : (
                <div data-location-closed>
                  <Card title={title} subtitle={meta} />
                </div>
              )}
              {directions ? (
                <a href={directions} rel="noopener noreferrer" target="_blank" aria-label={t('booking.get_directions_to', { name: location.name })}>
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
