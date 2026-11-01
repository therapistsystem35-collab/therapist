import { ConfirmModal } from './ConfirmModal';
import { BusyButton } from '../loading/BusyButton';

/**
 * SettingsPasswordConfirmModal — React port of resources/views/components/settings-password-confirm-modal.blade.php.
 */
export interface SettingsPasswordConfirmModalProps {
  open: boolean;
  submitting: boolean;
  onCancel: () => void;
  onConfirm: () => void;
  dialogId?: string;
  title?: string;
  subtitle?: string;
  body?: string;
  hint?: string;
}

export function SettingsPasswordConfirmModal({
  open,
  submitting,
  onCancel,
  onConfirm,
  dialogId = 'settings-password-confirm',
  title = 'Change password?',
  subtitle = 'Confirm before updating your account password.',
  body = 'Your new password will replace the current one for this account.',
  hint = 'You will need to use the new password the next time you sign in.',
}: SettingsPasswordConfirmModalProps) {
  return (
    <ConfirmModal
      title={title}
      subtitle={subtitle}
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
            <BusyButton busy={submitting} idleLabel="Confirm change" busyLabel="Changing…" />
          </button>
        </>
      }
    >
      <p className="tm-confirm-text">{body}</p>
      <p className="tm-confirm-hint">{hint}</p>
    </ConfirmModal>
  );
}
