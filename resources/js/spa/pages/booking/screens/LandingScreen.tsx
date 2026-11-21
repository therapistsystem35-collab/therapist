import type { ReactNode } from 'react';
import { CalendarDaysIcon, CircleUserIcon, UserPlusIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps } from '@/lib/booking/types';
import { BOOKING_H1 } from '../../../shells/booking/BookingHeading';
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

/** New or returning patient. Each choice says its own next free time. */
export function LandingScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  const props = payload.props as LandingProps;

  if (props.locationCount === 0) {
    return (
      <>
        <ErrorSummary props={props} />
        <StatusPage icon="clock" title={t('booking.landing.no_locations')} lead={t('booking.landing.no_locations_next')} props={props} />
      </>
    );
  }

  const choose = (type: 'new' | 'returning') => {
    if (!pending) {
      void submit(`/book/${props.slug}/type`, { patient_type: type });
    }
  };
  const nextLine = (type: 'new' | 'returning') => {
    const when = props.typeNext?.[type] ?? null;

    return (
      <span id={`landing-${type}-next`} className={when !== null ? 'text-sm font-semibold text-tl-green-dark' : 'text-sm text-tl-muted'} data-next-for={type}>
        {when !== null ? t('booking.landing.card_next', { when }) : t('booking.location.none')}
      </span>
    );
  };
  const choiceClass =
    'tlb-choice min-h-28 items-center gap-4 p-4 text-start min-[600px]:min-h-44 min-[600px]:flex-col min-[600px]:justify-center min-[600px]:gap-2 min-[600px]:p-6 min-[600px]:text-center';

  return (
    <>
      <ErrorSummary props={props} />
      <div className="w-full" data-screen="landing">
        <h1 className={`mt-0 mb-1 text-center ${BOOKING_H1}`}>{t('booking.landing.who')}</h1>
        <p className="mt-0 mb-6 text-center text-tl-muted">{t('booking.landing.lead')}</p>

        {props.nextAvailable ? (
          <p className="mx-auto mt-0 mb-6 flex w-fit items-center gap-2 rounded-2xl bg-tl-pale-green px-4 py-1.5 text-sm font-semibold text-tl-green-dark" data-next-available>
            <CalendarDaysIcon className="size-4 flex-none" aria-hidden="true" />
            <span>{props.nextAvailable}</span>
          </p>
        ) : null}

        <div className="grid gap-3 min-[600px]:grid-cols-2 min-[600px]:gap-4">
          <button
            type="button"
            className={props.newPaused ? `${choiceClass} cursor-not-allowed opacity-60` : choiceClass}
            data-chosen={props.chosen === 'new' ? 'true' : 'false'}
            aria-pressed={props.chosen === 'new'}
            aria-describedby="landing-new-next"
            disabled={props.newPaused}
            data-new-paused={props.newPaused ? '' : undefined}
            onClick={() => choose('new')}
          >
            <span className="flex size-14 flex-none items-center justify-center rounded-full bg-tl-tint text-tl-blue" aria-hidden="true">
              <UserPlusIcon className="size-7" />
            </span>
            <span className="flex min-w-0 flex-col gap-1">
              <span className="text-lg font-bold">{t('booking.landing.new')}</span>
              <span className="text-[0.95rem] text-tl-muted">{t('booking.landing.new_hint')}</span>
              {props.newPaused ? (
                <span id="landing-new-next" className="text-sm font-semibold text-tl-muted">
                  {t('booking.notice.link_paused_title')}
                </span>
              ) : (
                nextLine('new')
              )}
            </span>
          </button>
          <button
            type="button"
            className={choiceClass}
            data-chosen={props.chosen === 'returning' ? 'true' : 'false'}
            aria-pressed={props.chosen === 'returning'}
            aria-describedby="landing-returning-next"
            onClick={() => choose('returning')}
          >
            <span className="flex size-14 flex-none items-center justify-center rounded-full bg-tl-tint text-tl-blue" aria-hidden="true">
              <CircleUserIcon className="size-7" />
            </span>
            <span className="flex min-w-0 flex-col gap-1">
              <span className="text-lg font-bold">{t('booking.landing.returning')}</span>
              <span className="text-[0.95rem] text-tl-muted">{t('booking.landing.returning_hint')}</span>
              {nextLine('returning')}
            </span>
          </button>
        </div>

        {props.newPaused ? (
          <div className="mt-6 text-center" role="status" data-link-paused>
            <p className="mx-auto mt-0 mb-4 max-w-md text-tl-muted">{t('booking.notice.link_paused_lead')}</p>
            <PhoneButtons props={props} quiet />
          </div>
        ) : null}
      </div>
    </>
  );
}
