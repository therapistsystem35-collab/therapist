import { ConfirmModal } from './ConfirmModal';
import { BusyButton } from '../loading/BusyButton';

/**
 * DevicesRevokeConfirmModal — React port of resources/views/components/devices-revoke-confirm-modal.blade.php.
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
      title="Log out this device?"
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
            <BusyButton busy={submitting} idleLabel="Log out device" busyLabel="Logging out…" />
          </button>
        </>
      }
    >
      <p className="tm-confirm-text">
        Log out <strong className="tm-confirm-name">{pendingRevokeLabel || 'this device'}</strong>?
      </p>
      <p className="tm-confirm-hint">
        This immediately ends that device&apos;s session. It stays logged out until it signs in again, and this does
        not affect your current session.
      </p>
    </ConfirmModal>
  );
}
