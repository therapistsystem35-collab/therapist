import type { ReactNode } from 'react';
import { CalendarDaysIcon, ChevronLeftIcon, CircleCheckIcon, CircleMinusIcon, CircleXIcon, ClockIcon, XIcon, type IconComponent } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, Summary } from '@/lib/booking/types';
import { BookingLink } from '../../../shells/BookingLayout';
import { BOOKING_H1 } from '../../../shells/booking/BookingHeading';
import { BookingActionBar } from '../../../shells/booking/BookingActionBar';
import { LinkTools, PhoneButtons, SummaryList, useInPlace } from './parts';
import { StatusPage } from './StatusScreen';

/** What a manage link's state offers (App\Domains\Booking\Support\ManageLinkScreen). */
export interface ManageFlags {
  tone: 'wait' | 'ok' | 'no' | 'off';
  showDetails: boolean;
  keepLink: boolean;
  cancelRequest: boolean;
  cancelAppointment: boolean;
  insideCutoff: boolean;
  bookAgain: boolean;
  addToCalendar: boolean;
}

export interface ManageProps extends BookingProps {
  token: string;
  view: { state: string; cutoffHours: number };
  screen: ManageFlags;
  showDetails: boolean;
  summary: Summary;
  manageUrl: string;
  bookUrl: string | null;
  calendarUrls: { google: string } | null;
  notice: string | null;
  kind?: 'request' | 'appointment';
}

const TONE_BOX: Record<ManageFlags['tone'], string> = {
  wait: 'border-tl-warn/30 bg-tl-pale-warn',
  ok: 'border-tl-green/30 bg-tl-pale-green',
  no: 'border-tl-danger/25 bg-tl-pale-danger',
  off: 'border-tl-border bg-tl-page-soft',
};

const TONE_ICON_COLOR: Record<ManageFlags['tone'], string> = {
  wait: 'text-tl-warn',
  ok: 'text-tl-green-dark',
  no: 'text-tl-danger',
  off: 'text-tl-muted',
};

const TONE_ICON: Record<ManageFlags['tone'], IconComponent> = {
  wait: ClockIcon,
  ok: CircleCheckIcon,
  no: CircleXIcon,
  off: CircleMinusIcon,
};

const NOTICES: Record<string, { key: string; className: string }> = {
  request: { key: 'notice_request_cancelled', className: 'tlb-alert tlb-alert--ok mt-0' },
  appointment: { key: 'notice_appointment_cancelled', className: 'tlb-alert tlb-alert--ok mt-0' },
  appointment_already: { key: 'notice_appointment_already_cancelled', className: 'tlb-alert tlb-alert--ok mt-0' },
  clinic_cancelled: { key: 'notice_clinic_cancelled', className: 'tlb-alert tlb-alert--warn mt-0' },
  not_allowed: { key: 'notice_not_allowed', className: 'tlb-alert tlb-alert--warn mt-0' },
};

/** The patient's private booking page: the status in plain words, then what it offers. */
function Manage({ props }: { props: ManageProps }): ReactNode {
  const { t } = useT();
  const inPlace = useInPlace();
  const flags = props.screen;
  const ToneIcon = TONE_ICON[flags.tone];
  const state = props.view.state;
  const notice = props.notice ? NOTICES[props.notice] : undefined;
  const cancel = (kind: 'request' | 'appointment') => `/booking/${props.token}/cancel/${kind}`;

  return (
    <div className="w-full" data-screen="manage">
      <h1 className={`mt-0 mb-6 ${BOOKING_H1}`}>{t('booking.manage.title')}</h1>
      {notice ? (
        <div className={notice.className} role={props.notice === 'not_allowed' ? 'alert' : 'status'} data-manage-notice={props.notice ?? ''}>
          {t(`booking.manage.${notice.key}`)}
        </div>
      ) : null}

      <div className={'mb-5 flex items-start gap-3 rounded-brand-card border p-4 ' + TONE_BOX[flags.tone]} data-status={flags.tone} data-state={state}>
        <span
          className={'mt-0.5 flex size-9 flex-none items-center justify-center rounded-full bg-tl-surface ' + TONE_ICON_COLOR[flags.tone]}
          aria-hidden="true"
        >
          <ToneIcon className="size-5" />
        </span>
        <div className="min-w-0">
          <p className="m-0 font-bold">{t(`booking.manage.status_${state}`)}</p>
          <p className="mt-1 mb-0 text-tl-muted">{t(`booking.manage.lead_${state}`)}</p>
        </div>
      </div>

      {props.showDetails ? <SummaryList summary={props.summary} /> : null}

      {props.calendarUrls?.google ? (
        <div className="mt-5 flex flex-col gap-3 sm:flex-row [&>a]:sm:flex-1" data-action="add-to-calendar">
          <a className="tlb-btn tlb-btn--secondary w-full sm:w-auto" href={props.calendarUrls.google} target="_blank" rel="noopener noreferrer">
            <CalendarDaysIcon className="size-5" aria-hidden="true" />
            <span>{t('booking.calendar.google')}</span>
          </a>
        </div>
      ) : null}

      <div className="mt-6 flex flex-col gap-3">
        <PhoneButtons props={props} quiet />
        {flags.keepLink ? (
          <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap [&>button]:sm:flex-1" data-keep-link>
            <LinkTools url={props.manageUrl} />
          </div>
        ) : null}
        {flags.cancelRequest || flags.cancelAppointment || flags.insideCutoff ? (
          <div className="mt-3 border-t border-tl-border pt-5">
            {flags.cancelRequest ? (
              <a className="tlb-btn tlb-btn--danger-quiet w-full" href={cancel('request')} onClick={inPlace(cancel('request'))} data-action="cancel-request">
                <XIcon className="size-5" aria-hidden="true" />
                <span>{t('booking.manage.cancel_request')}</span>
              </a>
            ) : null}
            {flags.cancelAppointment ? (
              <a
                className="tlb-btn tlb-btn--danger-quiet w-full"
                href={cancel('appointment')}
                onClick={inPlace(cancel('appointment'))}
                data-action="cancel-appointment"
              >
                <XIcon className="size-5" aria-hidden="true" />
                <span>{t('booking.manage.cancel_appointment')}</span>
              </a>
            ) : flags.insideCutoff ? (
              <div className="tlb-alert tlb-alert--warn m-0" data-action="inside-cutoff">
                {t('booking.manage.inside_cutoff', { hours: props.view.cutoffHours })}
              </div>
            ) : null}
          </div>
        ) : null}
        {flags.bookAgain && props.bookUrl ? (
          <p className="m-0 text-center">
            <BookingLink href={props.bookUrl} data-action="book-again">
              {t('booking.manage.book_again')}
            </BookingLink>
          </p>
        ) : null}
      </div>
    </div>
  );
}

/** Cancel the request or the appointment? */
function ManageConfirm({ props }: { props: ManageProps }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  const inPlace = useInPlace();
  const kind = props.kind ?? 'request';
  const back = `/booking/${props.token}`;

  return (
    <div className="contents" data-screen="manage-confirm">
      <BookingLink href={back} className="tlb-link tlb-tap -ms-2 gap-1 ps-2 pe-3 font-semibold no-underline">
        <ChevronLeftIcon className="size-4 rtl:rotate-180" aria-hidden="true" />
        {t('booking.back')}
      </BookingLink>
      <h1 className={`mt-5 mb-2 ${BOOKING_H1}`}>{t(`booking.manage.confirm_title_${kind}`)}</h1>
      <p className="mt-0 mb-6 text-base text-tl-muted">{t(`booking.manage.confirm_lead_${kind}`)}</p>
      <SummaryList summary={props.summary} />
      <BookingActionBar>
        <button
          type="button"
          className="tlb-btn tlb-btn--primary tlb-btn--danger"
          aria-busy={pending ? 'true' : undefined}
          onClick={() => void submit(`/booking/${props.token}/cancel/${kind}`, {})}
          data-confirm-cancel
        >
          {t('booking.manage.confirm_yes')}
        </button>
      </BookingActionBar>
      <p className="mt-3 mb-0">
        <a className="tlb-btn tlb-btn--secondary w-full sm:w-auto" href={back} onClick={inPlace(back)}>
          {t('booking.manage.confirm_no')}
        </a>
      </p>
    </div>
  );
}

/** The four manage screens: the page, the cancel confirmation, a dead link, too many tries. */
export function ManageScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const props = payload.props as ManageProps;

  switch (payload.screen) {
    case 'manage-confirm':
      return <ManageConfirm props={props} />;
    case 'manage-gone':
      return <StatusPage icon="link" title={t('booking.manage.gone_title')} lead={t('booking.manage.gone_lead')} />;
    case 'manage-limited':
      return <StatusPage icon="clock" title={t('booking.notice.rate_limited_slots_title')} lead={t('booking.notice.rate_limited_slots_lead')} />;
    default:
      return <Manage props={props} />;
  }
}
