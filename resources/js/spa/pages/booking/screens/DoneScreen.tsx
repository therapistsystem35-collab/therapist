import type { ReactNode } from 'react';
import { ButtonLink } from '@/components/common/Button';
import { Card } from '@/components/common/Card';
import { IconTile } from '@/components/common/IconTile';
import { Text } from '@/components/common/Text';
import { CalendarDaysIcon, CircleCheckIcon, ClockIcon } from '@/components/common/icons';
import { useT } from '@/lib/i18n/I18nProvider';
import type { BookingPayload, BookingProps, Summary } from '@/lib/booking/types';
import { BookingLink } from '../../../shells/BookingLayout';
import { BookingTitle } from '../../../shells/booking/BookingHeading';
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

/** Request sent or booking confirmed (booking/done.blade.php), with the private manage link. */
export function DoneScreen({ payload }: { payload: BookingPayload }): ReactNode {
  const { t } = useT();
  const inPlace = useInPlace();
  const props = payload.props as DoneProps;
  const confirmed = props.result?.status === 'confirmed';
  const manage = props.manageUrl ? pathOf(props.manageUrl) : null;

  return (
    <div className="flex w-full flex-col gap-6" data-screen="done">
      <div className="flex flex-col items-center gap-4">
        <IconTile>
          {confirmed ? <CircleCheckIcon aria-hidden="true" data-icon-confirmed="" /> : <ClockIcon aria-hidden="true" data-icon-pending="" />}
        </IconTile>
        <BookingTitle
          title={t(confirmed ? 'booking.done.confirmed_title' : 'booking.done.pending_title')}
          lead={t(confirmed ? 'booking.done.confirmed_lead' : 'booking.done.pending_lead')}
          center
        />
      </div>

      <SummaryList summary={props.summary} />

      {props.calendarUrls?.google ? (
        <div className="flex flex-wrap gap-3">
          <ButtonLink to={props.calendarUrls.google} variant="secondary" target="_blank" rel="noopener noreferrer" icon={<CalendarDaysIcon aria-hidden="true" />}>
            {t('booking.calendar.google')}
          </ButtonLink>
        </div>
      ) : null}

      {props.manageUrl && manage ? (
        <div data-manage-box>
          <Card title={t('booking.done.save_link')}>
            <div className="flex flex-col gap-3">
              <ButtonLink to={manage} onClick={inPlace(manage)} data-manage-link>
                {t('booking.done.manage_button')}
              </ButtonLink>
              <LinkTools url={props.manageUrl} />
              <Text size="sm" tone="muted">
                {t('booking.done.manage_note')}
              </Text>
            </div>
          </Card>
        </div>
      ) : null}

      {props.clinicPhone ? <PhoneButtons props={props} quiet /> : null}

      <BookingLink href={`/book/${props.slug}`}>{t('booking.done.another')}</BookingLink>
    </div>
  );
}
