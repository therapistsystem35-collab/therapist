import { t } from '@/lib/i18n/t';
import { ConfirmModal } from './ConfirmModal';

/**
 * SettingsPasswordConfirmModal — confirms an account password change. All copy can be overridden.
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
  title = t('kit.modal_settings_password_confirm_modal.change_password'),
  subtitle = t('kit.modal_settings_password_confirm_modal.confirm_before_updating_your_account_password'),
  body = t('kit.modal_settings_password_confirm_modal.your_new_password_will_replace_the_current_one'),
  hint = t('kit.modal_settings_password_confirm_modal.you_will_need_to_use_the_new_password'),
}: SettingsPasswordConfirmModalProps) {
  return (
    <ConfirmModal
      title={title}
      subtitle={subtitle}
      open={open}
      onClose={onCancel}
      busy={submitting}
      dialogId={dialogId}
      confirmLabel={t('kit.modal_settings_password_confirm_modal.confirm_change')}
      busyLabel={t('kit.modal_settings_password_confirm_modal.changing')}
      onConfirm={onConfirm}
    >
      <p className="text-control text-foreground">{body}</p>
      <p className="mt-2 text-label text-muted-foreground">{hint}</p>
    </ConfirmModal>
  );
}
