import { ConfirmModal } from './ConfirmModal';
import { t } from '@/lib/i18n/t';

/**
 * DevicesRevokeConfirmModal — confirms logging out one of the user's other devices.
 */
export interface DevicesRevokeConfirmModalProps {
  open: boolean;
  submitting: boolean;
  pendingRevokeLabel?: string | null;
  onCancel: () => void;
  onConfirm: () => void;
  dialogId?: string;
}

export function DevicesRevokeConfirmModal({
  open,
  submitting,
  pendingRevokeLabel,
  onCancel,
  onConfirm,
  dialogId = 'devices-revoke-confirm',
}: DevicesRevokeConfirmModalProps) {
  return (
    <ConfirmModal
      title={t('kit.app.common_modal_devices_revoke_confirm_modal.log_out_this_device')}
      open={open}
      onClose={onCancel}
      busy={submitting}
      dialogId={dialogId}
      confirmLabel={t('kit.modal_devices_revoke_confirm_modal.log_out_device')}
      busyLabel={t('kit.modal_devices_revoke_confirm_modal.logging_out')}
      onConfirm={onConfirm}
    >
      <p className="text-control text-foreground">{t('kit.app.common_modal_devices_revoke_confirm_modal.log_out')}<strong className="font-semibold">{pendingRevokeLabel || t('kit.modal_devices_revoke_confirm_modal.this_device')}</strong>?
      </p>
      <p className="mt-2 text-label text-muted-foreground">{t('kit.app.common_modal_devices_revoke_confirm_modal.this_immediately_ends_that_device_s_session')}</p>
    </ConfirmModal>
  );
}
