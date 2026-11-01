import { useCallback, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { NoSymbolIcon } from '@heroicons/react/24/outline';
import { cn } from '../../lib/cn';
import { Button } from '../ui/Button';
import { useBodyScrollLock, useEscapeKey, useFocusTrap } from '../../lib/overlay';

/**
 * ConfirmModal — React port of resources/views/components/confirm-modal.blade.php.
 * Spec: docs/[09] Sweid/react-conversion/pages/_shared/components.md §2.2
 *
 *   div.tm-overlay[.tl-modal-overlay][.is-open] role=dialog
 *   └ div.tm-modal.tm-modal--confirm[.tm-modal--alert|.tm-modal--celebration]
 *     ├ .tm-modal__header > ([.tm-modal__header-main] icon) + h2.tm-modal__title + p.tm-modal__subtitle, button.tm-modal__close
 *     ├ div.tm-confirm-body   (children, only when present)
 *     └ div.tm-footer.tm-footer--confirm   (footer, only when present)
 *
 * Text inside the body usually uses p.tm-confirm-text / strong.tm-confirm-name / p.tm-confirm-hint;
 * footer buttons use button.tm-btn.tm-btn--cancel and tm-btn--primary | tm-btn--danger.
 */
export type ConfirmModalVariant = 'confirm' | 'danger' | 'alert' | 'celebration';

export interface ConfirmModalProps {
  title: ReactNode;
  /** Shown under the title. `body` is the same slot. */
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
  /** Blade `lockWhen`. `busy` is the same lock. */
  locked?: boolean;
  busy?: boolean;
  variant?: ConfirmModalVariant;
  teleport?: boolean;
  children?: ReactNode;
}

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
  teleport = false,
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
      className={cn('tm-overlay', teleport && 'tl-modal-overlay', open && 'is-open', pending && 'tm-overlay--locked')}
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
      <div
        className={cn(
          'tm-modal tm-modal--confirm',
          isAlert && 'tm-modal--alert',
          isCelebration && 'tm-modal--celebration',
        )}
        onClick={(event) => event.stopPropagation()}
      >
        <div className="tm-modal__header">
          <div className={hasHeaderIcon ? 'tm-modal__header-main' : undefined}>
            {isAlert && (
              <span className="tm-modal__alert-icon" aria-hidden="true">
                <NoSymbolIcon className="size-5" />
              </span>
            )}
            {isCelebration && (
              <span className="tm-modal__celebration-icon" aria-hidden="true">
                🎉
              </span>
            )}
            <div>
              <h2 id={`${dialogId}-title`} className="tm-modal__title">
                {title}
              </h2>
              {subtitle !== undefined && subtitle !== null && subtitle !== '' && (
                <p className="tm-modal__subtitle">{subtitle}</p>
              )}
            </div>
          </div>
          <button
            type="button"
            className="tm-modal__close"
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
          <div className="tm-confirm-body">
            {body}
            {children}
          </div>
        )}
        <div className="tm-footer tm-footer--confirm">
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
