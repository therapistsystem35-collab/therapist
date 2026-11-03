import type { ReactNode } from 'react';
import { Badge } from '@/components/common/Badge';
import { Card } from '@/components/common/Card';
import { IconTile } from '@/components/common/IconTile';
import { RowButton } from '@/components/common/RowButton';
import { Text } from '@/components/common/Text';
import { CalendarDaysIcon, CircleUserIcon, UserPlusIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps } from '@/lib/booking/types';
import { BookingTitle } from '../../../shells/booking/BookingHeading';
import { ErrorSummary, PhoneButtons } from './parts';
import { StatusPage } from './StatusScreen';

export interface LandingProps extends BookingProps {
  slug: string;
  locationCount: number;
  nextAvailable: string | null;
  typeNext: { new: string | null; returning: string | null };
  newPaused: boolean;
  chosen: 'new' | 'returning' | null;
}

/** New or returning patient (booking/landing.blade.php). Each choice says its own next free time. */
export function LandingScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  const props = payload.props as LandingProps;

  if (props.locationCount === 0) {
    return (
      <div className="flex w-full flex-col gap-4">
        <ErrorSummary props={props} />
        <StatusPage icon="clock" title={t('booking.landing.no_locations')} lead={t('booking.landing.no_locations_next')} props={props} />
      </div>
    );
  }

  const choose = (type: 'new' | 'returning') => {
    if (!pending) {
      void submit(`/book/${props.slug}/type`, { patient_type: type });
    }
  };
  const next = (type: 'new' | 'returning') => {
    const when = props.typeNext?.[type] ?? null;

    return (
      <span data-next-for={type}>{when !== null ? t('booking.landing.card_next', { when }) : t('booking.location.none')}</span>
    );
  };
  const meta = (hint: string, line: ReactNode) => (
    <span className="flex flex-col gap-1">
      <span>{hint}</span>
      {line}
    </span>
  );

  return (
    <div className="flex w-full flex-col gap-6" data-screen="landing">
      <ErrorSummary props={props} />
      <BookingTitle title={t('booking.landing.who')} lead={t('booking.landing.lead')} center />
      {props.nextAvailable ? (
        <div className="flex justify-center" data-next-available>
          <Badge tone="success">
            <CalendarDaysIcon aria-hidden="true" />
            {props.nextAvailable}
          </Badge>
        </div>
      ) : null}
      <div className="grid gap-3 md:grid-cols-2">
        {props.newPaused ? (
          <div data-new-paused>
            <Card title={t('booking.landing.new')} subtitle={t('booking.landing.new_hint')}>
              <Text size="sm" tone="muted" weight="semibold">
                {t('booking.notice.link_paused_title')}
              </Text>
            </Card>
          </div>
        ) : (
          <RowButton
            leading={
              <IconTile>
                <UserPlusIcon aria-hidden="true" />
              </IconTile>
            }
            title={t('booking.landing.new')}
            meta={meta(t('booking.landing.new_hint'), next('new'))}
            selected={props.chosen === 'new'}
            onClick={() => choose('new')}
          />
        )}
        <RowButton
          leading={
            <IconTile>
              <CircleUserIcon aria-hidden="true" />
            </IconTile>
          }
          title={t('booking.landing.returning')}
          meta={meta(t('booking.landing.returning_hint'), next('returning'))}
          selected={props.chosen === 'returning'}
          onClick={() => choose('returning')}
        />
      </div>
      {props.newPaused ? (
        <div className="flex flex-col gap-4" role="status" data-link-paused>
          <Text tone="muted">{t('booking.notice.link_paused_lead')}</Text>
          <PhoneButtons props={props} quiet />
        </div>
      ) : null}
    </div>
  );
}
