import { useState, type ReactNode } from 'react';
import { CalendarDaysIcon, ChevronLeftIcon, CircleCheckIcon, CircleMinusIcon, CircleXIcon, ClockIcon, XIcon, type IconComponent } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { cn } from '@/lib/cn';
import { bookingAlertClass, bookingButtonClass, bookingChipClass, bookingChipInputClass, bookingChipsClass, bookingPartClass } from '@/lib/booking/classes';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, DayLabel, Slot, Summary } from '@/lib/booking/types';
import { BookingLink } from '@/shells/BookingLayout';
import { BOOKING_H1, bookingBackLinkClass } from '../../../shells/booking/BookingHeading';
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
  /** Confirm and Decline for a time the clinic proposed. */
  answerProposal?: boolean;
  change: boolean;
  /** The patient used their changes: the clinic has to do the next one. */
  changeLimit?: boolean;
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
  /** The button the patient came from (Accept or Reject link). Only a highlight: nothing is sent until they tap. */
  highlight?: 'accept' | 'reject' | null;
  proposal?: { previousDate: DayLabel; previousTimeLabel: string; expiresDate: DayLabel; expiresTimeLabel: string; slotGone: boolean; version?: number } | null;
  kind?: 'request' | 'appointment';
  /** Change screen only. */
  locations?: { id: number; name: string; address: string }[];
  locationId?: number | null;
  days?: DayLabel[];
  selectedDate?: string | null;
  slots?: Slot[];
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

const NOTICES: Record<string, { key: string; tone: 'ok' | 'warn' }> = {
  request: { key: 'notice_request_cancelled', tone: 'ok' },
  appointment: { key: 'notice_appointment_cancelled', tone: 'ok' },
  appointment_already: { key: 'notice_appointment_already_cancelled', tone: 'ok' },
  clinic_cancelled: { key: 'notice_clinic_cancelled', tone: 'warn' },
  not_allowed: { key: 'notice_not_allowed', tone: 'warn' },
  changed: { key: 'notice_changed', tone: 'ok' },
  unchanged: { key: 'notice_unchanged', tone: 'ok' },
  change_slot_taken: { key: 'notice_change_slot_taken', tone: 'warn' },
  change_patient_busy: { key: 'notice_change_patient_busy', tone: 'warn' },
  change_not_allowed: { key: 'notice_change_not_allowed', tone: 'warn' },
  proposal_confirmed: { key: 'notice_proposal_confirmed', tone: 'ok' },
  proposal_declined: { key: 'notice_proposal_declined', tone: 'ok' },
  proposal_slot_gone: { key: 'notice_proposal_slot_gone', tone: 'warn' },
  proposal_answered: { key: 'notice_proposal_answered', tone: 'warn' },
  proposal_withdrawn: { key: 'notice_proposal_withdrawn', tone: 'warn' },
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
      <h1 className={cn(BOOKING_H1, 'mt-0 mb-6')}>{t('booking.manage.title')}</h1>
      {notice ? (
        <div className={bookingAlertClass(notice.tone, 'mt-0')} role={props.notice === 'not_allowed' ? 'alert' : 'status'} data-manage-notice={props.notice ?? ''}>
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

      {flags.answerProposal && props.proposal ? <ProposalAnswer props={props} proposal={props.proposal} /> : null}

      {props.calendarUrls?.google ? (
        <div className="mt-5 flex flex-col gap-3 sm:flex-row [&>a]:sm:flex-1" data-action="add-to-calendar">
          <a className={bookingButtonClass('secondary', 'w-full sm:w-auto')} href={props.calendarUrls.google} target="_blank" rel="noopener noreferrer">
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
        {flags.change ? (
          <a className={bookingButtonClass('secondary', 'w-full')} href={`/booking/${props.token}/change`} onClick={inPlace(`/booking/${props.token}/change`)} data-action="change-appointment">
            <CalendarDaysIcon className="size-5" aria-hidden="true" />
            <span>{t('booking.manage.change')}</span>
          </a>
        ) : null}
        {flags.changeLimit ? (
          <div className={bookingAlertClass('warn', 'm-0')} role="status" data-action="change-limit">
            {t('booking.manage.change_limit')}
          </div>
        ) : null}
        {flags.cancelRequest || flags.cancelAppointment || flags.insideCutoff ? (
          <div className="mt-3 border-t border-tl-border pt-5">
            {flags.cancelRequest ? (
              <a className={bookingButtonClass('danger-quiet', 'w-full')} href={cancel('request')} onClick={inPlace(cancel('request'))} data-action="cancel-request">
                <XIcon className="size-5" aria-hidden="true" />
                <span>{t('booking.manage.cancel_request')}</span>
              </a>
            ) : null}
            {flags.cancelAppointment ? (
              <a
                className={bookingButtonClass('danger-quiet', 'w-full')}
                href={cancel('appointment')}
                onClick={inPlace(cancel('appointment'))}
                data-action="cancel-appointment"
              >
                <XIcon className="size-5" aria-hidden="true" />
                <span>{t('booking.manage.cancel_appointment')}</span>
              </a>
            ) : flags.insideCutoff ? (
              <div className={bookingAlertClass('warn', 'm-0')} data-action="inside-cutoff">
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

/** The time the clinic offers instead: what it replaces, until when, and Confirm or Decline. */
function ProposalAnswer({ props, proposal }: { props: ManageProps; proposal: NonNullable<ManageProps['proposal']> }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  // Declining closes the request for good, so it takes a second press.
  const [declining, setDeclining] = useState(false);
  const accepting = props.highlight === 'accept';
  const rejecting = props.highlight === 'reject';
  const answer = (choice: 'confirm' | 'decline') => void submit(`/booking/${props.token}/proposal/${choice}`, { version: proposal.version });

  return (
    <div className="mt-4 flex flex-col gap-3" data-proposal>
      {props.summary.date ? (
        <p className="m-0 text-lg font-semibold" data-proposal-new>
          {t('booking.manage.proposal_new')}: {props.summary.date.day_with_year}{props.summary.timeLabel ? `, ${props.summary.timeLabel}` : ''}
        </p>
      ) : null}
      <p className="m-0 font-semibold" data-proposal-old>
        {t('booking.manage.proposal_old', { day: proposal.previousDate.day_with_year, time: proposal.previousTimeLabel })}
      </p>
      <p className="m-0 text-tl-muted">{t('booking.manage.proposal_expires', { day: proposal.expiresDate.day_with_year, time: proposal.expiresTimeLabel })}</p>
      {proposal.slotGone ? (
        <div className={bookingAlertClass('warn', 'm-0')} role="alert" data-proposal-slot-gone>{t('booking.manage.proposal_slot_gone')}</div>
      ) : null}
      {declining ? (
        <>
          <p className="m-0" role="status">{t('booking.manage.proposal_decline_question')}</p>
          <button type="button" className={bookingButtonClass('danger', 'w-full')} disabled={pending} onClick={() => answer('decline')} data-confirm-decline>
            {t('booking.manage.proposal_decline_yes')}
          </button>
          <button type="button" className={bookingButtonClass('secondary', 'w-full')} disabled={pending} onClick={() => setDeclining(false)}>
            {t('booking.manage.proposal_decline_no')}
          </button>
        </>
      ) : (
        <>
          {proposal.slotGone ? null : (
            <button
              type="button"
              className={bookingButtonClass(rejecting ? 'secondary' : 'primary', cn('w-full', accepting && 'ring-2 ring-tl-primary ring-offset-2'))}
              disabled={pending}
              aria-busy={pending ? 'true' : undefined}
              autoFocus={accepting}
              data-highlight={accepting ? 'true' : undefined}
              onClick={() => answer('confirm')}
              data-proposal-confirm
            >
              {t('booking.manage.proposal_confirm')}
            </button>
          )}
          <button
            type="button"
            className={bookingButtonClass(rejecting ? 'danger' : 'danger-quiet', cn('w-full', rejecting && 'ring-2 ring-tl-danger ring-offset-2'))}
            disabled={pending}
            autoFocus={rejecting}
            data-highlight={rejecting ? 'true' : undefined}
            onClick={() => setDeclining(true)}
            data-proposal-decline
          >
            {t('booking.manage.proposal_decline')}
          </button>
        </>
      )}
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
      <BookingLink href={back} className={bookingBackLinkClass}>
        <ChevronLeftIcon className="size-4 rtl:rotate-180" aria-hidden="true" />
        {t('booking.back')}
      </BookingLink>
      <h1 className={cn(BOOKING_H1, 'mt-5 mb-2')}>{t(`booking.manage.confirm_title_${kind}`)}</h1>
      <p className="mt-0 mb-6 text-base text-tl-muted">{t(`booking.manage.confirm_lead_${kind}`)}</p>
      <SummaryList summary={props.summary} />
      <BookingActionBar>
        <button
          type="button"
          className={bookingButtonClass('danger')}
          aria-busy={pending ? 'true' : undefined}
          onClick={() => void submit(`/booking/${props.token}/cancel/${kind}`, {})}
          data-confirm-cancel
        >
          {t('booking.manage.confirm_yes')}
        </button>
      </BookingActionBar>
      <p className="mt-3 mb-0">
        <a className={bookingButtonClass('secondary', 'w-full sm:w-auto')} href={back} onClick={inPlace(back)}>
          {t('booking.manage.confirm_no')}
        </a>
      </p>
    </div>
  );
}

/** A new place, day and time for the booked appointment. The old one stays until this is confirmed. */
function ManageChange({ props }: { props: ManageProps }): ReactNode {
  const { t } = useT();
  const { submit, pending, go } = useBookingActions();
  const back = `/booking/${props.token}`;
  const slots = props.slots ?? [];
  const locations = props.locations ?? [];
  const [time, setTime] = useState('');
  const [shown, setShown] = useState(`${props.locationId}|${props.selectedDate}`);
  const notice = props.notice ? NOTICES[props.notice] : undefined;

  if (shown !== `${props.locationId}|${props.selectedDate}`) {
    setShown(`${props.locationId}|${props.selectedDate}`);
    setTime('');
  }

  const select = 'mt-1 w-full rounded-brand-card border border-tl-border bg-tl-surface p-3 text-base';

  return (
    <div className="contents" data-screen="manage-change">
      <BookingLink href={back} className={bookingBackLinkClass}>
        <ChevronLeftIcon className="size-4 rtl:rotate-180" aria-hidden="true" />
        {t('booking.back')}
      </BookingLink>
      <h1 className={cn(BOOKING_H1, 'mt-5 mb-2')}>{t('booking.manage.change_title')}</h1>
      <p className="mt-0 mb-6 text-base text-tl-muted">{t('booking.manage.change_lead')}</p>
      {notice ? <div className={bookingAlertClass(notice.tone, 'mt-0')} role="alert">{t(`booking.manage.${notice.key}`)}</div> : null}
      <SummaryList summary={props.summary} />
      {locations.length > 1 ? (
        <label className="mt-5 block font-semibold">
          {t('booking.manage.change_location')}
          <select className={select} value={props.locationId ?? ''} disabled={pending} onChange={(event) => go(`${back}/change?location=${event.target.value}`)} data-change-location>
            {locations.map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}
          </select>
        </label>
      ) : null}
      {(props.days ?? []).length === 0 ? (
        <div className={bookingAlertClass('warn')} role="status">{t('booking.manage.change_none')}</div>
      ) : (
        <>
          <label className="mt-5 block font-semibold">
            {t('booking.manage.change_day')}
            <select className={select} value={props.selectedDate ?? ''} disabled={pending} onChange={(event) => go(`${back}/change?location=${props.locationId}&date=${event.target.value}`)} data-change-day>
              {(props.days ?? []).map((day) => <option key={day.date} value={day.date}>{day.day_with_year}</option>)}
            </select>
          </label>
          <fieldset className="m-0 mt-5 border-0 p-0">
            <legend className={cn(bookingPartClass, 'w-full')}>{t('booking.manage.change_time')}</legend>
            <div className={bookingChipsClass}>
              {slots.map((slot) => (
                <label key={slot.start_time} className={bookingChipClass}>
                  <input className={bookingChipInputClass} type="radio" name="time" value={slot.start_time} checked={time === slot.start_time} onChange={() => setTime(slot.start_time)} />
                  <span>{slot.label}</span>
                </label>
              ))}
            </div>
          </fieldset>
          <BookingActionBar>
            <button
              type="button"
              className={bookingButtonClass('primary')}
              disabled={time === '' || pending}
              aria-busy={pending ? 'true' : undefined}
              onClick={() => void submit(`${back}/change`, { location: props.locationId, date: props.selectedDate, time })}
              data-confirm-change
            >
              {t('booking.manage.change_confirm')}
            </button>
          </BookingActionBar>
        </>
      )}
    </div>
  );
}

/** The five manage screens: the page, the cancel confirmation, the change picker, a dead link, too many tries. */
export function ManageScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const props = payload.props as ManageProps;

  switch (payload.screen) {
    case 'manage-confirm':
      return <ManageConfirm props={props} />;
    case 'manage-change':
      return <ManageChange props={props} />;
    case 'manage-gone':
      return <StatusPage icon="link" title={t('booking.manage.gone_title')} lead={t('booking.manage.gone_lead')} />;
    case 'manage-limited':
      return <StatusPage icon="clock" title={t('booking.notice.rate_limited_slots_title')} lead={t('booking.notice.rate_limited_slots_lead')} />;
    default:
      return <Manage props={props} />;
  }
}
