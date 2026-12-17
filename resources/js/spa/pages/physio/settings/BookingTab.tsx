import { WriteArea } from '@/components/common/WriteArea';
import { useEffect, useRef, useState } from 'react';
import { useBlocker } from 'react-router-dom';
import { BookingSaveBar } from '@/components/common/booking-settings/BookingSaveBar';
import { BookingSkeleton } from '@/components/common/booking-settings/BookingSkeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';
import { useBookingSettings, useSaveBookingSettings, useSettings, type BookingSettingsForm } from '../../../lib/api/physio/settings';
import { allOfferedClosed, hasRangeProblems, snapshot } from './booking/logic';
import { BlockedNumbersCard } from './booking/BlockedNumbersCard';
import { MoreOptionsCard } from './booking/MoreOptionsCard';
import { SessionCard } from './booking/SessionCard';
import { BookingDisclosure } from '@/components/common/booking-settings/BookingTimeOff';
import { MonthStats, StatusCard } from './booking/StatusCard';
import { TimeOffCard } from './booking/TimeOffCard';
import { useBookingDraft } from './booking/useBookingDraft';
import { WhereWhenCard } from './booking/WhereWhenCard';

const sectionOf = (search: string) => new URLSearchParams(search).get('section');

/** Settings, Booking: one form (status, places and hours, session length, time off, more options) and one save bar. */
export function BookingPanel() {
  const timeOff = useRef<{ addAt: (locationId: string) => void }>(null);
  const booking = useBookingSettings();
  const settings = useSettings();
  const save = useSaveBookingSettings();
  const { draft, dirty, edit, discard } = useBookingDraft(booking.data);
  const [blockedAt, setBlockedAt] = useState<string | null>(null);
  const [askClosed, setAskClosed] = useState(false);

  // Leaving the tab (another section, another page) with edits asks first; so does closing or reloading the page.
  const blocker = useBlocker(({ currentLocation, nextLocation }) => dirty && (currentLocation.pathname !== nextLocation.pathname || sectionOf(currentLocation.search) !== sectionOf(nextLocation.search)));
  useEffect(() => {
    if (!dirty) return undefined;
    const warn = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', warn);

    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);

  if (booking.data === undefined || draft === null) {
    return booking.isError ? <ErrorState size="compact" onRetry={() => void booking.refetch()} retrying={booking.isFetching} /> : <BookingSkeleton />;
  }

  const server = booking.data;
  const now = snapshot(draft);
  const problems = hasRangeProblems(draft);
  const form = (patch: Partial<BookingSettingsForm>) => edit((current) => ({ ...current, form: { ...current.form, ...patch } }));
  const onSave = () => {
    if (problems) {
      setBlockedAt(now);
      const invalid = document.querySelector<HTMLElement>('#booking-where-and-when input[aria-invalid="true"]');
      invalid?.focus({ preventScroll: true });
      invalid?.scrollIntoView?.({ block: 'center' });
      return;
    }
    setBlockedAt(null);
    if (allOfferedClosed(draft)) {
      setAskClosed(true);
      return;
    }
    submit();
  };
  const submit = (enabled = draft.form.enabled) => save.mutate({ form: { ...draft.form, enabled }, locations: draft.locations, hours: draft.hours });

  return (
    <div className="@container flex min-w-0 flex-col gap-4">
      <StatusCard server={server} draft={draft} dirty={dirty} onEnabled={(enabled) => form({ enabled })} />
      {/* Each card on its own: the status card's link actions (copy, share, QR) stay usable. */}
      <WriteArea>
        <WhereWhenCard draft={draft} server={server} onTimeOff={(id) => timeOff.current?.addAt(id)} timezone={settings.data?.timezone} onEdit={edit} />
        <TimeOffCard ref={timeOff} blocks={server.blocks} locations={server.locations} />
        <SessionCard draft={draft} onForm={form} />
        <BlockedNumbersCard numbers={server.blocked_numbers ?? []} />
        <MoreOptionsCard draft={draft} server={server} onForm={form} onEdit={edit} />
      </WriteArea>
      <BookingDisclosure title={t('physio.settings_booking_tab.stats_title')} hint={server.page_status.month_line || t('physio.settings_booking_tab.stats_month')}>
        <MonthStats month={server.page_status.month} />
      </BookingDisclosure>
      {dirty ? (
        <BookingSaveBar
          id="booking-savebar"
          busy={save.isPending}
          busyLabel={t('physio.settings_booking_tab.saving')}
          saveLabel={t('physio.settings_booking_tab.save_changes')}
          cancelLabel={t('kit.discard')}
          error={blockedAt === now}
          message={blockedAt === now ? <Text as="span" tone="danger">{t('physio.settings_booking_tab.error_fix_red')}</Text> : t('physio.settings_booking_tab.savebar_unsaved')}
          onCancel={discard}
          onSave={onSave}
        />
      ) : null}
      <ConfirmModal
        title={t('physio.settings_booking_tab.all_closed_title')}
        dialogId="booking-all-closed"
        open={askClosed}
        onClose={() => setAskClosed(false)}
        onConfirm={() => {
          setAskClosed(false);
          form({ enabled: false });
          submit(false);
        }}
        confirmLabel={t('physio.settings_booking_tab.all_closed_confirm')}
        cancelLabel={t('kit.keep_editing')}
      >
        <Text>{t('physio.settings_booking_tab.all_closed_body')}</Text>
      </ConfirmModal>
      <ConfirmModal
        title={t('physio.settings_booking_tab.leave_title')}
        dialogId="booking-leave"
        open={blocker.state === 'blocked'}
        onClose={() => blocker.reset?.()}
        onConfirm={() => blocker.proceed?.()}
        confirmLabel={t('kit.discard')}
        cancelLabel={t('kit.keep_editing')}
        variant="danger"
      >
        <Text>{t('physio.settings_booking_tab.leave_body')}</Text>
      </ConfirmModal>
    </div>
  );
}
