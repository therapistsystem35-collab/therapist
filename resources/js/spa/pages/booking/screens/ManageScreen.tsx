import type { ReactNode } from 'react';
import { Alert, type AlertTone } from '@/components/common/Alert';
import { Button, ButtonLink } from '@/components/common/Button';
import { CalendarDaysIcon, CircleCheckIcon, CircleMinusIcon, CircleXIcon, ClockIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import { useBookingActions } from '@/lib/booking/BookingActions';
import type { BookingPayload, BookingProps, Summary } from '@/lib/booking/types';
import { BookingLink } from '../../../shells/BookingLayout';
import { BookingTitle } from '../../../shells/booking/BookingHeading';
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

const TONE: Record<ManageFlags['tone'], AlertTone> = { wait: 'warning', ok: 'success', no: 'danger', off: 'neutral' };

const TONE_ICON: Record<ManageFlags['tone'], ReactNode> = {
  wait: <ClockIcon aria-hidden="true" />,
  ok: <CircleCheckIcon aria-hidden="true" />,
  no: <CircleXIcon aria-hidden="true" />,
  off: <CircleMinusIcon aria-hidden="true" />,
};

const NOTICES: Record<string, { key: string; tone: AlertTone }> = {
  request: { key: 'notice_request_cancelled', tone: 'success' },
  appointment: { key: 'notice_appointment_cancelled', tone: 'success' },
  appointment_already: { key: 'notice_appointment_already_cancelled', tone: 'success' },
  clinic_cancelled: { key: 'notice_clinic_cancelled', tone: 'warning' },
  not_allowed: { key: 'notice_not_allowed', tone: 'warning' },
};

/** The patient's private booking page (booking/manage.blade.php): the status in plain words, then what it offers. */
function Manage({ props }: { props: ManageProps }): ReactNode {
  const { t } = useT();
  const inPlace = useInPlace();
  const flags = props.screen;
  const state = props.view.state;
  const notice = props.notice ? NOTICES[props.notice] : undefined;
  const cancel = (kind: 'request' | 'appointment') => `/booking/${props.token}/cancel/${kind}`;

  return (
    <div className="flex w-full flex-col gap-5" data-screen="manage">
      <BookingTitle title={t('booking.manage.title')} />
      {notice ? (
        <div role={props.notice === 'not_allowed' ? 'alert' : 'status'} data-manage-notice={props.notice ?? ''}>
          <Alert tone={notice.tone}>{t(`booking.manage.${notice.key}`)}</Alert>
        </div>
      ) : null}

      <div data-status={flags.tone} data-state={state}>
        <Alert
          tone={TONE[flags.tone]}
          title={
            <span className="flex items-center gap-2">
              {TONE_ICON[flags.tone]}
              {t(`booking.manage.status_${state}`)}
            </span>
          }
        >
          {t(`booking.manage.lead_${state}`)}
        </Alert>
      </div>

      {props.showDetails ? <SummaryList summary={props.summary} /> : null}

      {props.calendarUrls?.google ? (
        <div className="flex flex-wrap gap-3" data-action="add-to-calendar">
          <ButtonLink to={props.calendarUrls.google} variant="secondary" target="_blank" rel="noopener noreferrer" icon={<CalendarDaysIcon aria-hidden="true" />}>
            {t('booking.calendar.google')}
          </ButtonLink>
        </div>
      ) : null}

      <div className="flex flex-col gap-3">
        <PhoneButtons props={props} quiet />
        {flags.keepLink ? (
          <div data-keep-link>
            <LinkTools url={props.manageUrl} />
          </div>
        ) : null}
        {flags.cancelRequest || flags.cancelAppointment || flags.insideCutoff ? (
          <div className="flex flex-col gap-3">
            {flags.cancelRequest ? (
              <ButtonLink to={cancel('request')} variant="danger" onClick={inPlace(cancel('request'))} data-action="cancel-request">
                {t('booking.manage.cancel_request')}
              </ButtonLink>
            ) : null}
            {flags.cancelAppointment ? (
              <ButtonLink to={cancel('appointment')} variant="danger" onClick={inPlace(cancel('appointment'))} data-action="cancel-appointment">
                {t('booking.manage.cancel_appointment')}
              </ButtonLink>
            ) : flags.insideCutoff ? (
              <div data-action="inside-cutoff">
                <Alert tone="warning">{t('booking.manage.inside_cutoff', { hours: props.view.cutoffHours })}</Alert>
              </div>
            ) : null}
          </div>
        ) : null}
        {flags.bookAgain && props.bookUrl ? (
          <div className="flex justify-center" data-action="book-again">
            <BookingLink href={props.bookUrl}>{t('booking.manage.book_again')}</BookingLink>
          </div>
        ) : null}
      </div>
    </div>
  );
}

/** Cancel the request or the appointment? (booking/manage-confirm.blade.php) */
function ManageConfirm({ props }: { props: ManageProps }): ReactNode {
  const { t } = useT();
  const { submit, pending } = useBookingActions();
  const inPlace = useInPlace();
  const kind = props.kind ?? 'request';
  const back = `/booking/${props.token}`;

  return (
    <div className="flex w-full flex-col gap-4" data-screen="manage-confirm">
      <BookingLink href={back}>{t('booking.back')}</BookingLink>
      <BookingTitle title={t(`booking.manage.confirm_title_${kind}`)} lead={t(`booking.manage.confirm_lead_${kind}`)} />
      <SummaryList summary={props.summary} />
      <BookingActionBar>
        <Button variant="danger" busy={pending} busyLabel={t('booking.please_wait')} onClick={() => void submit(`/booking/${props.token}/cancel/${kind}`, {})} data-confirm-cancel>
          {t('booking.manage.confirm_yes')}
        </Button>
      </BookingActionBar>
      <div className="flex">
        <ButtonLink to={back} variant="secondary" onClick={inPlace(back)}>
          {t('booking.manage.confirm_no')}
        </ButtonLink>
      </div>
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
