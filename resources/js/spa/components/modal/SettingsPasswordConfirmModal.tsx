import { ConfirmModal } from './ConfirmModal';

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
      busy={submitting}
      dialogId={dialogId}
      confirmLabel="Confirm change"
      busyLabel="Changing…"
      onConfirm={onConfirm}
    >
      <p className="text-control text-foreground">{body}</p>
      <p className="mt-2 text-label text-muted">{hint}</p>
    </ConfirmModal>
  );
}
