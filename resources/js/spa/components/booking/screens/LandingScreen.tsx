import { useState, type ReactNode } from 'react';
import { CalendarDaysIcon, ChevronRightIcon, CircleUserIcon, UserPlusIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { cn } from '@/lib/cn';
import { bookingChoiceClass, bookingChoiceIconClass, bookingPillClass } from '@/lib/booking/classes';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps } from '@/lib/booking/types';
import { BOOKING_H1 } from '@/shells/booking/BookingHeading';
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
  const [picked, setPicked] = useState<'new' | 'returning' | null>(null);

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
      setPicked(type);
      void submit(`/book/${props.slug}/type`, { patient_type: type });
    }
  };
  // Same time for both types (the pill already says it): the cards stay quiet.
  const sameNext = props.locationCount > 1 && props.typeNext?.new != null && props.typeNext.new === props.typeNext.returning;
  const nextLine = (type: 'new' | 'returning') => {
    if (sameNext) {
      return null;
    }
    const when = props.typeNext?.[type] ?? null;

    return (
      <span id={`landing-${type}-next`} className={when !== null ? 'mt-1 inline-flex items-center gap-1 text-sm font-semibold text-tl-green-dark' : 'text-sm text-tl-muted'} data-next-for={type}>
        {when !== null ? <><CalendarDaysIcon className="size-4 flex-none" aria-hidden="true" />{t('booking.landing.card_next', { when })}</> : t('booking.location.none')}
      </span>
    );
  };
  const choiceClass =
    bookingChoiceClass('min-h-24 items-center gap-3 p-4 text-start min-[600px]:min-h-36 min-[600px]:flex-col min-[600px]:justify-center min-[600px]:gap-3 min-[600px]:p-5 min-[600px]:text-center');
  const chevron = <ChevronRightIcon className="ms-auto size-5 flex-none text-tl-muted rtl:rotate-180 min-[600px]:hidden" aria-hidden="true" />;

  return (
    <>
      <ErrorSummary props={props} />
      <div className="w-full" data-screen="landing">
        <h1 className={cn(BOOKING_H1, 'mt-0 mb-2 text-center')}>{t('booking.landing.who')}</h1>
        <p className="mt-0 mb-4 text-center text-base text-tl-muted">{t('booking.landing.lead')}</p>

        {props.nextAvailable && props.locationCount > 1 ? (
          <p className={cn(bookingPillClass, 'mx-auto mt-0 mb-6 flex w-fit max-w-full text-center')} data-next-available>
            <CalendarDaysIcon className="size-4 flex-none" aria-hidden="true" />
            <span>{props.nextAvailable}</span>
          </p>
        ) : null}

        <div className="grid gap-3 min-[600px]:grid-cols-2 min-[600px]:gap-4" aria-busy={pending ? 'true' : undefined} data-choices>
          <button
            type="button"
            className={choiceClass}
            data-picked={picked === 'new' ? '' : undefined}
            data-chosen={props.chosen === 'new' ? 'true' : 'false'}
            aria-pressed={props.chosen === 'new'}
            aria-describedby={sameNext && !props.newPaused ? undefined : 'landing-new-next'}
            disabled={props.newPaused}
            data-new-paused={props.newPaused ? '' : undefined}
            onClick={() => choose('new')}
          >
            <span className={cn(bookingChoiceIconClass, 'min-[600px]:size-11')} aria-hidden="true">
              <UserPlusIcon className="size-6" />
            </span>
            <span className="flex min-w-0 flex-col gap-1">
              <span className="text-lg font-bold">{t('booking.landing.new')}</span>
              <span className="text-sm text-tl-muted">{t('booking.landing.new_hint')}</span>
              {props.newPaused ? (
                <span id="landing-new-next" className="text-sm font-semibold text-tl-muted">
                  {t('booking.notice.link_paused_title')}
                </span>
              ) : (
                nextLine('new')
              )}
            </span>
            {chevron}
          </button>
          <button
            type="button"
            className={choiceClass}
            data-picked={picked === 'returning' ? '' : undefined}
            data-chosen={props.chosen === 'returning' ? 'true' : 'false'}
            aria-pressed={props.chosen === 'returning'}
            aria-describedby={sameNext ? undefined : 'landing-returning-next'}
            onClick={() => choose('returning')}
          >
            <span className={cn(bookingChoiceIconClass, 'min-[600px]:size-11')} aria-hidden="true">
              <CircleUserIcon className="size-6" />
            </span>
            <span className="flex min-w-0 flex-col gap-1">
              <span className="text-lg font-bold">{t('booking.landing.returning')}</span>
              <span className="text-sm text-tl-muted">{t('booking.landing.returning_hint')}</span>
              {nextLine('returning')}
            </span>
            {chevron}
          </button>
        </div>

        {props.newPaused ? (
          <div className="mt-6 text-center" role="status" data-link-paused>
            <p className="mx-auto mt-0 mb-4 max-w-md text-base text-tl-muted">{t('booking.notice.link_paused_lead')}</p>
            <PhoneButtons props={props} quiet />
          </div>
        ) : null}
      </div>
    </>
  );
}
