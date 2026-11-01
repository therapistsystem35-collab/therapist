import { ConfirmModal } from './ConfirmModal';

/**
 * SettingsSaveConfirmModal — React port of resources/views/components/settings-save-confirm-modal.blade.php.
 * "Save changes?" / "Apply changes to {section}?" used by Physio Settings tabs.
 * `timezoneHint` shows the two extra hints when the pending action is the practice timezone save.
 */
export interface SettingsSaveConfirmModalProps {
  open: boolean;
  submitting: boolean;
  pendingSectionLabel?: string | null;
  onCancel: () => void;
  onConfirm: () => void;
  dialogId?: string;
  hint?: string;
  timezoneHint?: boolean;
  pendingSaveAction?: string | null;
  upcomingScheduledCount?: number;
  completedOnZoneChangeCount?: number;
}

export function SettingsSaveConfirmModal({
  open,
  submitting,
  pendingSectionLabel,
  onCancel,
  onConfirm,
  dialogId = 'settings-save-confirm',
  hint = 'These values will be persisted. You can change them again at any time.',
  timezoneHint = false,
  pendingSaveAction,
  upcomingScheduledCount = 0,
  completedOnZoneChangeCount = 0,
}: SettingsSaveConfirmModalProps) {
  const isTimezoneSave = pendingSaveAction === 'saveTimezone';

  return (
    <ConfirmModal
      title="Save changes?"
      open={open}
      onClose={onCancel}
      busy={submitting}
      dialogId={dialogId}
      confirmLabel="Confirm save"
      busyLabel="Saving…"
      onConfirm={onConfirm}
    >
      <p className="text-control text-foreground">
        Apply changes to <strong className="font-semibold">{pendingSectionLabel || 'this section'}</strong>?
      </p>
      <p className="mt-2 text-label text-muted">{hint}</p>
      {timezoneHint && isTimezoneSave && upcomingScheduledCount > 0 && (
        <p className="mt-2 text-label text-muted">
          You have <span>{upcomingScheduledCount}</span> upcoming appointment
          <span>{upcomingScheduledCount === 1 ? '' : 's'}</span>. Their times will not change. Reminders not yet sent
          will follow the new time zone.
        </p>
      )}
      {timezoneHint && isTimezoneSave && completedOnZoneChangeCount > 0 && (
        <p className="mt-2 text-label text-muted">
          <span>{completedOnZoneChangeCount}</span> appointment
          <span>{completedOnZoneChangeCount === 1 ? '' : 's'}</span> will be marked completed, because{' '}
          <span>{completedOnZoneChangeCount === 1 ? 'it has' : 'they have'}</span> already ended in the new time zone.
        </p>
      )}
    </ConfirmModal>
  );
}
