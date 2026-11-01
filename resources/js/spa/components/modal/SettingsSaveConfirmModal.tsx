import { ConfirmModal } from './ConfirmModal';
import { BusyButton } from '../loading/BusyButton';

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
      locked={submitting}
      dialogId={dialogId}
      footer={
        <>
          <button type="button" className="tm-btn tm-btn--cancel" disabled={submitting} onClick={onCancel}>
            Cancel
          </button>
          <button type="button" className="tm-btn tm-btn--primary" disabled={submitting} onClick={onConfirm}>
            <BusyButton busy={submitting} idleLabel="Confirm save" busyLabel="Saving…" />
          </button>
        </>
      }
    >
      <p className="tm-confirm-text">
        Apply changes to <strong className="tm-confirm-name">{pendingSectionLabel || 'this section'}</strong>?
      </p>
      <p className="tm-confirm-hint">{hint}</p>
      {timezoneHint && isTimezoneSave && upcomingScheduledCount > 0 && (
        <p className="tm-confirm-hint">
          You have <span>{upcomingScheduledCount}</span> upcoming appointment
          <span>{upcomingScheduledCount === 1 ? '' : 's'}</span>. Their times will not change. Reminders not yet sent
          will follow the new time zone.
        </p>
      )}
      {timezoneHint && isTimezoneSave && completedOnZoneChangeCount > 0 && (
        <p className="tm-confirm-hint">
          <span>{completedOnZoneChangeCount}</span> appointment
          <span>{completedOnZoneChangeCount === 1 ? '' : 's'}</span> will be marked completed, because{' '}
          <span>{completedOnZoneChangeCount === 1 ? 'it has' : 'they have'}</span> already ended in the new time zone.
        </p>
      )}
    </ConfirmModal>
  );
}
