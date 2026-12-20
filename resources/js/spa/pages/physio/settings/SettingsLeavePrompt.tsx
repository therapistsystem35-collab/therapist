import { useEffect } from 'react';
import { useBlocker } from 'react-router-dom';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { Text } from '@/components/common/Text';
import { t } from '@/lib/i18n/t';

const sectionOf = (search: string) => new URLSearchParams(search).get('section');

/** Only the active section mounts this prompt. In-page anchors keep the draft. */
export function SettingsLeavePrompt({ dirty, booking = false }: { dirty: boolean; booking?: boolean }) {
  const blocker = useBlocker(({ currentLocation, nextLocation }) => dirty && (
    currentLocation.pathname !== nextLocation.pathname ||
    sectionOf(currentLocation.search) !== sectionOf(nextLocation.search)
  ));

  useEffect(() => {
    if (!dirty) return;
    const warn = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = '';
    };
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);

  return (
    <ConfirmModal
      title={t('physio.settings_booking_tab.leave_title')}
      dialogId={booking ? 'booking-leave' : 'settings-leave'}
      open={blocker.state === 'blocked'}
      onClose={() => blocker.reset?.()}
      onConfirm={() => blocker.proceed?.()}
      confirmLabel={t('kit.discard')}
      cancelLabel={t('kit.keep_editing')}
      variant="danger"
      restoreFocus
    >
      <Text>{t(booking ? 'physio.settings_booking_tab.leave_body' : 'physio.settings.leave_body')}</Text>
    </ConfirmModal>
  );
}
