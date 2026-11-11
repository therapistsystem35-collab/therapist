import { useCallback, type ReactNode } from 'react';
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { BanIcon, PartyPopperIcon, XIcon } from '@/components/common/icons';
import { Button } from '@/components/common/Button';
import { useT } from '@/lib/i18n/I18nProvider';

export type ConfirmModalVariant = 'confirm' | 'danger' | 'alert' | 'celebration';

export interface ConfirmModalProps {
  title: ReactNode;
  subtitle?: ReactNode;
  body?: ReactNode;
  dialogId?: string;
  open: boolean;
  onClose: () => void;
  onConfirm?: () => void;
  confirmLabel?: ReactNode;
  cancelLabel?: ReactNode;
  busyLabel?: ReactNode;
  confirmDisabled?: boolean;
  locked?: boolean;
  busy?: boolean;
  variant?: ConfirmModalVariant;
  children?: ReactNode;
}

/**
 * Confirm dialog on the Radix alert dialog (focus starts on Cancel, Esc closes, focus returns to the trigger).
 * Esc, an overlay click, ×, and Cancel all close it; `locked` and `busy` block every one of them.
 * Confirm does not close it: the caller closes after its action succeeds.
 */
export function ConfirmModal({
  title,
  subtitle,
  body,
  dialogId = 'confirm-modal',
  open,
  onClose,
  onConfirm,
  confirmLabel,
  cancelLabel,
  busyLabel,
  confirmDisabled = false,
  locked = false,
  busy = false,
  variant = 'confirm',
  children,
}: ConfirmModalProps) {
  const { t } = useT();
  confirmLabel ??= t('kit.confirm');
  cancelLabel ??= t('kit.cancel');
  busyLabel ??= t('kit.working');
  const pending = locked || busy;
  const isAlert = variant === 'alert' || variant === 'danger';
  const isCelebration = variant === 'celebration';
  const confirmVariant = variant === 'danger' || variant === 'alert' ? 'danger' : 'primary';
  const hasHeaderIcon = isAlert || isCelebration;
  const hasSubtitle = subtitle !== undefined && subtitle !== null && subtitle !== '';
  const hasBody = children !== undefined && children !== null && children !== false && children !== '';

  const requestClose = useCallback(() => {
    if (!pending) {
      onClose();
    }
  }, [pending, onClose]);

  return (
    <AlertDialog open={open} onOpenChange={(next) => { if (!next) requestClose(); }}>
      <AlertDialogContent
        id={dialogId}
        onOverlayClick={requestClose}
        {...(hasSubtitle ? {} : { 'aria-describedby': undefined })}
        className="flex max-h-[90vh] flex-col gap-0 overflow-hidden rounded-lg bg-background p-0 shadow-overlay sm:max-w-lg"
      >
        <div className="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
          <div className={hasHeaderIcon ? 'flex items-start gap-3' : undefined}>
            {isAlert && (
              <span className="text-destructive" aria-hidden="true">
                <BanIcon className="size-5" />
              </span>
            )}
            {isCelebration && (
              <span className="text-primary" aria-hidden="true">
                <PartyPopperIcon className="size-5" />
              </span>
            )}
            <div>
              <AlertDialogTitle className="text-base font-semibold text-foreground">{title}</AlertDialogTitle>
              {hasSubtitle && <AlertDialogDescription className="mt-1 text-sm">{subtitle}</AlertDialogDescription>}
            </div>
          </div>
          <Button variant="ghost" size="sm" iconOnly disabled={pending} onClick={requestClose} icon={<XIcon aria-hidden="true" />}>
            {t('kit.close')}
          </Button>
        </div>
        {(hasBody || body) && (
          <div className="overflow-y-auto px-5 py-4 text-sm text-foreground">
            {body}
            {children}
          </div>
        )}
        <div className="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-border bg-muted/40 px-5 py-4">
          <AlertDialogCancel disabled={pending}>{cancelLabel}</AlertDialogCancel>
          {onConfirm && (
            <Button variant={confirmVariant} busy={pending} busyLabel={busyLabel} disabled={confirmDisabled} onClick={onConfirm}>
              {confirmLabel}
            </Button>
          )}
        </div>
      </AlertDialogContent>
    </AlertDialog>
  );
}
