import { useEffect, useState } from 'react';
import { useBlocker } from 'react-router-dom';
import { BookingSkeleton } from '@/components/common/booking-settings/BookingSkeleton';
import { ErrorState } from '@/components/common/ErrorState';
import { Stack } from '@/components/common/layout/layout';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { StickySaveBar } from '@/components/common/StickySaveBar';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';
import { useBookingSettings, useSaveBookingSettings, useSettings, type BookingSettingsForm } from '../../../lib/api/physio/settings';
import { hasRangeProblems, snapshot } from './booking/logic';
import { MoreOptionsCard } from './booking/MoreOptionsCard';
import { SessionCard } from './booking/SessionCard';
import { StatusCard } from './booking/StatusCard';
import { TimeOffCard } from './booking/TimeOffCard';
import { useBookingDraft } from './booking/useBookingDraft';
import { WhereWhenCard } from './booking/WhereWhenCard';

const sectionOf = (search: string) => new URLSearchParams(search).get('section');

/** Settings, Booking: one form (status, places and hours, session length, time off, more options) and one save bar. */
export function BookingPanel() {
  const booking = useBookingSettings();
  const settings = useSettings();
  const save = useSaveBookingSettings();
  const { draft, dirty, edit, discard } = useBookingDraft(booking.data);
  const [blockedAt, setBlockedAt] = useState<string | null>(null);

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
      return;
    }
    setBlockedAt(null);
    save.mutate({ form: draft.form, locations: draft.locations, hours: draft.hours });
  };

  return (
    <Stack gap="3">
      <StatusCard server={server} draft={draft} dirty={dirty} onEnabled={(enabled) => form({ enabled })} />
      <WhereWhenCard draft={draft} timezone={settings.data?.timezone} onEdit={edit} />
      <SessionCard draft={draft} onForm={form} />
      <TimeOffCard blocks={server.blocks} locations={draft.locations} />
      <MoreOptionsCard draft={draft} server={server} onForm={form} onEdit={edit} />
      {dirty ? (
        <StickySaveBar
          id="booking-savebar"
          aboveMobileNav
          busy={save.isPending}
          busyLabel={t('physio.settings_booking_tab.saving')}
          saveLabel={t('physio.settings_booking_tab.save_changes')}
          cancelLabel={t('kit.discard')}
          message={blockedAt === now ? <Text as="span" tone="danger">{t('physio.settings_booking_tab.error_fix_red')}</Text> : t('physio.settings_booking_tab.savebar_unsaved')}
          onCancel={discard}
          onSave={onSave}
        />
      ) : null}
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
    </Stack>
  );
}
