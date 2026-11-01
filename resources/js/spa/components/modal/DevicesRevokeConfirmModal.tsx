import { ConfirmModal } from './ConfirmModal';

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
      busy={submitting}
      dialogId={dialogId}
      confirmLabel="Log out device"
      busyLabel="Logging out…"
      onConfirm={onConfirm}
    >
      <p className="text-control text-foreground">
        Log out <strong className="font-semibold">{pendingRevokeLabel || 'this device'}</strong>?
      </p>
      <p className="mt-2 text-label text-muted">
        This immediately ends that device&apos;s session. It stays logged out until it signs in again, and this does
        not affect your current session.
      </p>
    </ConfirmModal>
  );
}
