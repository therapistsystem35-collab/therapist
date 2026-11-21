import type { ReactNode } from 'react';
import { CalendarDaysIcon, CircleAlertIcon, ClockIcon, LockIcon, UnlinkIcon, type IconComponent } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import type { BookingPayload, BookingProps } from '@/lib/booking/types';
import { BookingLink } from '../../../shells/BookingLayout';
import { BOOKING_H1 } from '../../../shells/booking/BookingHeading';
import { PhoneButtons } from './parts';

export type StatusIcon = 'lock' | 'link' | 'clock' | 'calendar' | 'alert';

const ICONS: Record<StatusIcon, IconComponent> = {
  lock: LockIcon,
  link: UnlinkIcon,
  clock: ClockIcon,
  calendar: CalendarDaysIcon,
  alert: CircleAlertIcon,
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
  const Glyph = ICONS[icon];

  return (
    <div className="mx-auto w-full py-4 text-center" data-status-page={icon}>
      <span className="mx-auto flex size-16 items-center justify-center rounded-full bg-tl-tint text-tl-blue" aria-hidden="true">
        <Glyph className="size-8" />
      </span>
      <h1 className={`mt-5 mb-2 ${BOOKING_H1}`}>{title}</h1>
      <p className="mx-auto mb-6 max-w-md text-tl-muted">{lead}</p>
      {props ? <PhoneButtons props={props} /> : null}
      {back ? (
        <p className="mt-4 mb-0">
          <BookingLink href={back.href} className="tlb-link tlb-tap font-semibold">
            {back.label}
          </BookingLink>
        </p>
      ) : null}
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
