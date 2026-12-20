import { useEffect } from 'react';
import { useBlocker } from 'react-router-dom';
import { ConfirmModal } from '@/components/common/modal/ConfirmModal';
import { t } from '@/lib/i18n/t';

export function UnsavedChanges({ dirty, allowNavigation }: { dirty: boolean; allowNavigation?: () => boolean }) {
  const blocker = useBlocker(({ currentLocation, nextLocation }) =>
    dirty && !allowNavigation?.() && currentLocation.pathname !== nextLocation.pathname,
  );

  useEffect(() => {
    if (!dirty) return;
    function warn(event: BeforeUnloadEvent) {
      event.preventDefault();
      event.returnValue = true;
    }
    window.addEventListener('beforeunload', warn);
    return () => window.removeEventListener('beforeunload', warn);
  }, [dirty]);

  if (blocker.state !== 'blocked') return null;
  return (
    <ConfirmModal
      open
      dialogId="discard-unsaved-edits"
      title={t('admin.ui.discard_heading')}
      body={t('admin.ui.discard_help')}
      cancelLabel={t('admin.ui.keep_editing')}
      confirmLabel={t('admin.ui.discard')}
      onClose={blocker.reset}
      onConfirm={blocker.proceed}
    />
  );
}
