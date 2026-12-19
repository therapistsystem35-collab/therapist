import { useEffect, type ReactNode } from 'react';
import { BookingShell } from '../../shells/BookingLayout';
import { BookingOfflineNotice } from '../../shells/booking/BookingOfflineNotice';
import { useT, useTranslationGroups } from '@/lib/i18n/I18nProvider';
import { BookingActionsProvider, useBookingActions } from '@/lib/booking/BookingActions';
import { useBookingPayload } from '@/lib/booking/useBookingPayload';
import type { BookingPayload } from '@/lib/booking/types';
import type { Translator } from '@/lib/i18n/translator';
import { CodeScreen } from '@/components/booking/screens/CodeScreen';
import { DetailsScreen } from '@/components/booking/screens/DetailsScreen';
import { DoneScreen } from '@/components/booking/screens/DoneScreen';
import { LandingScreen } from '@/components/booking/screens/LandingScreen';
import { LocationScreen } from '@/components/booking/screens/LocationScreen';
import { ManageScreen } from '@/components/booking/screens/ManageScreen';
import { PatientScreen } from '@/components/booking/screens/PatientScreen';
import { ReviewScreen } from '@/components/booking/screens/ReviewScreen';
import { StatusScreen } from '@/components/booking/screens/StatusScreen';
import { TakenScreen } from '@/components/booking/screens/TakenScreen';
import { TimeScreen } from '@/components/booking/screens/TimeScreen';

/** Copy groups every booking screen reads. */
export const BOOKING_GROUPS = ['booking', 'site', 'turnstile'] as const;

/** The browser tab title of a screen. */
export function screenTitle(payload: BookingPayload, { t }: Translator): string {
  const props = payload.props;

  switch (payload.screen) {
    case 'landing':
      return t('booking.landing.title', { name: props.therapistName ?? '' });
    case 'location':
      return t('booking.location.title');
    case 'time':
    case 'times':
      return t('booking.time.title');
    case 'details':
      return t(props.returning === true ? 'booking.details.title_returning' : 'booking.details.title_new');
    case 'code':
      return t('booking.code.title');
    case 'patient':
      return t('booking.patient.title');
    case 'review':
      return t('booking.review.title');
    case 'done':
      return t((props.result as { status?: string } | undefined)?.status === 'confirmed' ? 'booking.done.confirmed_title' : 'booking.done.pending_title');
    case 'closed':
      return t(props.closedKind === 'unavailable' ? 'booking.closed.title_unavailable' : 'booking.closed.title');
    case 'inactive':
      return t('booking.inactive.title');
    case 'taken':
      return t('booking.taken.title');
    case 'notice':
      return t(`booking.notice.${String(props.kind ?? '')}_title`);
    case 'manage':
      return t('booking.manage.title');
    case 'manage-confirm':
      return t(`booking.manage.confirm_title_${String(props.kind ?? 'request')}`);
    case 'manage-change':
      return t('booking.manage.change_title');
    case 'manage-gone':
      return t('booking.manage.gone_title');
    case 'manage-limited':
      return t('booking.notice.rate_limited_slots_title');
    default:
      return t('booking.meta_title');
  }
}

/** No answer came (offline): one inline card with Retry; the screen under it stays as it was. */
export function OfflineCard({ retry, server }: { retry: () => void; server?: boolean }): ReactNode {
  return <BookingOfflineNotice retry={retry} server={server} />;
}

/** One booking screen in the booking page chrome. */
export function BookingScreen({ payload, offline = null }: { payload: BookingPayload; offline?: { retry: () => void; server?: boolean } | null }): ReactNode {
  const { pending } = useBookingActions();

  return (
    <BookingShell payload={payload} busy={pending}>
      {offline ? <OfflineCard retry={offline.retry} server={offline.server} /> : null}
      <ScreenBody payload={payload} />
    </BookingShell>
  );
}

function ScreenBody({ payload }: { payload: BookingPayload }): ReactNode {
  switch (payload.screen) {
    case 'landing':
      return <LandingScreen payload={payload} />;
    case 'location':
      return <LocationScreen payload={payload} />;
    case 'time':
    case 'times':
      return <TimeScreen payload={payload} />;
    case 'details':
      return <DetailsScreen payload={payload} />;
    case 'code':
      return <CodeScreen payload={payload} />;
    case 'patient':
      return <PatientScreen payload={payload} />;
    case 'review':
      return <ReviewScreen payload={payload} />;
    case 'done':
      return <DoneScreen payload={payload} />;
    case 'taken':
      return <TakenScreen payload={payload} />;
    case 'manage':
    case 'manage-confirm':
    case 'manage-change':
    case 'manage-gone':
    case 'manage-limited':
      return <ManageScreen payload={payload} />;
    default:
      return <StatusScreen payload={payload} />;
  }
}

/** /book/{slug}/… and /booking/{token}/…: every public booking and manage screen. */
export function BookingPage(): ReactNode {
  const ready = useTranslationGroups(BOOKING_GROUPS);
  const translator = useT();
  const { payload, actions, offline } = useBookingPayload();

  useEffect(() => {
    if (ready && payload) {
      document.title = screenTitle(payload, translator);
    }
  }, [payload, ready, translator]);

  if (!ready || !payload) {
    return null;
  }

  return (
    <BookingActionsProvider value={actions}>
      <BookingScreen payload={payload} offline={offline} />
    </BookingActionsProvider>
  );
}

export function BookingFlow(): ReactNode {
  return <BookingPage />;
}
