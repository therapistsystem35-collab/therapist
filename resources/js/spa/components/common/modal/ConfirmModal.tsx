import { useCallback, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { NoSymbolIcon } from '@/components/common/icons';
import { Button } from '@/components/common/Button';
import { useBodyScrollLock, useEscapeKey, useFocusTrap } from '@/lib/overlay';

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
  teleport?: boolean;
  children?: ReactNode;
}

/** Confirm dialog. The three settings and device confirms pass their copy as children. */
export function ConfirmModal({
  title,
  subtitle,
  body,
  dialogId = 'confirm-modal',
  open,
  onClose,
  onConfirm,
  confirmLabel = 'Confirm',
  cancelLabel = 'Cancel',
  busyLabel = 'Working…',
  confirmDisabled = false,
  locked = false,
  busy = false,
  variant = 'confirm',
  teleport = true,
  children,
}: ConfirmModalProps) {
  const overlayRef = useRef<HTMLDivElement>(null);
  const pending = locked || busy;
  const isAlert = variant === 'alert' || variant === 'danger';
  const isCelebration = variant === 'celebration';
  const confirmVariant = variant === 'danger' || variant === 'alert' ? 'danger' : 'primary';
  const hasHeaderIcon = isAlert || isCelebration;

  const requestClose = useCallback(() => {
    if (!pending) {
      onClose();
    }
  }, [pending, onClose]);

  useFocusTrap(overlayRef, open);
  useBodyScrollLock(open);
  useEscapeKey(open, requestClose);

  const hasBody = children !== undefined && children !== null && children !== false && children !== '';

  const overlay = (
    <div
      ref={overlayRef}
      className={`fixed inset-0 z-50 items-center justify-center bg-black/45 p-4 ${open ? 'flex' : 'hidden'}`}
      role="dialog"
      aria-modal="true"
      aria-labelledby={`${dialogId}-title`}
      tabIndex={-1}
      onClick={(event) => {
        if (event.target === event.currentTarget) {
          requestClose();
        }
      }}
    >
      <div className="flex max-h-[90vh] w-full max-w-lg flex-col overflow-hidden rounded-card border border-border bg-surface shadow-overlay" onClick={(event) => event.stopPropagation()}>
        <div className="flex items-start justify-between gap-3 border-b border-border px-5 py-4">
          <div className={hasHeaderIcon ? 'flex items-start gap-3' : undefined}>
            {isAlert && (
              <span className="text-danger" aria-hidden="true">
                <NoSymbolIcon className="size-5" />
              </span>
            )}
            {isCelebration && (
              <span aria-hidden="true" className="text-base">
                🎉
              </span>
            )}
            <div>
              <h2 id={`${dialogId}-title`} className="text-base font-semibold text-foreground">
                {title}
              </h2>
              {subtitle !== undefined && subtitle !== null && subtitle !== '' && <p className="mt-1 text-control text-muted-foreground">{subtitle}</p>}
            </div>
          </div>
          <button
            type="button"
            className="rounded-control p-1 text-muted-foreground outline-none focus-visible:shadow-focus disabled:opacity-60"
            onClick={(event) => {
              event.stopPropagation();
              requestClose();
            }}
            disabled={pending}
            aria-label="Close"
          >
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
              <path d="M18 6 6 18M6 6l12 12" />
            </svg>
          </button>
        </div>
        {(hasBody || body) && (
          <div className="overflow-y-auto px-5 py-4 text-control text-foreground">
            {body}
            {children}
          </div>
        )}
        <div className="flex justify-end gap-2 border-t border-border px-5 py-4">
          <Button variant="secondary" disabled={pending} onClick={requestClose}>
            {cancelLabel}
          </Button>
          {onConfirm && (
            <Button variant={confirmVariant} busy={pending} busyLabel={busyLabel} disabled={confirmDisabled} onClick={onConfirm}>
              {confirmLabel}
            </Button>
          )}
        </div>
      </div>
    </div>
  );

  return teleport && typeof document !== 'undefined' ? createPortal(overlay, document.body) : overlay;
}
