import type { ReactNode } from 'react';
import { IconTile } from '@/components/common/IconTile';
import { CalendarDaysIcon, CircleAlertIcon, ClockIcon, LockIcon, UnlinkIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import type { BookingPayload, BookingProps } from '@/lib/booking/types';
import { BookingLink } from '../../../shells/BookingLayout';
import { BookingTitle } from '../../../shells/booking/BookingHeading';
import { PhoneButtons } from './parts';

export type StatusIcon = 'lock' | 'link' | 'clock' | 'calendar' | 'alert';

const ICONS: Record<StatusIcon, ReactNode> = {
  lock: <LockIcon aria-hidden="true" />,
  link: <UnlinkIcon aria-hidden="true" />,
  clock: <ClockIcon aria-hidden="true" />,
  calendar: <CalendarDaysIcon aria-hidden="true" />,
  alert: <CircleAlertIcon aria-hidden="true" />,
};

/** One icon, a title, a line, the clinic phone, and an optional way back (partials/status-page). */
export function StatusPage({
  icon,
  title,
  lead,
  props,
  back,
}: {
  icon: StatusIcon;
  title: string;
  lead: string;
  props?: BookingProps;
  back?: { href: string; label: string };
}): ReactNode {
  return (
    <div className="flex w-full flex-col items-center gap-4" data-status-page={icon}>
      <IconTile>{ICONS[icon]}</IconTile>
      <BookingTitle title={title} lead={lead} center />
      {props ? <PhoneButtons props={props} /> : null}
      {back ? <BookingLink href={back.href}>{back.label}</BookingLink> : null}
    </div>
  );
}

function noticeIcon(kind: string): StatusIcon {
  if (['rate_limited', 'rate_limited_slots', 'pending_limit'].includes(kind)) {
    return 'clock';
  }
  if (kind === 'upcoming_limit') {
    return 'calendar';
  }

  return kind === 'closed' ? 'lock' : 'alert';
}

/** Closed, inactive and the notices (closed, inactive and notice views). */
export function StatusScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const props = payload.props;

  if (payload.screen === 'closed') {
    return <StatusPage icon="lock" title={t('booking.closed.title')} lead={t('booking.closed.lead')} props={props} />;
  }

  if (payload.screen === 'notice') {
    const kind = String(props.kind ?? '');
    const replace = (props.replace && !Array.isArray(props.replace) ? props.replace : {}) as Record<string, string | number>;

    return (
      <StatusPage
        icon={noticeIcon(kind)}
        title={t(`booking.notice.${kind}_title`)}
        lead={t(`booking.notice.${kind}_lead`, replace)}
        props={props}
        back={{ href: `/book/${String(props.slug ?? '')}`, label: t('booking.notice.back_to_start') }}
      />
    );
  }

  return <StatusPage icon="link" title={t('booking.inactive.title')} lead={t('booking.inactive.lead')} />;
}
