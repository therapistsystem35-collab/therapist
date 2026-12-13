import { useCallback, useState, type ReactNode } from 'react';
import {
  AlertDialog,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { BanIcon, PartyPopperIcon, XIcon } from '@/components/common/icons';
import { Button } from '@/components/common/Button';
import { Input } from '@/components/common/Input';
import { useRestoreFocus } from '@/components/common/modal/useRestoreFocus';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n/I18nProvider';
import { useAdminKit } from '@/lib/kit/adminKit';
import { ADMIN_MODAL_FOOTER } from '@/components/ui/adminLooks';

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
  /** A notice with a single button: no Cancel, and Confirm takes the focus. Esc, the overlay and × still close. */
  hideCancel?: boolean;
  busyLabel?: ReactNode;
  confirmDisabled?: boolean;
  /** Confirming changes data: the button is disabled once the account is read only. */
  writes?: boolean;
  locked?: boolean;
  busy?: boolean;
  variant?: ConfirmModalVariant;
  /** Another footer button after Confirm (the leave prompt's Save). */
  extra?: ReactNode;
  /**
   * What the action removes and how many records ("12 sessions, 3 notes"), in a red-edged box under the body. State
   * the objects and the counts; it is the line an admin reads before typing the word.
   */
  impact?: ReactNode;
  /**
   * Typed confirmation: Confirm stays disabled until the field holds `word` exactly. `prompt` is the visible
   * instruction ("Type DELETE to confirm"), `label` the field's accessible name. The text clears when the dialog closes.
   */
  requireText?: { word: string; prompt: ReactNode; label: string; placeholder?: string };
  children?: ReactNode;
  /** Hand focus back to the element that opened the dialog when it closes. Default: on in the admin panel, off elsewhere. */
  restoreFocus?: boolean;
  /** Extra classes on the dialog box, merged last (a page's own dialog look, e.g. the physio Templates confirm). */
  contentClassName?: string;
  /** Extra classes on the dimmed backdrop, merged last (the physio Templates confirm tints and blurs it). */
  overlayClassName?: string;
}

function focusConfirm(event: Event) {
  event.preventDefault();
  (event.currentTarget as HTMLElement).querySelector<HTMLElement>('[data-confirm]')?.focus();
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
  hideCancel = false,
  busyLabel,
  confirmDisabled = false,
  writes = false,
  locked = false,
  busy = false,
  variant = 'confirm',
  extra,
  impact,
  requireText,
  children,
  restoreFocus,
  contentClassName,
  overlayClassName,
}: ConfirmModalProps) {
  const { t } = useT();
  const admin = useAdminKit();
  const returnFocus = useRestoreFocus(open, restoreFocus);
  const [typed, setTyped] = useState('');
  const [wasOpen, setWasOpen] = useState(open);
  // The typed word never survives a close: adjusted during render, not in an effect.
  if (open !== wasOpen) {
    setWasOpen(open);
    if (!open) {
      setTyped('');
    }
  }
  const typedMissing = requireText !== undefined && typed !== requireText.word;
  const hasImpact = impact !== undefined && impact !== null && impact !== false && impact !== '';
  confirmLabel ??= t('kit.confirm');
  cancelLabel ??= t('kit.cancel');
  busyLabel ??= t('kit.working');
  const pending = locked || busy;
  const isAlert = variant === 'alert' || variant === 'danger';
  const isCelebration = variant === 'celebration';
  const confirmVariant = variant === 'danger' || variant === 'alert' ? 'danger' : 'primary';
  const hasHeaderIcon = isAlert || isCelebration;
  const hasSubtitle = subtitle !== undefined && subtitle !== null && subtitle !== '';
  const hasBody = (children !== undefined && children !== null && children !== false && children !== '') || hasImpact || requireText !== undefined;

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
        overlayClassName={overlayClassName}
        onCloseAutoFocus={returnFocus}
        // Radix focuses Cancel on open; without one, Confirm takes it.
        {...(hideCancel ? { onOpenAutoFocus: focusConfirm } : {})}
        {...(hasSubtitle ? {} : { 'aria-describedby': undefined })}
        className={cn('flex max-h-[90vh] flex-col gap-0 overflow-hidden rounded-lg bg-background p-0 shadow-overlay sm:max-w-lg', contentClassName)}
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
            {hasImpact ? <div data-slot="confirm-impact" className="mt-3 rounded-md border border-destructive/30 bg-destructive/5 p-3">{impact}</div> : null}
            {requireText !== undefined ? (
              <div className="mt-3 grid gap-2">
                <p>{requireText.prompt}</p>
                <Input value={typed} onChange={(event) => setTyped(event.target.value)} placeholder={requireText.placeholder} aria-label={requireText.label} autoComplete="off" />
              </div>
            ) : null}
          </div>
        )}
        <div data-slot="modal-footer" className={cn('flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-border bg-muted/40 px-5 py-4', admin && ADMIN_MODAL_FOOTER)}>
          {hideCancel ? null : <AlertDialogCancel disabled={pending}>{cancelLabel}</AlertDialogCancel>}
          {onConfirm && (
            <Button writes={writes} variant={confirmVariant} busy={pending} busyLabel={busyLabel} disabled={confirmDisabled || typedMissing} data-confirm onClick={onConfirm}>
              {confirmLabel}
            </Button>
          )}
          {extra}
        </div>
      </AlertDialogContent>
    </AlertDialog>
  );
}
