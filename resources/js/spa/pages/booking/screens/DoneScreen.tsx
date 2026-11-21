import type { ReactNode } from 'react';
import { CalendarDaysIcon, CircleCheckIcon, ClockIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import type { BookingPayload, BookingProps, Summary } from '@/lib/booking/types';
import { BookingLink } from '../../../shells/BookingLayout';
import { BOOKING_H1 } from '../../../shells/booking/BookingHeading';
import { LinkTools, PhoneButtons, SummaryList, useInPlace } from './parts';

export interface DoneProps extends BookingProps {
  slug: string;
  result: { status: 'pending' | 'confirmed' | string };
  summary: Summary;
  manageUrl: string | null;
  calendarUrls: { google: string } | null;
}

/** The path of a full app URL (the manage link is printed whole, but opened in place). */
function pathOf(url: string): string {
  try {
    const parsed = new URL(url);

    return parsed.pathname + parsed.search;
  } catch {
    return url;
  }
}

/** Request sent or booking confirmed, with the private manage link. */
export function DoneScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const inPlace = useInPlace();
  const props = payload.props as DoneProps;
  const confirmed = props.result?.status === 'confirmed';
  const manage = props.manageUrl ? pathOf(props.manageUrl) : null;

  return (
    <div className="w-full" data-screen="done">
      <div className="text-center">
        <span
          className={
            'mx-auto flex size-20 items-center justify-center rounded-full ' + (confirmed ? 'bg-tl-pale-green text-tl-green-dark' : 'bg-tl-tint text-tl-blue')
          }
          aria-hidden="true"
        >
          {confirmed ? <CircleCheckIcon className="size-12" data-icon-confirmed="" /> : <ClockIcon className="size-12" data-icon-pending="" />}
        </span>
        <h1 className={`mt-5 mb-2 ${BOOKING_H1}`}>{t(confirmed ? 'booking.done.confirmed_title' : 'booking.done.pending_title')}</h1>
        <p className="mx-auto mt-0 mb-6 max-w-md text-tl-muted">{t(confirmed ? 'booking.done.confirmed_lead' : 'booking.done.pending_lead')}</p>
      </div>

      <SummaryList summary={props.summary} />

      {props.calendarUrls?.google ? (
        <div className="mt-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
          <a className="tlb-btn tlb-btn--secondary w-full sm:w-auto" href={props.calendarUrls.google} target="_blank" rel="noopener noreferrer">
            <CalendarDaysIcon className="size-5" aria-hidden="true" />
            <span>{t('booking.calendar.google')}</span>
          </a>
        </div>
      ) : null}

      {props.manageUrl && manage ? (
        <div className="mt-6 rounded-brand-card border border-tl-border bg-tl-tint p-4" data-manage-box>
          <p className="mt-0 mb-3 font-semibold">{t('booking.done.save_link')}</p>
          <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap">
            <a className="tlb-btn tlb-btn--primary" href={manage} onClick={inPlace(manage)} data-manage-link>
              {t('booking.done.manage_button')}
            </a>
            <LinkTools url={props.manageUrl} />
          </div>
          <p className="mt-3 mb-0 text-sm text-tl-muted">{t('booking.done.manage_note')}</p>
        </div>
      ) : null}

      {props.clinicPhone ? (
        <div className="mt-6">
          <PhoneButtons props={props} quiet />
        </div>
      ) : null}

      <p className="mt-5 mb-0">
        <BookingLink href={`/book/${props.slug}`}>{t('booking.done.another')}</BookingLink>
      </p>
    </div>
  );
}
